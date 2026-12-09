<?php

namespace App\Services\Mcp;

use App\Models\TestRun;
use App\Services\Imports\OpenApiExporter;

/** Read-only: serialises one owned run's mocks with the dashboard exporter; nothing is stored. */
final class McpOpenApiExport
{
    public function execute(TestRun $run, array $args): array
    {
        $cap = max(1, (int) config('mcp.export_max_mocks', 200));
        $total = $run->endpoints()->count();
        $endpoints = $run->endpoints()->with(['responses', 'collection'])->orderBy('id')->limit($cap)->get();
        $document = app(OpenApiExporter::class)->export($endpoints, $args['title'] ?? 'MockDeck run export');

        $bytes = strlen((string) json_encode($document, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR));
        if ($bytes > (int) config('mock.portable_config.max_bytes', 2097152)) {
            throw new McpDomainException(McpErrorCode::ValidationError, 'The OpenAPI export exceeds the configured size limit; reduce the run to fewer or smaller mocks.', ['bytes' => $bytes]);
        }

        return ['run_id' => $run->public_id, 'mock_count' => $endpoints->count(), 'truncated' => $total > $endpoints->count(),
            'bytes' => $bytes, 'document' => $document];
    }
}
