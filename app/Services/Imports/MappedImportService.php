<?php

namespace App\Services\Imports;

use App\Models\Collection;
use App\Models\Environment;
use App\Models\MockEndpoint;
use App\Models\TestRun;
use App\Services\Config\ImportMode;
use App\Services\Config\ImportPlan;
use App\Services\Config\ImportSummary;
use App\Services\Curl\CurlHasher;
use App\Services\Curl\CurlParser;
use App\Services\Environments\EnvironmentVariableWriter;
use App\Services\Revisions\RevisionManager;
use App\Services\TestRuns\RunRouting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Shared mapped-document preview/persistence boundary for external format adapters. */
final readonly class MappedImportService
{
    public function __construct(private CurlParser $parser, private CurlHasher $hasher, private RevisionManager $revisions) {}

    public function preview(ImportMapper $mapper, string $json, ImportMode $mode, bool $maskSecrets = false): ImportPlan
    {
        $token = (string) Str::uuid();
        $digest = hash('sha256', $json.($maskSecrets ? ':masked' : ':original'));
        try {
            $document = $mapper->map($json, $maskSecrets);
        } catch (InvalidArgumentException $exception) {
            return new ImportPlan($token, $digest, $mode, true, [], [], [$exception->getMessage()], []);
        }
        // Cache only mapped configuration. Postman script text never reaches persistence.
        Cache::put('mapped-import:'.$token, compact('document', 'digest', 'mode'), now()->addMinutes(15));

        return $this->analyze($document, $mode, $token, $digest);
    }

    public function apply(string $token, string $digest): ImportSummary
    {
        return Cache::lock('mapped-import-apply', 120)->block(5, function () use ($token, $digest): ImportSummary {
            $cached = Cache::get('mapped-import:'.$token);
            if (! is_array($cached) || ! hash_equals($cached['digest'], $digest)) {
                throw new InvalidArgumentException('The import preview expired or changed. Preview the file again.');
            }
            $summary = $this->applyDocument($cached['document'], $cached['mode'], token: $token, digest: $digest)['summary'];
            Cache::forget('mapped-import:'.$token);

            return $summary;
        });
    }

    /**
     * Reused by cached dashboard confirmation and locked, idempotent MCP imports.
     *
     * @return array{summary: ImportSummary, endpoints: list<array{endpoint: MockEndpoint, action: string}>, plan: ImportPlan}
     */
    public function applyDocument(array $document, ImportMode $mode, ?TestRun $run = null, string $token = '', string $digest = ''): array
    {
        return DB::transaction(function () use ($document, $mode, $run, $token, $digest): array {
            $plan = $this->analyze($document, $mode, $token, $digest, $run);
            if ($plan->errors !== []) {
                throw new InvalidArgumentException(implode(' ', $plan->errors));
            }
            $created = $updated = $responseCreated = $responseUpdated = $responseDeleted = $snapshots = 0;
            $batch = (string) Str::uuid();
            $endpoints = [];
            foreach ($document['folders'] as $folder) {
                Collection::query()->firstOrCreate(['name' => $folder]);
            }
            foreach ($document['items'] as $index => $item) {
                $action = $plan->items[$index];
                if ($action['action'] === 'skip') {
                    continue;
                }
                $endpoint = $action['action'] === 'update'
                    ? ($run === null ? MockEndpoint::query() : $run->endpoints()->getQuery())->where('uuid', $action['uuid'])->lockForUpdate()->firstOrFail()
                    : ($run === null ? new MockEndpoint(['enabled' => true, 'priority' => 0]) : $run->endpoints()->make(['enabled' => true, 'priority' => 0]));
                $oldResponses = $endpoint->exists ? $endpoint->responses()->get() : collect();
                $before = $endpoint->exists ? [...$this->revisions->snapshot($endpoint), 'import_response_pool' => $oldResponses->map(fn ($response) => $this->revisions->snapshot($response))->all()] : null;
                $parsed = $this->parser->parse($item['raw_curl']);
                RunRouting::validateConfiguration($parsed);
                $variant = $this->hasher->forOptions($parsed, false, false, false, $item['excluded_query_params'], $item['excluded_headers'], $item['path_pattern_enabled']);
                $collection = Collection::query()->firstOrCreate(['name' => $item['collection']]);
                $endpoint->fill([
                    'name' => $item['name'], 'collection_id' => $collection->id,
                    'method' => $parsed->method, 'raw_curl' => $item['raw_curl'],
                    'normalized_curl' => $variant->normalized, 'curl_hash' => $variant->hash,
                    'signature_version' => (int) substr($variant->name, 1),
                    'exclude_cookies' => false, 'exclude_auth' => false, 'exclude_headers' => false,
                    'excluded_query_params' => $item['excluded_query_params'], 'excluded_headers' => $item['excluded_headers'],
                    'path_pattern_enabled' => $item['path_pattern_enabled'],
                    'selection_mode' => 'weighted', 'sequence_on_exhaust' => null,
                    'external_source' => ['type' => $document['type'], 'correlation_key' => $item['correlation_key'], 'spec_title' => $document['title'], 'imported_at' => now()->utc()->toIso8601String(), 'variable_provenance' => $item['variable_provenance'] ?? []],
                ])->save();
                $before === null ? $created++ : $updated++;
                foreach ($item['responses'] as $position => $response) {
                    // Mapped body modes are retained; examples are equally weighted with no inferred callback/fault intent.
                    $attributes = $this->responseAttributes($response);
                    if (isset($oldResponses[$position])) {
                        $oldResponses[$position]->fill($attributes)->save();
                        $oldResponses[$position]->rules()->delete();
                        $responseUpdated++;
                    } else {
                        $endpoint->responses()->create($attributes);
                        $responseCreated++;
                    }
                }
                foreach ($oldResponses->slice(count($item['responses'])) as $response) {
                    $response->delete();
                    $responseDeleted++;
                }
                $endpoints[] = ['endpoint' => $endpoint, 'action' => $action['action']];
                if ($before !== null || $run !== null) {
                    $snapshot = $before ?? [...$this->revisions->snapshot($endpoint), 'import_response_pool' => $endpoint->responses()->get()->map(fn ($response) => $this->revisions->snapshot($response))->all()];
                    $this->revisions->record($endpoint, $snapshot, 'import', $batch, 'External import: '.$document['type'], $run);
                    $snapshots++;
                }
            }

            $summary = new ImportSummary($created, $updated, $responseCreated, $responseUpdated, $responseDeleted, 0, $plan->metadata['warning_count'], $snapshots, $snapshots > 0 ? $batch : null);

            return compact('summary', 'endpoints', 'plan');
        });
    }

    private function responseAttributes(array $response): array
    {
        return [...$response, 'delay_ms' => 0, 'sequence_order' => null, 'is_default' => false,
            'template' => $response['template'] ?? null, 'editor_view' => 'json', 'seed_mode' => 'random', 'seed' => null, 'locale' => 'en',
            'fault_enabled' => false, 'fault_type' => 'delay', 'fault_delay_ms_min' => 0, 'fault_delay_ms_max' => null, 'fault_probability' => 100,
            'callback_enabled' => false, 'callback_url' => null, 'callback_headers' => null, 'callback_body' => null,
            'callback_signing_enabled' => false, 'callback_signing_secret' => null];
    }

    private function previewChanges(MockEndpoint $endpoint, array $item): array
    {
        $after = [
            'name' => $item['name'], 'collection' => $item['collection'], 'raw_curl' => $item['raw_curl'],
            'exclude_cookies' => false, 'exclude_auth' => false, 'exclude_headers' => false,
            'excluded_query_params' => $item['excluded_query_params'], 'excluded_headers' => $item['excluded_headers'],
            'path_pattern_enabled' => $item['path_pattern_enabled'], 'selection_mode' => 'weighted', 'sequence_on_exhaust' => null,
        ];
        $before = collect($this->revisions->snapshot($endpoint))->only(array_keys($after))->all();
        $before['collection'] = $endpoint->collection?->name;
        $before['responses'] = [];
        $after['responses'] = [];
        $old = $endpoint->responses()->with('rules')->get();
        foreach ($item['responses'] as $index => $response) {
            $attributes = [...$this->responseAttributes($response), 'response_rules' => []];
            $after['responses']['example_'.($index + 1)] = $attributes;
            if (isset($old[$index])) {
                $before['responses']['example_'.($index + 1)] = collect($this->revisions->snapshot($old[$index]))->only(array_keys($attributes))->all();
            }
        }
        foreach ($old->slice(count($item['responses'])) as $index => $response) {
            $before['responses']['example_'.($index + 1)] = $this->revisions->snapshot($response);
        }

        return app(ImportPreviewDiffer::class)->diff($before, $after);
    }

    public function createVariables(string $token, string $digest, Environment $environment, array $secretChoices = []): array
    {
        $cached = Cache::get('mapped-import:'.$token);
        if (! is_array($cached) || ! hash_equals($cached['digest'], $digest)) {
            throw new InvalidArgumentException('Preview expired. Preview the collection again.');
        }

        return DB::transaction(function () use ($cached, $environment, $secretChoices): array {
            $environment = Environment::query()->lockForUpdate()->findOrFail($environment->id);
            $created = $skipped = 0;
            foreach ($cached['document']['variable_candidates'] ?? [] as $candidate) {
                if ($environment->variables()->where('key', $candidate['name'])->exists()) {
                    $skipped++;

                    continue;
                }
                $secret = $secretChoices[hash('sha256', $candidate['name'])] ?? $candidate['is_secret'];
                app(EnvironmentVariableWriter::class)->create($environment, [
                    'key' => $candidate['name'], 'value' => $candidate['value'] ?? '', 'is_secret' => $secret,
                ]);
                $created++;
            }

            return compact('created', 'skipped');
        }, 3);
    }

    /** In-memory analysis: no preview cache, locks or configuration writes. */
    public function previewDocument(array $document, ImportMode $mode, ?TestRun $run = null): ImportPlan
    {
        return $this->analyze($document, $mode, '', '', $run);
    }

    private function analyze(array $document, ImportMode $mode, string $token, string $digest, ?TestRun $run = null): ImportPlan
    {
        $errors = [];
        $counts = ['creates' => 0, 'updates' => 0, 'conflicts' => 0, 'revision_snapshots' => 0];
        $items = [];
        $seen = [];
        $warningCount = count($document['warnings']);
        $secrets = false;
        foreach ($document['items'] as $item) {
            $matches = ($run === null ? MockEndpoint::query() : $run->endpoints()->getQuery())->where('external_source->type', $document['type'])
                ->where('external_source->correlation_key', $item['correlation_key'])->orderBy('id')->get();
            $existing = $matches->first();
            $duplicate = isset($seen[$item['correlation_key']]);
            $action = $mode === ImportMode::Clone ? 'create' : ($duplicate ? 'skip' : ($existing ? ($mode === ImportMode::CreateOnly ? 'skip' : 'update') : 'create'));
            $warnings = $item['warnings'];
            try {
                RunRouting::validateConfiguration($this->parser->parse($item['raw_curl']));
            } catch (InvalidArgumentException $exception) {
                $errors[] = $exception->getMessage();
            }
            foreach ($item['variable_provenance'] ?? [] as $field) {
                if ($action !== 'skip' && ($field['error'] ?? null)) {
                    $errors[] = $field['error'];
                }
            }
            if ($duplicate && $mode !== ImportMode::Clone) {
                $warnings[] = 'Duplicate correlation key in this file; only the first request is imported.';
            }
            if ($matches->count() > 1 && $mode === ImportMode::Upsert) {
                $warnings[] = 'Multiple imported copies share this key; Update matching targets the oldest endpoint.';
            }
            $items[] = [
                'uuid' => $existing?->uuid ?? '', 'name' => $item['name'], 'method' => $item['method'], 'path' => $item['path'],
                'variant' => $item['variant'], 'collection' => $item['collection'], 'response_count' => count($item['responses']),
                'variable_fields' => $item['variable_provenance'] ?? [],
                'scripts' => $item['scripts'] ?? [],
                'action' => $action, 'warnings' => $warnings,
                'changes' => $action === 'update' ? $this->previewChanges($existing, $item) : [],
                'response_pool_policy' => 'Replace saved examples by position; omitted responses are deleted. Existing callbacks, faults and rules are reset.',
                'message' => match ($action) {
                    'update' => 'Replace the matched endpoint request and saved response pool.', 'skip' => 'Correlation key already present; no changes.', default => 'Create endpoint and saved examples.'
                },
            ];
            if ($action !== 'skip') {
                $counts[$action === 'create' ? 'creates' : 'updates']++;
            }
            if ($action === 'update') {
                $counts['revision_snapshots']++;
            }
            $seen[$item['correlation_key']] = true;
            $warningCount += count($warnings);
            $secrets = $secrets || $item['contains_secrets'];
        }

        return new ImportPlan($token, $digest, $mode, true, $counts, $items, array_values(array_unique($errors)), $document['warnings'], [
            'variable_candidates' => array_map(static fn (array $candidate): array => [...$candidate, 'value' => $candidate['is_secret'] ? null : $candidate['value']], $document['variable_candidates'] ?? []),
            'format' => $document['type'], 'title' => $document['title'], 'request_count' => count($items),
            'folder_count' => count($document['folders']), 'warning_count' => $warningCount, 'contains_secrets' => $secrets,
        ]);
    }
}
