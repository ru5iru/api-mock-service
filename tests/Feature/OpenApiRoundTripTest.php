<?php

namespace Tests\Feature;

use App\Models\MockEndpoint;
use App\Services\Config\ImportMode;
use App\Services\Config\ImportSummary;
use App\Services\Imports\MappedImportService;
use App\Services\Imports\OpenApiExporter;
use App\Services\Imports\OpenApiMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Import -> export -> re-import: each direction is tested alone elsewhere; this pins them together. */
final class OpenApiRoundTripTest extends TestCase
{
    use RefreshDatabase;

    private function source(): string
    {
        return json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop API', 'version' => '1.0.0'],
            'servers' => [['url' => 'https://shop.test']],
            'paths' => [
                '/users/{id}' => ['get' => [
                    'tags' => ['Users'],
                    'operationId' => 'getUser',
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'example' => 42, 'schema' => ['type' => 'integer']]],
                    'responses' => [
                        '200' => ['description' => 'OK', 'content' => ['application/json' => ['examples' => [
                            'found' => ['value' => ['id' => 42, 'name' => 'Ada']],
                            'vip' => ['value' => ['id' => 42, 'name' => 'Ada', 'vip' => true]],
                        ]]]],
                        '404' => ['description' => 'Missing', 'content' => ['application/json' => ['example' => ['error' => 'not found']]]],
                    ],
                ]],
                '/users' => [
                    'get' => ['tags' => ['Users'], 'summary' => 'List users', 'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['example' => [['id' => 1]]]]]]],
                    'post' => ['tags' => ['Users'], 'operationId' => 'createUser',
                        'requestBody' => ['content' => ['application/json' => ['example' => ['name' => 'Grace']]]],
                        'responses' => ['201' => ['description' => 'Created', 'content' => ['application/json' => ['example' => ['id' => 2]]]]]],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function import(string $json, ImportMode $mode = ImportMode::CreateOnly): ImportSummary
    {
        $service = app(MappedImportService::class);
        $plan = $service->preview(app(OpenApiMapper::class), $json, $mode);
        self::assertSame([], $plan->errors);

        return $service->apply($plan->token, $plan->digest);
    }

    private function export(): array
    {
        return app(OpenApiExporter::class)->export(MockEndpoint::query()->with(['responses', 'collection'])->get(), 'Shop API');
    }

    /** @return array<string, list<string>> correlation key => sorted "status:body" pairs */
    private function responseShape(): array
    {
        $shape = [];
        foreach (MockEndpoint::query()->with('responses')->get() as $endpoint) {
            $shape[$endpoint->external_source['correlation_key']] = $endpoint->responses
                ->map(fn ($r) => $r->status_code.':'.json_encode(json_decode((string) $r->body, true)))
                ->sort()->values()->all();
        }
        ksort($shape);

        return $shape;
    }

    public function test_export_of_an_import_preserves_operations_and_examples(): void
    {
        $this->import($this->source());
        $doc = $this->export();

        self::assertSame(['/users', '/users/{id}'], collect(array_keys($doc['paths']))->sort()->values()->all());
        self::assertSame(['get', 'post'], collect(array_keys($doc['paths']['/users']))->sort()->values()->all());
        $get = $doc['paths']['/users/{id}']['get'];
        self::assertSame('getUser', $get['operationId']);
        self::assertSame(['Users'], $get['tags']);
        self::assertSame('id', $get['parameters'][0]['name']);
        self::assertSame('path', $get['parameters'][0]['in']);
        $examples = $get['responses']['200']['content']['application/json']['examples'];
        self::assertSame(['id' => 42, 'name' => 'Ada'], $examples['found']['value']);
        self::assertTrue($examples['vip']['value']['vip']);
        self::assertStringContainsString('not found', json_encode($get['responses']['404']['content']['application/json'], JSON_THROW_ON_ERROR));
    }

    public function test_reimporting_an_export_create_only_skips_everything(): void
    {
        $this->import($this->source());
        $before = $this->responseShape();
        $count = MockEndpoint::query()->count();

        $summary = $this->import(json_encode($this->export(), JSON_THROW_ON_ERROR));

        self::assertSame(0, $summary->endpointsCreated);
        self::assertSame($count, MockEndpoint::query()->count());
        self::assertSame($before, $this->responseShape());
    }

    public function test_reimporting_an_export_with_update_matching_keeps_endpoints_and_responses_stable(): void
    {
        $this->import($this->source());
        $before = $this->responseShape();
        $count = MockEndpoint::query()->count();

        $summary = $this->import(json_encode($this->export(), JSON_THROW_ON_ERROR), ImportMode::Upsert);

        self::assertSame(0, $summary->endpointsCreated);
        self::assertSame($count, MockEndpoint::query()->count());
        self::assertSame($before, $this->responseShape());
    }

    public function test_exported_document_imports_into_an_empty_database_with_the_same_shape(): void
    {
        $this->import($this->source());
        $expected = $this->responseShape();
        $json = json_encode($this->export(), JSON_THROW_ON_ERROR);

        MockEndpoint::query()->each(fn (MockEndpoint $e) => $e->delete());
        self::assertSame(0, MockEndpoint::query()->count());

        $summary = $this->import($json);

        self::assertSame(3, $summary->endpointsCreated);
        self::assertSame($expected, $this->responseShape());
    }
}
