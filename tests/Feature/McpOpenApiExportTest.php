<?php

namespace Tests\Feature;

use App\Models\McpCredential;
use App\Models\MockEndpoint;
use App\Services\Mcp\McpCredentialService;
use App\Services\Mcp\McpDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class McpOpenApiExportTest extends TestCase
{
    use RefreshDatabase;

    private McpCredential $owner;

    private array $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = app(McpCredentialService::class)->generate('Export agent', ['read', 'write', 'verify', 'cleanup'])->credential;
        $this->run = ['run_id' => $this->callTool('start_test_run', ['label' => 'Export'])['data']['run_id']];
    }

    private function callTool(string $name, array $args, ?McpCredential $as = null): array
    {
        return app(McpDispatcher::class)->call($name, $args, $as ?? $this->owner);
    }

    private function source(): string
    {
        return json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Shop', 'version' => '1'],
            'servers' => [['url' => 'https://shop.test']],
            'paths' => [
                '/users/{id}' => ['get' => ['operationId' => 'getUser', 'tags' => ['Users'],
                    'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'example' => 7]],
                    'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['example' => ['id' => 7]]]]]]],
                '/health' => ['get' => ['responses' => ['204' => ['description' => 'none']]]],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function import(): void
    {
        $result = $this->callTool('apply_openapi_import', [...$this->run, 'document' => $this->source(), 'idempotency_key' => 'seed']);
        self::assertTrue($result['ok'], json_encode($result));
    }

    public function test_exports_the_runs_mocks_as_an_openapi_document_with_path_templates(): void
    {
        $this->import();

        $result = $this->callTool('export_openapi', [...$this->run, 'title' => 'Run export']);

        self::assertTrue($result['ok'], json_encode($result));
        $data = $result['data'];
        self::assertSame(2, $data['mock_count']);
        self::assertFalse($data['truncated']);
        self::assertSame('3.0.3', $data['document']['openapi']);
        self::assertSame('Run export', $data['document']['info']['title']);
        self::assertArrayHasKey('/users/{id}', $data['document']['paths']);
        self::assertSame('getUser', $data['document']['paths']['/users/{id}']['get']['operationId']);
    }

    public function test_export_is_read_only_and_leaves_mocks_unchanged(): void
    {
        $this->import();
        $before = json_encode(MockEndpoint::query()->with('responses')->orderBy('id')->get()->toArray());

        self::assertTrue($this->callTool('export_openapi', $this->run)['ok']);

        self::assertSame($before, json_encode(MockEndpoint::query()->with('responses')->orderBy('id')->get()->toArray()));
    }

    public function test_export_covers_only_the_owned_run_not_dashboard_mocks_or_other_runs(): void
    {
        $this->import();
        MockEndpoint::factory()->create(['raw_curl' => "curl 'https://dashboard.test/private'"]);
        $other = app(McpCredentialService::class)->generate('Other', ['read', 'write'])->credential;
        $otherRun = ['run_id' => $this->callTool('start_test_run', ['label' => 'Other'], $other)['data']['run_id']];

        self::assertSame('RUN_NOT_FOUND', $this->callTool('export_openapi', $this->run, $other)['error']['code']);
        $paths = array_keys($this->callTool('export_openapi', $this->run)['data']['document']['paths']);
        self::assertNotContains('/private', $paths);
        self::assertSame(0, $this->callTool('export_openapi', $otherRun, $other)['data']['mock_count']);
    }

    public function test_export_requires_read_permission(): void
    {
        $this->owner->update(['can_read' => false]);

        self::assertSame('FORBIDDEN', $this->callTool('export_openapi', $this->run)['error']['code']);
    }

    public function test_credentials_in_mock_configuration_are_redacted_in_the_output(): void
    {
        $created = $this->callTool('create_mock', [...$this->run, 'idempotency_key' => 'secret', 'configuration' => [
            'request' => ['method' => 'GET', 'url' => 'https://api.test/secure', 'headers' => ['Authorization' => 'Bearer super-secret-token']],
            'responses' => [['status' => 200, 'body' => '{"ok":true}']],
        ]]);
        self::assertTrue($created['ok'], json_encode($created));

        $result = $this->callTool('export_openapi', $this->run);

        self::assertTrue($result['ok'], json_encode($result));
        self::assertStringNotContainsString('super-secret-token', json_encode($result));
    }

    public function test_oversized_exports_return_a_validation_error(): void
    {
        $this->import();
        config(['mock.portable_config.max_bytes' => 200]);

        $result = $this->callTool('export_openapi', $this->run);

        self::assertFalse($result['ok']);
        self::assertSame('VALIDATION_ERROR', $result['error']['code']);
    }

    public function test_export_is_truncated_at_the_mock_cap_and_says_so(): void
    {
        $this->import();
        config(['mcp.export_max_mocks' => 1]);

        $data = $this->callTool('export_openapi', $this->run)['data'];

        self::assertSame(1, $data['mock_count']);
        self::assertTrue($data['truncated']);
    }
}
