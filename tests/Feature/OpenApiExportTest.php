<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\MockEndpoint;
use App\Services\Imports\OpenApiExporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OpenApiExportTest extends TestCase
{
    use RefreshDatabase;

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function exporter(): OpenApiExporter
    {
        return app(OpenApiExporter::class);
    }

    /** Export only the given endpoint and return the decoded document. */
    private function exportOne(MockEndpoint $endpoint): array
    {
        $endpoints = MockEndpoint::query()
            ->where('id', $endpoint->id)
            ->with(['responses', 'collection'])
            ->get();

        return $this->exporter()->export($endpoints);
    }

    /** Return all endpoints eager-loaded for export. */
    private function exportAll(): array
    {
        return $this->exporter()->export(
            MockEndpoint::query()->with(['responses', 'collection'])->get()
        );
    }

    // ── Document skeleton ────────────────────────────────────────────────────

    public function test_document_structure_matches_openapi_3_0_3(): void
    {
        $endpoint = MockEndpoint::factory()->create();

        $doc = $this->exportOne($endpoint);

        self::assertSame('3.0.3', $doc['openapi']);
        self::assertArrayHasKey('info', $doc);
        self::assertArrayHasKey('title', $doc['info']);
        self::assertSame('1.0.0', $doc['info']['version']);
        self::assertArrayHasKey('paths', $doc);
    }

    public function test_server_url_is_derived_from_endpoint_host(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test:8080/items'",
        ]);

        $doc = $this->exportOne($endpoint);

        self::assertSame('https://api.example.test:8080', $doc['servers'][0]['url']);
    }

    public function test_no_servers_key_when_no_parseable_endpoints(): void
    {
        $doc = $this->exporter()->export(
            MockEndpoint::query()->with(['responses', 'collection'])->get()
        );

        self::assertArrayNotHasKey('servers', $doc);
        self::assertSame([], $doc['paths']);
    }

    // ── Path and method ──────────────────────────────────────────────────────

    public function test_endpoint_method_and_path_are_placed_correctly(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'name' => 'List products',
            'raw_curl' => "curl 'https://api.example.test/products'",
        ]);

        $doc = $this->exportOne($endpoint);

        self::assertArrayHasKey('/products', $doc['paths']);
        self::assertArrayHasKey('get', $doc['paths']['/products']);
    }

    public function test_multiple_operations_on_same_path_are_grouped(): void
    {
        MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/orders'",
        ]);
        MockEndpoint::factory()->create([
            'raw_curl' => "curl -X POST 'https://api.example.test/orders'",
            'method' => 'POST',
            'normalized_curl' => "POST\n/orders\n\n",
        ]);

        $doc = $this->exportAll();

        self::assertArrayHasKey('/orders', $doc['paths']);
        self::assertArrayHasKey('get', $doc['paths']['/orders']);
        self::assertArrayHasKey('post', $doc['paths']['/orders']);
    }

    // ── Operation fields ─────────────────────────────────────────────────────

    public function test_endpoint_name_becomes_summary_and_operation_id(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'name' => 'List active users',
            'raw_curl' => "curl 'https://api.example.test/users'",
        ]);

        $op = $this->exportOne($endpoint)['paths']['/users']['get'];

        self::assertSame('List active users', $op['summary']);
        self::assertSame('listActiveUsers', $op['operationId']);
    }

    public function test_collection_name_becomes_operation_tag(): void
    {
        $collection = Collection::query()->create(['name' => 'Auth']);
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/login'",
            'collection_id' => $collection->id,
        ]);

        $op = $this->exportOne($endpoint)['paths']['/login']['get'];

        self::assertSame(['Auth'], $op['tags']);
    }

    public function test_endpoint_without_collection_has_no_tags(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/status'",
            'collection_id' => null,
        ]);

        $op = $this->exportOne($endpoint)['paths']['/status']['get'];

        self::assertArrayNotHasKey('tags', $op);
    }

    // ── Path parameters ──────────────────────────────────────────────────────

    public function test_path_pattern_endpoint_uses_normalized_path_with_placeholders(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/users/42'",
            'normalized_curl' => "GET\n/users/{id}\n\n",
            'path_pattern_enabled' => true,
        ]);

        $doc = $this->exportOne($endpoint);

        self::assertArrayHasKey('/users/{id}', $doc['paths']);
        $op = $doc['paths']['/users/{id}']['get'];
        self::assertCount(1, $op['parameters']);
        self::assertSame('id', $op['parameters'][0]['name']);
        self::assertSame('path', $op['parameters'][0]['in']);
        self::assertTrue($op['parameters'][0]['required']);
    }

    // ── Responses ────────────────────────────────────────────────────────────

    public function test_endpoint_with_no_responses_gets_placeholder_200(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/ping'",
        ]);

        $op = $this->exportOne($endpoint)['paths']['/ping']['get'];

        self::assertSame(['200' => ['description' => 'OK']], $op['responses']);
    }

    public function test_json_response_becomes_decoded_example(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/status'",
        ]);
        $endpoint->responses()->create([
            'status_code' => 200,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{"ok":true}',
            'body_mode' => 'static',
            'editor_view' => 'builder',
            'seed_mode' => 'random',
            'delay_ms' => 0,
            'weight' => 1,
        ]);

        $endpoint->load('responses');
        $op = $this->exportOne($endpoint)['paths']['/status']['get'];

        $examples = $op['responses']['200']['content']['application/json']['examples'];
        self::assertCount(1, $examples);
        $example = array_values($examples)[0];
        self::assertSame(['ok' => true], $example['value']);
    }

    public function test_named_external_label_becomes_example_key(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/health'",
        ]);
        $endpoint->responses()->create([
            'status_code' => 200,
            'external_label' => 'healthy',
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{"status":"ok"}',
            'body_mode' => 'static',
            'editor_view' => 'builder',
            'seed_mode' => 'random',
            'delay_ms' => 0,
            'weight' => 1,
        ]);
        $endpoint->responses()->create([
            'status_code' => 503,
            'external_label' => 'down',
            'headers' => ['Content-Type' => 'application/json'],
            'body' => '{"status":"down"}',
            'body_mode' => 'static',
            'editor_view' => 'builder',
            'seed_mode' => 'random',
            'delay_ms' => 0,
            'weight' => 1,
        ]);

        $endpoint->load('responses');
        $responses = $this->exportOne($endpoint)['paths']['/health']['get']['responses'];

        self::assertArrayHasKey('healthy', $responses['200']['content']['application/json']['examples']);
        self::assertArrayHasKey('down', $responses['503']['content']['application/json']['examples']);
    }

    public function test_multiple_responses_for_same_status_get_unique_labels(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/items'",
        ]);
        foreach (['{"a":1}', '{"b":2}'] as $body) {
            $endpoint->responses()->create([
                'status_code' => 200,
                'external_label' => null,
                'headers' => ['Content-Type' => 'application/json'],
                'body' => $body,
                'body_mode' => 'static',
                'editor_view' => 'builder',
                'seed_mode' => 'random',
                'delay_ms' => 0,
                'weight' => 1,
            ]);
        }

        $endpoint->load('responses');
        $examples = $this->exportOne($endpoint)['paths']['/items']['get']['responses']['200']['content']['application/json']['examples'];

        self::assertCount(2, $examples);
        self::assertSame(['example_200_1', 'example_200_2'], array_keys($examples));
    }

    public function test_text_plain_fallback_when_no_content_type_header(): void
    {
        $endpoint = MockEndpoint::factory()->create([
            'raw_curl' => "curl 'https://api.example.test/raw'",
        ]);
        $endpoint->responses()->create([
            'status_code' => 200,
            'headers' => [],
            'body' => 'pong',
            'body_mode' => 'static',
            'editor_view' => 'builder',
            'seed_mode' => 'random',
            'delay_ms' => 0,
            'weight' => 1,
        ]);

        $endpoint->load('responses');
        $op = $this->exportOne($endpoint)['paths']['/raw']['get'];

        self::assertArrayHasKey('text/plain', $op['responses']['200']['content']);
    }

    // ── Custom title ─────────────────────────────────────────────────────────

    public function test_custom_title_is_set_in_info(): void
    {
        $endpoints = MockEndpoint::query()->with(['responses', 'collection'])->get();

        $doc = $this->exporter()->export($endpoints, 'My API v2');

        self::assertSame('My API v2', $doc['info']['title']);
    }
}
