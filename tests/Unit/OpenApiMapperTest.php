<?php

namespace Tests\Unit;

use App\Services\Imports\OpenApiMapper;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OpenApiMapperTest extends TestCase
{
    private function mapper(): OpenApiMapper
    {
        return new OpenApiMapper;
    }

    private function doc(array $overrides = []): string
    {
        return json_encode(array_replace_recursive([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Pet Store', 'version' => '1.0.0'],
            'paths' => [],
        ], $overrides), JSON_THROW_ON_ERROR);
    }

    // --- document validation ---

    public function test_rejects_invalid_json(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/not valid JSON/');
        $this->mapper()->map('{not json}');
    }

    public function test_rejects_json_array(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/must be a JSON object/');
        $this->mapper()->map('[]');
    }

    public function test_rejects_swagger_2(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Swagger 2\.0 is not supported/');
        $this->mapper()->map(json_encode(['swagger' => '2.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]));
    }

    public function test_rejects_openapi_31(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/3\.1 is not yet supported/');
        $this->mapper()->map(json_encode(['openapi' => '3.1.0', 'info' => ['title' => 'x', 'version' => '1'], 'paths' => []]));
    }

    public function test_rejects_missing_openapi_field(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Only OpenAPI 3\.0\.x/');
        $this->mapper()->map(json_encode(['info' => ['title' => 'x', 'version' => '1'], 'paths' => []]));
    }

    public function test_rejects_missing_info(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/must have an "info"/');
        $this->mapper()->map(json_encode(['openapi' => '3.0.3', 'paths' => []]));
    }

    // Size limit is enforced via config('mock.portable_config.max_bytes') and covered by feature tests.

    // --- valid document ---

    public static function validVersionsProvider(): array
    {
        return [
            '3.0.0' => ['3.0.0'],
            '3.0.1' => ['3.0.1'],
            '3.0.2' => ['3.0.2'],
            '3.0.3' => ['3.0.3'],
        ];
    }

    #[DataProvider('validVersionsProvider')]
    public function test_accepts_all_30x_versions(string $version): void
    {
        $result = $this->mapper()->map($this->doc(['openapi' => $version]));
        $this->assertSame('openapi', $result['type']);
    }

    public function test_extracts_title(): void
    {
        $result = $this->mapper()->map($this->doc(['info' => ['title' => 'My API', 'version' => '2']]));
        $this->assertSame('My API', $result['title']);
    }

    public function test_title_trims_whitespace(): void
    {
        $result = $this->mapper()->map($this->doc(['info' => ['title' => '  Padded  ', 'version' => '1']]));
        $this->assertSame('Padded', $result['title']);
    }

    public function test_title_fallback_when_empty(): void
    {
        $result = $this->mapper()->map($this->doc(['info' => ['title' => '', 'version' => '1']]));
        $this->assertSame('OpenAPI import', $result['title']);
    }

    public function test_title_fallback_when_missing(): void
    {
        $result = $this->mapper()->map($this->doc(['info' => ['version' => '1']]));
        $this->assertSame('OpenAPI import', $result['title']);
    }

    public function test_returns_empty_items_for_empty_paths(): void
    {
        $result = $this->mapper()->map($this->doc());
        $this->assertSame([], $result['items']);
        $this->assertSame([], $result['folders']);
        $this->assertSame([], $result['warnings']);
    }

    public function test_warns_on_missing_paths_field(): void
    {
        $doc = json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'x', 'version' => '1']]);
        $result = $this->mapper()->map($doc);
        $this->assertNotEmpty($result['warnings']);
        $this->assertStringContainsString('no endpoints will be imported', $result['warnings'][0]);
    }

    public function test_result_has_required_keys(): void
    {
        $result = $this->mapper()->map($this->doc());
        $this->assertArrayHasKey('type', $result);
        $this->assertArrayHasKey('title', $result);
        $this->assertArrayHasKey('folders', $result);
        $this->assertArrayHasKey('items', $result);
        $this->assertArrayHasKey('warnings', $result);
    }

    // --- server URL resolution ---

    public function test_uses_first_server_url(): void
    {
        $result = $this->mapper()->map($this->doc([
            'servers' => [['url' => 'https://api.example.com/v1']],
        ]));
        $this->assertSame('https://api.example.com/v1', $result['_base_url']);
        $this->assertSame([], $result['warnings']);
    }

    public function test_strips_trailing_slash_from_server_url(): void
    {
        $result = $this->mapper()->map($this->doc([
            'servers' => [['url' => 'https://api.example.com/v1/']],
        ]));
        $this->assertSame('https://api.example.com/v1', $result['_base_url']);
    }

    public function test_substitutes_server_variables_with_defaults(): void
    {
        $result = $this->mapper()->map($this->doc([
            'servers' => [[
                'url' => 'https://{env}.example.com/{basePath}',
                'variables' => [
                    'env' => ['default' => 'prod'],
                    'basePath' => ['default' => 'v2'],
                ],
            ]],
        ]));
        $this->assertSame('https://prod.example.com/v2', $result['_base_url']);
    }

    public function test_falls_back_when_no_servers(): void
    {
        $result = $this->mapper()->map($this->doc(['servers' => []]));
        $this->assertSame('https://example.com', $result['_base_url']);
        $this->assertNotEmpty($result['warnings']);
        $this->assertStringContainsString('No servers defined', $result['warnings'][0]);
    }

    public function test_falls_back_when_servers_missing(): void
    {
        $result = $this->mapper()->map($this->doc());
        $this->assertSame('https://example.com', $result['_base_url']);
        $this->assertNotEmpty($result['warnings']);
    }

    public function test_uses_only_first_server(): void
    {
        $result = $this->mapper()->map($this->doc([
            'servers' => [
                ['url' => 'https://first.example.com'],
                ['url' => 'https://second.example.com'],
            ],
        ]));
        $this->assertSame('https://first.example.com', $result['_base_url']);
    }

    // --- $ref resolution ---

    public function test_resolves_local_ref(): void
    {
        $mapper = $this->mapper();
        $doc = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Test', 'version' => '1'],
            'paths' => [],
            'components' => [
                'schemas' => [
                    'Pet' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]],
                ],
            ],
        ];
        $mapper->map(json_encode($doc));
        $resolved = $mapper->resolveRef(['$ref' => '#/components/schemas/Pet']);
        $this->assertSame(['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]], $resolved);
    }

    public function test_throws_on_external_ref(): void
    {
        $mapper = $this->mapper();
        $mapper->map($this->doc());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/External \\\$ref/');
        $mapper->resolveRef(['$ref' => 'https://example.com/schema.json']);
    }

    public function test_throws_on_relative_file_ref(): void
    {
        $mapper = $this->mapper();
        $mapper->map($this->doc());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/External \\\$ref/');
        $mapper->resolveRef(['$ref' => './other.yaml#/components/schemas/Pet']);
    }

    public function test_throws_on_unresolvable_ref(): void
    {
        $mapper = $this->mapper();
        $mapper->map($this->doc());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Could not resolve/');
        $mapper->resolveRef(['$ref' => '#/components/schemas/Missing']);
    }

    public function test_throws_on_circular_ref(): void
    {
        $mapper = $this->mapper();
        $doc = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'paths' => [],
            'components' => ['schemas' => ['Loop' => ['$ref' => '#/components/schemas/Loop']]],
        ];
        $mapper->map(json_encode($doc));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Circular/');
        $mapper->resolveRef(['$ref' => '#/components/schemas/Loop']);
    }

    public function test_resolves_nested_refs(): void
    {
        $mapper = $this->mapper();
        $doc = [
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'paths' => [],
            'components' => [
                'schemas' => [
                    'Name' => ['type' => 'string'],
                    'Pet' => ['properties' => ['name' => ['$ref' => '#/components/schemas/Name']]],
                ],
            ],
        ];
        $mapper->map(json_encode($doc));
        $resolved = $mapper->resolveRef(['$ref' => '#/components/schemas/Pet']);
        $this->assertSame(['type' => 'string'], $resolved['properties']['name']);
    }
}
