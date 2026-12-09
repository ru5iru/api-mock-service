<?php

namespace App\Services\Imports;

use App\Services\Curl\CurlFormatter;
use App\Services\Curl\CurlParser;
use App\Services\Curl\ParsedCurl;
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
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('The OpenAPI document is not valid JSON: '.$e->getMessage());
        }

        // json_decode with assoc=true maps both [] and {} to PHP arrays; detect JSON
        // arrays by checking the leading character of the trimmed input string.
        $trimmed = ltrim($json);
        if (! is_array($data) || (isset($trimmed[0]) && $trimmed[0] === '[')) {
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

        if (! array_key_exists('paths', $data)) {
            throw new InvalidArgumentException('The OpenAPI document is missing the required "paths" field; no endpoints will be imported.');
        }

        $paths = $data['paths'];
        if (! is_array($paths)) {
            throw new InvalidArgumentException('The "paths" field must be a JSON object; no endpoints will be imported.');
        }

        $warnings = [];
        [$baseUrl, $serverWarning] = $this->resolveServerUrl($data['servers'] ?? null);
        if ($serverWarning !== null) {
            $warnings[] = $serverWarning;
        }

        $items = [];
        $folders = [];
        $operationWarnings = [];

        foreach ($paths as $pathTemplate => $pathItem) {
            if (! is_array($pathItem)) {
                continue;
            }
            $pathItem = $this->resolveRef($pathItem);
            $pathParameters = $this->extractParameters($pathItem['parameters'] ?? []);

            foreach (['get', 'post', 'put', 'patch', 'delete', 'head', 'options'] as $method) {
                if (! isset($pathItem[$method])) {
                    continue;
                }
                $operation = $this->resolveRef($pathItem[$method]);
                if (! is_array($operation)) {
                    continue;
                }

                [$item, $itemWarnings] = $this->mapOperation(
                    $baseUrl, $pathTemplate, strtoupper($method), $operation, $pathParameters
                );

                // Assign collection from the first tag; fall back to the spec title.
                $operationTags = [];
                foreach ($this->list($operation['tags'] ?? [], 'tags') as $tag) {
                    $tag = $this->text($tag);
                    if ($tag !== '') {
                        $operationTags[] = $tag;
                    }
                }
                $item['collection'] = $operationTags !== [] ? $operationTags[0] : $title;

                // Collect unique folder names from tags.
                foreach ($operationTags as $tag) {
                    if (! in_array($tag, $folders, true)) {
                        $folders[] = $tag;
                    }
                }

                $items[] = $item;
                foreach ($itemWarnings as $w) {
                    $operationWarnings[] = $w;
                }
            }
        }

        return [
            'type' => 'openapi',
            'title' => $title,
            '_base_url' => $baseUrl,
            'folders' => $folders,
            'items' => $items,
            'warnings' => array_merge($warnings, $operationWarnings),
        ];
    }

    /**
     * Map one operation (path + method + operation object) to an ImportMapper item.
     *
     * @param  list<array>  $pathParameters  Parameters declared at the path-item level.
     * @return array{0: array, 1: list<string>}
     */
    private function mapOperation(string $baseUrl, string $pathTemplate, string $method, array $operation, array $pathParameters): array
    {
        $warnings = [];

        // Merge path-level and operation-level parameters; operation takes precedence.
        $operationParameters = $this->extractParameters($operation['parameters'] ?? []);
        $merged = $this->mergeParameters($pathParameters, $operationParameters);

        // Build URL with query string.
        [$url, $hasPathPattern, $paramWarnings] = $this->buildUrl($baseUrl, $pathTemplate, $merged);
        $warnings = array_merge($warnings, $paramWarnings);

        // Build headers from header parameters.
        $headers = $this->buildHeaders($merged);

        // Build body.
        [$body, $contentType, $bodyWarnings] = $this->buildBody($operation['requestBody'] ?? null);
        $warnings = array_merge($warnings, $bodyWarnings);
        if ($contentType !== null) {
            $headers[] = ['name' => 'Content-Type', 'value' => $contentType];
        }

        // Security scheme warnings.
        $effectiveSecurity = $operation['security'] ?? null;
        if ($effectiveSecurity !== null && $effectiveSecurity !== []) {
            $warnings[] = "Security scheme on {$method} {$pathTemplate} is not auto-imported; add auth headers to the curl manually.";
        }

        $curl = app(CurlFormatter::class)->format(new ParsedCurl($method, $url, $headers, $body));

        // Build mock responses.
        [$responses, $responseWarnings] = $this->buildResponses($operation['responses'] ?? []);
        $warnings = array_merge($warnings, $responseWarnings);
        if ($responses === []) {
            $warnings[] = "No response examples found for {$method} {$pathTemplate}; a placeholder 200 response will be created.";
            $responses = [['status_code' => 200, 'headers' => [], 'body' => '', 'body_mode' => 'static', 'weight' => 1, 'external_label' => '']];
        }

        $operationId = $this->text($operation['operationId'] ?? '');
        $summary = $this->text($operation['summary'] ?? '');
        $name = $operationId !== '' ? $operationId : ($summary !== '' ? $summary : "{$method} {$pathTemplate}");

        $parsed = app(CurlParser::class)->parse($curl);

        return [[
            'name' => $name,
            'method' => $parsed->method,
            'path' => parse_url($parsed->url, PHP_URL_PATH) ?? $pathTemplate,
            'collection' => null, // Overwritten by map() using the operation's first tag.
            'correlation_key' => strtolower($method).':'.$pathTemplate,
            'raw_curl' => $curl,
            'variant' => null,
            'excluded_query_params' => [],
            'excluded_headers' => [],
            'path_pattern_enabled' => $hasPathPattern,
            'contains_secrets' => false,
            'warnings' => $warnings,
            'responses' => $responses,
            'scripts' => [],
        ], []];
    }

    /**
     * Resolve and normalise a parameters array, deduplicating by (in, name).
     *
     * @return list<array{in: string, name: string, required: bool, example: mixed}>
     */
    private function extractParameters(mixed $raw): array
    {
        $result = [];
        foreach ($this->list($raw, 'parameters') as $param) {
            $param = $this->resolveRef($param);
            if (! is_array($param) || ! isset($param['name'], $param['in'])) {
                continue;
            }
            $result[] = [
                'in' => (string) $param['in'],
                'name' => (string) $param['name'],
                'required' => (bool) ($param['required'] ?? false),
                'example' => $this->paramExample($param),
            ];
        }

        return $result;
    }

    /** Operation params override path params with same (in, name). */
    private function mergeParameters(array $pathParams, array $opParams): array
    {
        $index = [];
        foreach ($pathParams as $p) {
            $index[$p['in'].':'.$p['name']] = $p;
        }
        foreach ($opParams as $p) {
            $index[$p['in'].':'.$p['name']] = $p;
        }

        return array_values($index);
    }

    /**
     * Build the full URL, substituting path params and appending query params.
     * Returns [url, hasPathPattern, warnings].
     *
     * @return array{0: string, 1: bool, 2: list<string>}
     */
    private function buildUrl(string $baseUrl, string $pathTemplate, array $params): array
    {
        $warnings = [];
        $hasPathPattern = false;

        $examples = [];
        foreach ($params as $p) {
            if ($p['in'] === 'path') {
                $examples[$p['name']] = is_scalar($p['example']) ? (string) $p['example'] : $p['name'];
            }
        }

        // MockDeck path patterns are whole-segment wildcards written as {name} in the stored URL, so a
        // segment that is exactly {name} stays a wildcard. Anything else (partial segments such as
        // /files/{name}.json, names with hyphens, repeated names) cannot be a wildcard and is
        // replaced by its example value, matching that literal path only.
        $seen = [];
        $segments = [];
        foreach (explode('/', $pathTemplate) as $segment) {
            if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/D', $segment, $m) === 1 && ! in_array($m[1], $seen, true)) {
                $seen[] = $m[1];
                $hasPathPattern = true;
                $warnings[] = "Path parameter {{$m[1]}} on {$pathTemplate} is matched as a wildcard segment.";
                $segments[] = $segment;

                continue;
            }
            if (str_contains($segment, '{') && preg_match('/\{[^}]+\}/', $segment) === 1) {
                $segment = (string) preg_replace_callback('/\{([^}]+)\}/', static fn (array $m): string => $examples[$m[1]] ?? $m[1], $segment);
                $warnings[] = "Path template {$pathTemplate} has a parameter that is not a whole segment with a simple name; it is matched literally as the example value.";
            }
            $segments[] = $segment;
        }
        $path = implode('/', $segments);

        $url = $baseUrl.$path;

        // Query params.
        $query = [];
        foreach ($params as $p) {
            if ($p['in'] !== 'query') {
                continue;
            }
            $value = is_scalar($p['example']) ? (string) $p['example'] : $p['name'];
            $query[] = rawurlencode($p['name']).'='.rawurlencode($value);
        }
        if ($query !== []) {
            $url .= '?'.implode('&', $query);
        }

        return [$url, $hasPathPattern, $warnings];
    }

    /** Build curl headers from header parameters. */
    private function buildHeaders(array $params): array
    {
        $headers = [];
        foreach ($params as $p) {
            if ($p['in'] !== 'header') {
                continue;
            }
            $value = is_scalar($p['example']) ? (string) $p['example'] : $p['name'];
            $headers[] = ['name' => $p['name'], 'value' => $value];
        }

        return $headers;
    }

    /**
     * Build the curl body from requestBody.
     * Returns [body, contentType|null, warnings].
     *
     * @return array{0: string, 1: string|null, 2: list<string>}
     */
    private function buildBody(mixed $requestBody): array
    {
        if ($requestBody === null) {
            return ['', null, []];
        }

        $requestBody = $this->resolveRef($requestBody);
        if (! is_array($requestBody)) {
            return ['', null, []];
        }

        $content = $requestBody['content'] ?? [];
        if (! is_array($content)) {
            return ['', null, []];
        }

        // Prefer application/json, then form-urlencoded, then first available.
        $preferred = ['application/json', 'application/x-www-form-urlencoded'];
        $mediaType = null;
        $mediaKey = null;
        foreach ($preferred as $ct) {
            if (isset($content[$ct]) && is_array($content[$ct])) {
                $mediaType = $content[$ct];
                $mediaKey = $ct;
                break;
            }
        }
        if ($mediaType === null) {
            foreach ($content as $ct => $mt) {
                if (is_array($mt)) {
                    $mediaType = $mt;
                    $mediaKey = $ct;
                    break;
                }
            }
        }

        if ($mediaType === null || $mediaKey === null) {
            return ['', null, []];
        }

        $example = $this->extractBodyExample($mediaType);
        if ($example === null) {
            return ['', $mediaKey, []];
        }

        if ($mediaKey === 'application/json' || str_contains($mediaKey, 'json')) {
            $body = is_string($example) ? $example : json_encode($example, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

            return [$body, 'application/json', []];
        }

        if ($mediaKey === 'application/x-www-form-urlencoded') {
            if (is_array($example)) {
                $pairs = [];
                foreach ($example as $k => $v) {
                    $pairs[] = rawurlencode((string) $k).'='.rawurlencode(is_scalar($v) ? (string) $v : json_encode($v));
                }
                $body = implode('&', $pairs);
            } else {
                $body = is_string($example) ? $example : '';
            }

            return [$body, 'application/x-www-form-urlencoded', []];
        }

        // Other content types: attempt plain string.
        $body = is_string($example) ? $example : json_encode($example);

        return [$body, $mediaKey, []];
    }

    /**
     * Extract the first usable example value from a media-type object.
     * Checks: mediaType.example, mediaType.examples[*].value, schema.example, schema.default.
     */
    private function extractBodyExample(array $mediaType): mixed
    {
        if (array_key_exists('example', $mediaType) && $mediaType['example'] !== null) {
            return $mediaType['example'];
        }

        if (is_array($mediaType['examples'] ?? null)) {
            foreach ($mediaType['examples'] as $ex) {
                $ex = $this->resolveRef($ex);
                if (is_array($ex) && array_key_exists('value', $ex) && $ex['value'] !== null) {
                    return $ex['value'];
                }
            }
        }

        $schema = isset($mediaType['schema']) ? $this->resolveRef($mediaType['schema']) : null;
        if (is_array($schema)) {
            if (array_key_exists('example', $schema) && $schema['example'] !== null) {
                return $schema['example'];
            }
            if (array_key_exists('default', $schema) && $schema['default'] !== null) {
                return $schema['default'];
            }
        }

        return null;
    }

    /**
     * Extract the first usable example value from a parameter object.
     */
    private function paramExample(array $param): mixed
    {
        if (array_key_exists('example', $param) && $param['example'] !== null) {
            return $param['example'];
        }
        if (is_array($param['examples'] ?? null)) {
            foreach ($param['examples'] as $ex) {
                $ex = $this->resolveRef($ex);
                if (is_array($ex) && array_key_exists('value', $ex)) {
                    return $ex['value'];
                }
            }
        }
        $schema = isset($param['schema']) ? $this->resolveRef($param['schema']) : null;
        if (is_array($schema)) {
            if (array_key_exists('example', $schema)) {
                return $schema['example'];
            }
            if (array_key_exists('default', $schema)) {
                return $schema['default'];
            }
        }

        return $param['name'];
    }

    /**
     * Build mock responses from the OpenAPI responses object.
     * Returns [responses, warnings].
     *
     * @return array{0: list<array>, 1: list<string>}
     */
    private function buildResponses(mixed $responsesObj): array
    {
        $responses = [];
        $warnings = [];

        if (! is_array($responsesObj) || $responsesObj === []) {
            return [$responses, $warnings];
        }

        foreach ($responsesObj as $statusCode => $responseObj) {
            if ($statusCode === 'default') {
                $statusCode = 200;
            }
            $code = (int) $statusCode;
            if ($code < 100 || $code > 599) {
                continue;
            }

            $responseObj = $this->resolveRef($responseObj);
            if (! is_array($responseObj)) {
                continue;
            }

            // Build response-level headers.
            $responseHeaders = [];
            foreach ($this->list($responseObj['headers'] ?? [], 'headers') as $hName => $hDef) {
                $hDef = $this->resolveRef($hDef);
                if (! is_array($hDef)) {
                    continue;
                }
                $value = $hDef['example'] ?? $hDef['schema']['example'] ?? $hDef['schema']['default'] ?? $hName;
                $responseHeaders[$hName] = (string) $value;
            }

            $content = $responseObj['content'] ?? [];
            if (! is_array($content) || $content === []) {
                // No content: produce a body-less placeholder response.
                $warnings[] = "Response {$code} has no body examples; a placeholder response body will be used.";
                $responses[] = $this->responseItem($code, $responseHeaders, '', 'static', '');

                continue;
            }

            // For each media type with examples, produce a mock response.
            $produced = false;
            foreach ($content as $mediaKey => $mediaType) {
                if (! is_array($mediaType)) {
                    continue;
                }

                // Collect named examples.
                if (is_array($mediaType['examples'] ?? null) && $mediaType['examples'] !== []) {
                    foreach ($mediaType['examples'] as $exampleName => $ex) {
                        $ex = $this->resolveRef($ex);
                        if (! is_array($ex) || ! array_key_exists('value', $ex)) {
                            continue;
                        }
                        $value = $ex['value'];
                        $body = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                        $headers = $responseHeaders;
                        if (str_contains($mediaKey, 'json') && ! isset($headers['Content-Type'])) {
                            $headers['Content-Type'] = $mediaKey;
                        }
                        $responses[] = $this->responseItem($code, $headers, $body, 'static', (string) $exampleName);
                        $produced = true;
                    }

                    continue;
                }

                // Inline example.
                $example = $this->extractBodyExample($mediaType);
                if ($example !== null) {
                    $body = is_string($example) ? $example : json_encode($example, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
                    $headers = $responseHeaders;
                    if (str_contains($mediaKey, 'json') && ! isset($headers['Content-Type'])) {
                        $headers['Content-Type'] = $mediaKey;
                    }
                    $responses[] = $this->responseItem($code, $headers, $body, 'static', '');
                    $produced = true;
                }
            }

            if (! $produced) {
                // Content types defined but no examples; produce empty body.
                $responses[] = $this->responseItem($code, $responseHeaders, '', 'static', '');
            }
        }

        return [$responses, $warnings];
    }

    private function responseItem(int $code, array $headers, string $body, string $mode, string $label): array
    {
        return [
            'status_code' => $code,
            'headers' => $headers,
            'body' => $body,
            'body_mode' => $mode,
            'weight' => 1,
            'external_label' => $label,
        ];
    }

    /** Cast a mixed value to a list; warn on non-array. */
    private function list(mixed $value, string $context): array
    {
        if (! is_array($value)) {
            return [];
        }

        return $value;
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
