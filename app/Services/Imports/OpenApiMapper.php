<?php

namespace App\Services\Imports;

use InvalidArgumentException;
use JsonException;

/**
 * Maps an OpenAPI 3.0.x document (JSON only) to MockDeck's import format.
 * Scripts and code generation are never executed. External $ref pointers are
 * not followed; use a bundler to inline them before importing.
 */
final class OpenApiMapper implements ImportMapper
{
    public function map(string $json, bool $maskSecrets = false): array
    {
        if (strlen($json) > config('mock.portable_config.max_bytes', 2097152)) {
            throw new InvalidArgumentException('The OpenAPI document exceeds the configured upload limit.');
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('The OpenAPI document is not valid JSON: '.$e->getMessage());
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('The OpenAPI document must be a JSON object.');
        }

        $version = $data['openapi'] ?? null;
        if (! is_string($version) || ! preg_match('/^3\.0\.\d+$/', $version)) {
            if (isset($data['swagger'])) {
                throw new InvalidArgumentException('Swagger 2.0 is not supported. Convert this document to OpenAPI 3.0.x before importing.');
            }
            if (is_string($version) && str_starts_with($version, '3.1')) {
                throw new InvalidArgumentException('OpenAPI 3.1 is not yet supported. Use OpenAPI 3.0.x.');
            }
            throw new InvalidArgumentException('Only OpenAPI 3.0.x is supported. The document must have an "openapi" field starting with "3.0.".');
        }

        if (! is_array($data['info'] ?? null)) {
            throw new InvalidArgumentException('The OpenAPI document must have an "info" object.');
        }

        $title = $this->text($data['info']['title'] ?? '');
        $title = $title !== '' ? $title : 'OpenAPI import';

        $warnings = [];
        $paths = $data['paths'] ?? [];
        if (! is_array($paths)) {
            $paths = [];
            $warnings[] = 'The "paths" field is missing or invalid; no endpoints will be imported.';
        }

        return [
            'type' => 'openapi',
            'title' => $title,
            'folders' => [],
            'items' => [],
            'warnings' => $warnings,
        ];
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
