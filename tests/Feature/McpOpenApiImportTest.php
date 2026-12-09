<?php

namespace Tests\Feature;

use App\Models\McpCredential;
use App\Models\TestRun;
use App\Services\Mcp\McpCredentialService;
use App\Services\Mcp\McpDispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class McpOpenApiImportTest extends TestCase
{
    use RefreshDatabase;

    private McpCredential $owner;

    private string $token;

    private array $run;

    protected function setUp(): void
    {
        parent::setUp();
        $issued = app(McpCredentialService::class)->generate('OpenAPI agent', ['read', 'write', 'verify', 'cleanup']);
        $this->owner = $issued->credential;
        $this->token = $issued->reveal();
        $this->run = ['run_id' => $this->callTool('start_test_run', ['label' => 'OpenAPI'])['data']['run_id']];
    }

    public function test_preview_returns_plan_without_any_database_writes(): void
    {
        $this->owner->update(['can_write' => false]);
        $before = $this->snapshot();
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $result = $this->callTool('preview_openapi_import', [...$this->run, 'document' => $this->document()]);

        self::assertTrue($result['ok'], json_encode($result));
        self::assertSame('create', $result['data']['items'][0]['action']);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $writes);
        self::assertFalse($this->owner->fresh()->can_write);
    }

    public function test_apply_creates_run_owned_endpoint_and_routes_both_invocation_forms(): void
    {
        $args = [...$this->run, 'document' => $this->document()];
        $preview = $this->callTool('preview_openapi_import', $args);
        self::assertSame('create', $preview['data']['items'][0]['action']);

        $result = $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'apply']);

        self::assertTrue($result['ok'], json_encode($result));
        self::assertSame(1, $result['data']['summary']['endpoints_created']);
        $item = $result['data']['items'][0];
        self::assertSame('create', $item['action']);

        $run = TestRun::where('public_id', $this->run['run_id'])->first();
        self::assertSame($run->id, $run->endpoints()->sole()->test_run_id);
        self::assertSame(1, $run->endpoints()->sole()->responses()->count());

        $header = $item['invocation']['header'];
        $prefix = $item['invocation']['path_prefix'];
        $this->get(parse_url($header['url'], PHP_URL_PATH), $header['headers'])->assertOk()->assertJsonPath('ok', true);
        $this->get(parse_url($prefix['url'], PHP_URL_PATH))->assertOk()->assertJsonPath('ok', true);
    }

    public function test_apply_matches_preview_plan(): void
    {
        $args = [...$this->run, 'document' => $this->document()];
        $preview = $this->callTool('preview_openapi_import', $args);
        $result = $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'match']);

        self::assertTrue($result['ok'], json_encode($result));
        self::assertSame($preview['data']['items'], $result['data']['plan']['items']);
    }

    public function test_apply_idempotency_replays_on_same_key_and_conflicts_on_changed_input(): void
    {
        $args = [...$this->run, 'document' => $this->document(), 'idempotency_key' => 'retry'];
        $first = $this->callTool('apply_openapi_import', $args);
        self::assertTrue($first['ok'], json_encode($first));

        $snapshot = $this->configurationSnapshot();
        self::assertSame($first['data'], $this->callTool('apply_openapi_import', $args)['data']);
        self::assertSame($snapshot, $this->configurationSnapshot());

        $changed = [...$args, 'document' => $this->document(['/other' => []])];
        self::assertSame('IDEMPOTENCY_CONFLICT', $this->callTool('apply_openapi_import', $changed)['error']['code']);
        self::assertSame($snapshot, $this->configurationSnapshot());
        self::assertSame(1, DB::table('mcp_idempotency_keys')->count());
    }

    public function test_apply_replays_after_run_is_finished_and_rejects_new_key(): void
    {
        $args = [...$this->run, 'document' => $this->document(), 'idempotency_key' => 'done'];
        $first = $this->callTool('apply_openapi_import', $args);
        self::assertTrue($first['ok'], json_encode($first));

        $this->callTool('finish_test_run', [...$this->run, 'cleanup' => 'keep_mocks']);

        self::assertSame($first['data'], $this->callTool('apply_openapi_import', $args)['data']);
        self::assertSame('RUN_FINISHED', $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'new'])['error']['code']);
    }

    public function test_invalid_or_oversized_document_returns_validation_error_without_writes(): void
    {
        $before = $this->snapshot();

        foreach (['{broken', '{"openapi":"3.1.0","info":{"title":"x","version":"1"},"paths":{}}', str_repeat('x', 2097153)] as $bad) {
            $result = $this->callTool('preview_openapi_import', [...$this->run, 'document' => $bad]);
            self::assertSame('VALIDATION_ERROR', $result['error']['code'], json_encode($result));
        }

        self::assertSame($before, $this->snapshot());
    }

    public function test_preview_requires_read_and_apply_requires_write_permission(): void
    {
        $args = [...$this->run, 'document' => $this->document()];

        $this->owner->update(['can_read' => false]);
        self::assertSame('FORBIDDEN', $this->callTool('preview_openapi_import', $args)['error']['code']);

        $this->owner->update(['can_read' => true, 'can_write' => false]);
        self::assertSame('FORBIDDEN', $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'denied'])['error']['code']);
    }

    public function test_create_only_skips_duplicate_and_upsert_updates_and_clone_always_creates(): void
    {
        $args = [...$this->run, 'document' => $this->document()];
        $created = $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'initial']);
        $mockId = $created['data']['items'][0]['mock_id'];

        self::assertSame('skip', $this->callTool('preview_openapi_import', $args)['data']['items'][0]['action']);
        $skipped = $this->callTool('apply_openapi_import', [...$args, 'idempotency_key' => 'skip']);
        self::assertSame([], $skipped['data']['items']);

        $updated = $this->callTool('apply_openapi_import', [...$this->run, 'document' => $this->document(status: 201), 'mode' => 'upsert', 'idempotency_key' => 'upsert']);
        self::assertTrue($updated['ok'], json_encode($updated));
        self::assertSame(1, $updated['data']['summary']['endpoints_updated']);
        self::assertSame($mockId, $updated['data']['items'][0]['mock_id']);

        $cloned = $this->callTool('apply_openapi_import', [...$args, 'mode' => 'clone', 'idempotency_key' => 'clone']);
        self::assertSame(1, $cloned['data']['summary']['endpoints_created']);
        self::assertNotSame($mockId, $cloned['data']['items'][0]['mock_id']);

        $run = TestRun::where('public_id', $this->run['run_id'])->first();
        self::assertSame(2, $run->endpoints()->count());
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Minimal valid OpenAPI 3.0.3 document as JSON. */
    private function document(array $extraPaths = [], int $status = 200): string
    {
        return json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'MCP Test API', 'version' => '1.0.0'],
            'servers' => [['url' => 'https://api.test']],
            'paths' => [
                '/status' => [
                    'get' => [
                        'operationId' => 'getStatus',
                        'responses' => [
                            (string) $status => [
                                'description' => 'OK',
                                'content' => ['application/json' => ['example' => ['ok' => true]]],
                            ],
                        ],
                    ],
                ],
                ...$extraPaths,
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function configurationSnapshot(): array
    {
        return array_intersect_key($this->snapshot(), array_flip(['mock_endpoints', 'mock_responses', 'collections', 'revisions', 'environment_variables', 'endpoint_call_state']));
    }

    private function callTool(string $name, array $args): array
    {
        return app(McpDispatcher::class)->call($name, $args, $this->owner);
    }

    private function snapshot(): array
    {
        $tables = [];
        foreach (Schema::getTableListing() as $table) {
            $tables[$table] = json_encode(DB::table($table)->get()->all(), JSON_THROW_ON_ERROR);
        }

        return $tables;
    }
}
