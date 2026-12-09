<?php

namespace App\Services\Mcp;

use App\Models\TestRun;
use App\Services\Config\ImportMode;
use App\Services\Imports\MappedImportService;
use App\Services\Imports\OpenApiMapper;
use InvalidArgumentException;

/** Inert orchestration only: OpenAPI syntax and structure mapping belong to the existing mapper. */
final class McpOpenApiImport
{
    public function document(TestRun $run, array $args): array
    {
        try {
            return $this->map($run, $args);
        } catch (InvalidArgumentException $exception) {
            throw new McpDomainException(McpErrorCode::ValidationError, 'The OpenAPI import is invalid.', ['errors' => [$exception->getMessage()]]);
        }
    }

    private function map(TestRun $run, array $args): array
    {
        return app(OpenApiMapper::class)->map($args['document'], $args['mask_secrets'] ?? false);
    }

    public function preview(TestRun $run, array $args): array
    {
        return app(MappedImportService::class)->previewDocument($this->document($run, $args), ImportMode::from($args['mode'] ?? 'create-only'), $run)->toArray();
    }

    /** Dispatcher already holds the run lock; retry cache and writes share that transaction. */
    public function apply(TestRun $run, array $args): array
    {
        return app(McpIdempotency::class)->execute($run, 'apply_openapi_import', $args, function () use ($run, $args): array {
            if ($run->status !== 'active') {
                throw new McpDomainException(McpErrorCode::RunFinished, 'This run is finished.');
            }
            try {
                $result = app(MappedImportService::class)->applyDocument($this->document($run, $args), ImportMode::from($args['mode'] ?? 'create-only'), $run);
            } catch (InvalidArgumentException $exception) {
                throw new McpDomainException(McpErrorCode::ValidationError, 'The OpenAPI import cannot be applied.', ['errors' => [$exception->getMessage()]]);
            }
            $items = array_map(static fn (array $item): array => [
                'mock_id' => $item['endpoint']->uuid, 'name' => $item['endpoint']->displayName(), 'action' => $item['action'],
                'response_count' => $item['endpoint']->responses()->count(),
                'revision_reference' => $item['endpoint']->revisions()->latest('version_number')->value('id'),
                'invocation' => app(McpMockUrls::class)->forMock($run, $item['endpoint']),
            ], $result['endpoints']);

            return app(McpOutput::class)->safe(['run_id' => $run->public_id, 'summary' => $result['summary']->toArray(),
                'items' => $items, 'plan' => $result['plan']->toArray()], $run);
        });
    }
}
