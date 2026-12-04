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
    /** Root document kept for $ref resolution; set during map(). */
    private array $document = [];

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

        $this->document = $data;

        $title = $this->text($data['info']['title'] ?? '');
        $title = $title !== '' ? $title : 'OpenAPI import';

        $warnings = [];
        [$baseUrl, $serverWarning] = $this->resolveServerUrl($data['servers'] ?? null);
        if ($serverWarning !== null) {
            $warnings[] = $serverWarning;
        }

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
            '_base_url' => $baseUrl,
        ];
    }

    /**
     * Resolve the base URL from the servers array.
     * Returns [url, warning|null].
     */
    private function resolveServerUrl(mixed $servers): array
    {
        if (! is_array($servers) || $servers === []) {
            return ['https://example.com', 'No servers defined; using https://example.com as the base URL.'];
        }

        $first = $servers[0];
        if (! is_array($first) || ! is_string($first['url'] ?? null)) {
            return ['https://example.com', 'First server entry has no valid URL; using https://example.com.'];
        }

        $url = $first['url'];

        // Substitute server variables with their default values or a placeholder.
        if (is_array($first['variables'] ?? null)) {
            foreach ($first['variables'] as $varName => $varDef) {
                $default = is_array($varDef) && isset($varDef['default']) ? (string) $varDef['default'] : $varName;
                $url = str_replace('{'.$varName.'}', $default, $url);
            }
        }

        // Strip any remaining unresolved {vars}.
        $url = (string) preg_replace('/\{[^}]+\}/', 'example', $url);
        $url = rtrim($url, '/');

        return [$url, null];
    }

    /**
     * Resolve a $ref pointer within the current document.
     * Only local JSON Pointer refs (#/...) are supported.
     * Throws on external refs or unresolvable paths.
     *
     * @param  array<string>  $seen  Tracks the ref chain to detect cycles.
     */
    public function resolveRef(mixed $node, array $seen = []): mixed
    {
        if (! is_array($node)) {
            return $node;
        }

        if (isset($node['$ref'])) {
            $ref = $node['$ref'];
            if (! is_string($ref)) {
                throw new InvalidArgumentException('$ref values must be strings.');
            }
            if (! str_starts_with($ref, '#/')) {
                throw new InvalidArgumentException("External \$ref '{$ref}' is not supported. Bundle the document before importing.");
            }
            if (in_array($ref, $seen, true)) {
                throw new InvalidArgumentException("Circular \$ref detected: '{$ref}'.");
            }

            $pointer = ltrim(substr($ref, 1), '/');
            $parts = $pointer !== '' ? explode('/', $pointer) : [];
            $resolved = $this->document;
            foreach ($parts as $part) {
                $part = str_replace(['~1', '~0'], ['/', '~'], $part);
                if (! is_array($resolved) || ! array_key_exists($part, $resolved)) {
                    throw new InvalidArgumentException("Could not resolve \$ref '{$ref}': segment '{$part}' not found.");
                }
                $resolved = $resolved[$part];
            }

            return $this->resolveRef($resolved, [...$seen, $ref]);
        }

        $result = [];
        foreach ($node as $k => $v) {
            $result[$k] = $this->resolveRef($v, $seen);
        }

        return $result;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
