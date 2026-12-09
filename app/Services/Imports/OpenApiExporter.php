<?php

namespace App\Services\Imports;

use App\Models\MockEndpoint;
use App\Models\MockResponse;
use App\Services\Curl\CurlParser;
use App\Services\Curl\ParsedCurl;
use Illuminate\Database\Eloquent\Collection;

/**
 * Serialises MockEndpoint records to an OpenAPI 3.0.3 JSON document.
 *
 * The document is returned as a PHP array; callers encode it to JSON.
 * No external network calls are made; all data comes from the endpoint model.
 */
final readonly class OpenApiExporter
{
    public function __construct(private CurlParser $parser) {}

    /**
     * Build an OpenAPI 3.0.3 document from a collection of endpoints.
     *
     * @param  Collection<int, MockEndpoint>  $endpoints  Loaded with 'responses' and 'collection'.
     */
    public function export(Collection $endpoints, string $title = 'MockDeck Export'): array
    {
        $paths = [];
        $serverUrl = $this->detectServerUrl($endpoints);

        foreach ($endpoints as $endpoint) {
            try {
                $parsed = $this->parser->parse($endpoint->raw_curl);
            } catch (\InvalidArgumentException) {
                continue; // Skip endpoints with invalid curl rather than aborting the whole export.
            }

            $method = strtolower($parsed->method);
            $pathTemplate = $this->extractPathTemplate($endpoint, $parsed->url, $serverUrl);

            if ($pathTemplate === null) {
                continue;
            }

            $paths[$pathTemplate][$method] = $this->buildOperation($endpoint, $parsed, $pathTemplate);
        }

        $document = [
            'openapi' => '3.0.3',
            'info' => ['title' => $title, 'version' => '1.0.0'],
        ];

        if ($serverUrl !== null) {
            $document['servers'] = [['url' => $serverUrl]];
        }

        $document['paths'] = $paths;

        return $document;
    }

    // ── Path extraction ───────────────────────────────────────────────────────

    /**
     * Return the OpenAPI path template for an endpoint.
     *
     * For pattern-enabled endpoints the normalised curl already contains the
     * `{param}` placeholders; for ordinary endpoints the literal URL path is used.
     */
    private function extractPathTemplate(MockEndpoint $endpoint, string $rawUrl, ?string $serverUrl): ?string
    {
        if ($endpoint->path_pattern_enabled) {
            return $this->pathFromNormalized($endpoint->normalized_curl);
        }

        $path = parse_url($rawUrl, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        // Strip the server base path so the OpenAPI path is relative.
        if ($serverUrl !== null) {
            $basePath = parse_url($serverUrl, PHP_URL_PATH) ?? '';
            if ($basePath !== '' && $basePath !== '/' && str_starts_with($path, $basePath)) {
                $path = substr($path, strlen($basePath));
            }
        }

        return $path !== '' ? $path : '/';
    }

    /**
     * Extract the path (without query string) from a normalised curl line.
     *
     * Normalised format: "METHOD\npath[?query]\nheaders\n\nbody"
     */
    private function pathFromNormalized(string $normalizedCurl): ?string
    {
        $lines = explode("\n", $normalizedCurl, 3);
        if (count($lines) < 2 || $lines[1] === '') {
            return null;
        }

        $pathLine = $lines[1];
        $qPos = strpos($pathLine, '?');

        return $qPos !== false ? substr($pathLine, 0, $qPos) : $pathLine;
    }

    /**
     * Derive a common server URL from the first endpoint that has one.
     * Returns null when endpoints have no parseable URL (e.g. all invalid curl).
     */
    private function detectServerUrl(Collection $endpoints): ?string
    {
        foreach ($endpoints as $endpoint) {
            try {
                $parsed = $this->parser->parse($endpoint->raw_curl);
                $scheme = parse_url($parsed->url, PHP_URL_SCHEME);
                $host = parse_url($parsed->url, PHP_URL_HOST);
                $port = parse_url($parsed->url, PHP_URL_PORT);

                if ($scheme && $host) {
                    $url = $scheme.'://'.$host;
                    if ($port !== null) {
                        $url .= ':'.$port;
                    }

                    return $url;
                }
            } catch (\InvalidArgumentException) {
                continue;
            }
        }

        return null;
    }

    // ── Operation building ────────────────────────────────────────────────────

    private function buildOperation(MockEndpoint $endpoint, ParsedCurl $parsed, string $pathTemplate): array
    {
        $operation = [];

        // Tags from collection.
        $tag = $endpoint->collection?->name;
        if ($tag !== null && $tag !== '') {
            $operation['tags'] = [$tag];
        }

        // Human-readable summary from endpoint name.
        if ($endpoint->name !== '') {
            $operation['summary'] = $endpoint->name;
        }

        // operationId derived from name: strip non-word chars and camelCase.
        $operationId = $this->toOperationId($endpoint->name);
        if ($operationId !== '') {
            $operation['operationId'] = $operationId;
        }

        // Path parameters for pattern-enabled endpoints.
        $pathParams = $this->extractPathParams($pathTemplate);
        if ($pathParams !== []) {
            $operation['parameters'] = $pathParams;
        }

        // requestBody from curl body.
        if ($parsed->body !== '') {
            $operation['requestBody'] = $this->buildRequestBody($parsed);
        }

        // Responses from saved mock responses.
        $operation['responses'] = $this->buildResponses($endpoint->responses);

        return $operation;
    }

    /**
     * Slugify an endpoint name into a valid operationId.
     * Runs of non-alphanumeric characters become word boundaries for camelCase.
     */
    private function toOperationId(string $name): string
    {
        $words = preg_split('/[^a-zA-Z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY);
        if (! $words) {
            return '';
        }

        $first = lcfirst($words[0]);
        $rest = array_map('ucfirst', array_slice($words, 1));

        return $first.implode('', $rest);
    }

    /**
     * Parse `{param}` placeholders from a path template into parameter objects.
     *
     * @return list<array<string, mixed>>
     */
    private function extractPathParams(string $pathTemplate): array
    {
        preg_match_all('/\{([^}]+)\}/', $pathTemplate, $matches);
        $params = [];
        foreach ($matches[1] as $name) {
            $params[] = [
                'name' => $name,
                'in' => 'path',
                'required' => true,
                'schema' => ['type' => 'string'],
            ];
        }

        return $params;
    }

    private function buildRequestBody(ParsedCurl $parsed): array
    {
        $ct = $this->contentTypeFromList($parsed->headers) ?? 'text/plain';
        $value = $this->decodeBody($parsed->body, $ct);

        return [
            'content' => [
                $ct => ['example' => $value],
            ],
        ];
    }

    // ── Response building ─────────────────────────────────────────────────────

    /**
     * @param  Collection<int, MockResponse>  $responses
     * @return array<string, mixed>
     */
    private function buildResponses(Collection $responses): array
    {
        if ($responses->isEmpty()) {
            return ['200' => ['description' => 'OK']];
        }

        $result = [];
        $counter = [];

        foreach ($responses as $response) {
            $status = (string) $response->status_code;

            if (! isset($result[$status])) {
                $result[$status] = ['description' => $this->statusDescription($response->status_code)];
            }

            $body = (string) ($response->body ?? '');
            if ($body === '') {
                continue;
            }

            // MockResponse::headers is array<string, string> (key → value associative).
            $ct = $this->contentTypeFromAssoc($response->headers ?? []) ?? 'text/plain';
            $value = $this->decodeBody($body, $ct);

            $label = ($response->external_label !== '' && $response->external_label !== null)
                ? $response->external_label
                : $this->uniqueLabel($status, $counter);

            $result[$status]['content'][$ct]['examples'][$label] = compact('value');
        }

        return $result;
    }

    private function uniqueLabel(string $status, array &$counter): string
    {
        $counter[$status] = ($counter[$status] ?? 0) + 1;

        return "example_{$status}_{$counter[$status]}";
    }

    private function statusDescription(int $code): string
    {
        return match (true) {
            $code < 200 => 'Informational',
            $code < 300 => 'Success',
            $code < 400 => 'Redirection',
            $code < 500 => 'Client error',
            default => 'Server error',
        };
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Extract the Content-Type value from a ParsedCurl-style header list.
     *
     * @param  list<array{name: string, value: string}>  $headers
     */
    private function contentTypeFromList(array $headers): ?string
    {
        foreach ($headers as $header) {
            if (strtolower($header['name']) === 'content-type') {
                return strtok($header['value'], ';') ?: null;
            }
        }

        return null;
    }

    /**
     * Extract the Content-Type value from a MockResponse-style associative header array.
     *
     * @param  array<string, string>  $headers
     */
    private function contentTypeFromAssoc(array $headers): ?string
    {
        foreach ($headers as $name => $value) {
            if (strtolower($name) === 'content-type') {
                return strtok($value, ';') ?: null;
            }
        }

        return null;
    }

    private function decodeBody(string $body, string $contentType): mixed
    {
        if (str_starts_with($contentType, 'application/json')) {
            $decoded = json_decode($body, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $body;
    }
}
