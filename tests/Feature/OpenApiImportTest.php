<?php

namespace Tests\Feature;

use App\Livewire\Admin\ConfigTransfer;
use App\Models\Collection;
use App\Models\MockEndpoint;
use App\Models\Revision;
use App\Services\Config\ImportMode;
use App\Services\Config\ImportSummary;
use App\Services\Curl\CurlParser;
use App\Services\Curl\ParsedCurl;
use App\Services\Imports\MappedImportService;
use App\Services\Imports\OpenApiMapper;
use App\Services\Matching\EndpointMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

final class OpenApiImportTest extends TestCase
{
    use RefreshDatabase;

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Minimal valid OpenAPI 3.0.3 document as JSON. */
    private function document(array $paths = [], array $extra = []): string
    {
        return json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Test API', 'version' => '1.0.0'],
            'servers' => [['url' => 'https://api.test']],
            'paths' => $paths,
            ...$extra,
        ], JSON_THROW_ON_ERROR);
    }

    /** Preview + apply via the service layer; asserts no errors on the plan. */
    private function import(string $json, ImportMode $mode = ImportMode::CreateOnly): ImportSummary
    {
        $service = app(MappedImportService::class);
        $plan = $service->preview(app(OpenApiMapper::class), $json, $mode);
        self::assertSame([], $plan->errors);

        return $service->apply($plan->token, $plan->digest);
    }

    // ── Creation ─────────────────────────────────────────────────────────────

    public function test_simple_get_creates_endpoint_and_collection_from_tag(): void
    {
        $json = $this->document([
            '/users' => ['get' => [
                'tags' => ['Users'],
                'summary' => 'List users',
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $summary = $this->import($json);

        self::assertSame(1, $summary->endpointsCreated);
        self::assertSame(0, $summary->endpointsUpdated);
        $endpoint = MockEndpoint::query()->sole();
        self::assertSame('List users', $endpoint->name);
        self::assertSame('openapi', $endpoint->external_source['type']);
        self::assertSame('get:/users', $endpoint->external_source['correlation_key']);
        self::assertSame('Test API', $endpoint->external_source['spec_title']);
        // Tag becomes the collection name.
        self::assertSame('Users', $endpoint->collection->name);
        self::assertStringContainsString('https://api.test/users', $endpoint->raw_curl);
    }

    public function test_operation_id_is_used_as_name_when_present(): void
    {
        $json = $this->document([
            '/items' => ['post' => [
                'operationId' => 'createItem',
                'responses' => ['201' => ['description' => 'Created']],
            ]],
        ]);

        $this->import($json);

        self::assertSame('createItem', MockEndpoint::query()->sole()->name);
    }

    public function test_multiple_operations_on_same_path_create_separate_endpoints(): void
    {
        $json = $this->document([
            '/orders' => [
                'get' => ['summary' => 'List orders', 'responses' => ['200' => ['description' => 'OK']]],
                'post' => ['summary' => 'Place order', 'responses' => ['201' => ['description' => 'Created']]],
            ],
        ]);

        $summary = $this->import($json);

        self::assertSame(2, $summary->endpointsCreated);
        self::assertSame(
            ['get:/orders', 'post:/orders'],
            MockEndpoint::query()->orderBy('id')->get()->map(fn ($e) => $e->external_source['correlation_key'])->all()
        );
    }

    public function test_untagged_operation_uses_spec_title_as_collection(): void
    {
        $json = $this->document([
            '/ping' => ['get' => ['responses' => ['200' => ['description' => 'Pong']]]],
        ]);

        $this->import($json);

        self::assertSame('Test API', MockEndpoint::query()->sole()->collection->name);
    }

    public function test_multiple_tags_all_become_folders_but_only_first_used_as_collection(): void
    {
        $json = $this->document([
            '/search' => ['get' => [
                'tags' => ['Alpha', 'Beta'],
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $this->import($json);

        $collectionNames = Collection::query()->orderBy('name')->pluck('name')->all();
        self::assertContains('Alpha', $collectionNames);
        self::assertContains('Beta', $collectionNames);
        self::assertSame('Alpha', MockEndpoint::query()->sole()->collection->name);
    }

    // ── Parameters ───────────────────────────────────────────────────────────

    public function test_path_parameter_enables_pattern_flag_and_keeps_wildcard_segment_in_curl(): void
    {
        $json = $this->document([
            '/users/{id}' => ['get' => [
                'parameters' => [['in' => 'path', 'name' => 'id', 'schema' => ['type' => 'integer', 'example' => 42]]],
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $this->import($json);

        $endpoint = MockEndpoint::query()->sole();
        self::assertTrue($endpoint->path_pattern_enabled);
        // The {id} segment stays a wildcard, so the imported mock answers any id, not only the example.
        self::assertStringContainsString('/users/{id}', $endpoint->raw_curl);
        $match = app(EndpointMatcher::class);
        foreach (['https://api.test/users/42', 'https://api.test/users/abc'] as $url) {
            self::assertTrue($match->match(new ParsedCurl('GET', $url, []))->endpoint->is($endpoint));
        }
    }

    public function test_query_parameters_appended_to_url(): void
    {
        $json = $this->document([
            '/search' => ['get' => [
                'parameters' => [
                    ['in' => 'query', 'name' => 'q',     'schema' => ['type' => 'string',  'example' => 'hello']],
                    ['in' => 'query', 'name' => 'limit', 'schema' => ['type' => 'integer', 'example' => 10]],
                ],
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $this->import($json);

        $url = app(CurlParser::class)->parse(MockEndpoint::query()->sole()->raw_curl)->url;
        self::assertStringContainsString('q=hello', $url);
        self::assertStringContainsString('limit=10', $url);
    }

    public function test_header_parameter_becomes_curl_header(): void
    {
        $json = $this->document([
            '/data' => ['get' => [
                'parameters' => [['in' => 'header', 'name' => 'X-Client-Id', 'schema' => ['type' => 'string', 'example' => 'abc']]],
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $this->import($json);

        $headers = app(CurlParser::class)->parse(MockEndpoint::query()->sole()->raw_curl)->headers;
        $found = collect($headers)->firstWhere('name', 'X-Client-Id');
        self::assertNotNull($found);
        self::assertSame('abc', $found['value']);
    }

    // ── Request body ─────────────────────────────────────────────────────────

    public function test_json_request_body_becomes_data_raw_with_content_type_header(): void
    {
        $json = $this->document([
            '/items' => ['post' => [
                'requestBody' => ['content' => ['application/json' => [
                    'schema' => ['type' => 'object', 'example' => ['name' => 'widget', 'qty' => 5]],
                ]]],
                'responses' => ['201' => ['description' => 'Created']],
            ]],
        ]);

        $this->import($json);

        $parsed = app(CurlParser::class)->parse(MockEndpoint::query()->sole()->raw_curl);
        $ct = collect($parsed->headers)->firstWhere('name', 'Content-Type');
        self::assertSame('application/json', $ct['value']);
        $body = json_decode($parsed->body, true);
        self::assertSame('widget', $body['name']);
        self::assertSame(5, $body['qty']);
    }

    // ── Responses ────────────────────────────────────────────────────────────

    public function test_named_examples_become_separate_mock_responses(): void
    {
        $json = $this->document([
            '/status' => ['get' => [
                'responses' => [
                    '200' => ['description' => 'OK', 'content' => ['application/json' => ['examples' => [
                        'healthy' => ['value' => ['status' => 'ok']],
                        'degraded' => ['value' => ['status' => 'degraded']],
                    ]]]],
                    '503' => ['description' => 'Down', 'content' => ['application/json' => ['examples' => [
                        'down' => ['value' => ['status' => 'down']],
                    ]]]],
                ],
            ]],
        ]);

        $this->import($json);

        $responses = MockEndpoint::query()->sole()->responses()->orderBy('id')->get();
        self::assertSame(3, $responses->count());
        self::assertSame([200, 200, 503], $responses->pluck('status_code')->all());
        self::assertSame(['healthy', 'degraded', 'down'], $responses->pluck('external_label')->all());
        self::assertSame('ok', json_decode($responses->first()->body, true)['status']);
    }

    public function test_operation_with_no_examples_gets_one_placeholder_response(): void
    {
        $json = $this->document([
            '/ping' => ['get' => ['responses' => ['200' => ['description' => 'Pong']]]],
        ]);

        $this->import($json);

        $responses = MockEndpoint::query()->sole()->responses()->get();
        self::assertSame(1, $responses->count());
        self::assertSame(200, $responses->first()->status_code);
    }

    // ── Import modes ─────────────────────────────────────────────────────────

    public function test_create_only_skips_operation_with_existing_correlation_key(): void
    {
        $json = $this->document([
            '/users' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]],
        ]);

        $first = $this->import($json, ImportMode::CreateOnly);
        $second = $this->import($json, ImportMode::CreateOnly);

        self::assertSame(1, $first->endpointsCreated);
        self::assertSame(0, $second->endpointsCreated);
        self::assertSame(1, MockEndpoint::query()->count());
    }

    public function test_upsert_updates_existing_operation_and_records_revision(): void
    {
        $v1 = $this->document([
            '/users' => ['get' => ['summary' => 'V1', 'responses' => ['200' => ['description' => 'OK']]]],
        ]);
        $v2 = $this->document([
            '/users' => ['get' => ['summary' => 'V2', 'responses' => ['200' => ['description' => 'OK']]]],
        ]);

        $this->import($v1, ImportMode::CreateOnly);
        $summary = $this->import($v2, ImportMode::Upsert);

        self::assertSame(0, $summary->endpointsCreated);
        self::assertSame(1, $summary->endpointsUpdated);
        self::assertSame('V2', MockEndpoint::query()->sole()->name);
        self::assertSame(1, Revision::query()->where('import_batch_id', $summary->importBatchId)->count());
    }

    public function test_clone_always_creates_new_endpoint_ignoring_correlation_key(): void
    {
        $json = $this->document([
            '/users' => ['get' => ['responses' => ['200' => ['description' => 'OK']]]],
        ]);

        $this->import($json, ImportMode::CreateOnly);
        $clone = $this->import($json, ImportMode::Clone);

        self::assertSame(1, $clone->endpointsCreated);
        self::assertSame(2, MockEndpoint::query()->count());
        $uuids = MockEndpoint::query()->pluck('uuid')->all();
        self::assertSame(2, count(array_unique($uuids)));
    }

    // ── Validation ───────────────────────────────────────────────────────────

    public function test_invalid_documents_return_error_plan_and_make_no_writes(): void
    {
        $invalid = [
            '{broken',
            json_encode(['swagger' => '2.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]),
            json_encode(['openapi' => '3.1.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]),
            json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'x', 'version' => '1']]),
        ];

        $service = app(MappedImportService::class);
        foreach ($invalid as $json) {
            $plan = $service->preview(app(OpenApiMapper::class), $json, ImportMode::CreateOnly);
            self::assertFalse($plan->canApply());
            self::assertNotEmpty($plan->errors);
        }
        self::assertSame(0, MockEndpoint::query()->count());
    }

    // ── Warnings ─────────────────────────────────────────────────────────────

    public function test_operation_level_security_produces_item_warning(): void
    {
        $json = $this->document([
            '/secure' => ['get' => [
                'security' => [['bearerAuth' => []]],
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        $plan = app(MappedImportService::class)->preview(app(OpenApiMapper::class), $json, ImportMode::CreateOnly);

        $warnings = implode(' ', $plan->items[0]['warnings'] ?? []);
        self::assertStringContainsString('security', strtolower($warnings));
    }

    // ── Livewire component integration ───────────────────────────────────────

    public function test_livewire_preview_and_apply_create_endpoints(): void
    {
        $json = $this->document([
            '/products' => ['get' => [
                'summary' => 'List products',
                'responses' => ['200' => ['description' => 'OK']],
            ]],
        ]);

        Livewire::test(ConfigTransfer::class)
            ->call('selectFormat', 'openapi')
            ->set('configFile', UploadedFile::fake()->createWithContent('api.json', $json))
            ->call('preview')
            ->assertHasNoErrors()
            ->assertSee('Test API')
            ->assertSee('1 operation')
            ->call('apply')
            ->assertHasNoErrors();

        self::assertSame(1, MockEndpoint::query()->count());
        self::assertSame('List products', MockEndpoint::query()->sole()->name);
    }

    public function test_livewire_upsert_mode_updates_existing_endpoint(): void
    {
        $json = $this->document([
            '/items' => ['get' => ['summary' => 'Items', 'responses' => ['200' => ['description' => 'OK']]]],
        ]);
        $this->import($json, ImportMode::CreateOnly);

        Livewire::test(ConfigTransfer::class)
            ->call('selectFormat', 'openapi')
            ->set('mode', 'upsert')
            ->set('configFile', UploadedFile::fake()->createWithContent('api.json', $json))
            ->call('preview')
            ->assertHasNoErrors()
            ->assertSee('Updated')
            ->call('apply')
            ->assertHasNoErrors();

        self::assertSame(1, MockEndpoint::query()->count());
    }
}
