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
        return json_encode(array_replace([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Pet Store', 'version' => '1.0.0'],
            'servers' => [['url' => 'https://example.com']],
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

    public function test_throws_on_missing_paths_field(): void
    {
        $doc = json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'x', 'version' => '1']]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/paths/i');
        $this->mapper()->map($doc);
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
        $result = $this->mapper()->map($this->doc(['servers' => null]));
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
        $this->expectExceptionMessageMatches('/External \$ref/');
        $mapper->resolveRef(['$ref' => 'https://example.com/schema.json']);
    }

    public function test_throws_on_relative_file_ref(): void
    {
        $mapper = $this->mapper();
        $mapper->map($this->doc());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/External \$ref/');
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

    // --- path/operation mapping ---

    private function simpleGetDoc(array $extraOperation = []): string
    {
        return json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'Test API', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => array_merge(['operationId' => 'listPets', 'responses' => ['200' => ['description' => 'ok']]], $extraOperation),
                ],
            ],
        ]);
    }

    public function test_maps_simple_get_operation(): void
    {
        $result = $this->mapper()->map($this->simpleGetDoc());
        $this->assertCount(1, $result['items']);
        $item = $result['items'][0];
        $this->assertSame('listPets', $item['name']);
        $this->assertSame('GET', $item['method']);
        $this->assertStringContainsString('/pets', $item['raw_curl']);
        $this->assertFalse($item['path_pattern_enabled']);
    }

    public function test_uses_summary_as_name_when_no_operation_id(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => ['get' => ['summary' => 'List all pets', 'responses' => ['200' => ['description' => 'ok']]]],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertSame('List all pets', $result['items'][0]['name']);
    }

    public function test_falls_back_to_method_path_name(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => ['/pets' => ['post' => ['responses' => ['201' => ['description' => 'created']]]]],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertSame('POST /pets', $result['items'][0]['name']);
    }

    public function test_maps_multiple_methods_on_same_path(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => ['operationId' => 'listPets', 'responses' => ['200' => ['description' => 'ok']]],
                    'post' => ['operationId' => 'createPet', 'responses' => ['201' => ['description' => 'created']]],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertCount(2, $result['items']);
        $methods = array_column($result['items'], 'method');
        $this->assertContains('GET', $methods);
        $this->assertContains('POST', $methods);
    }

    // --- path parameters ---

    public function test_path_parameter_enables_pattern_matching(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets/{petId}' => [
                    'get' => [
                        'operationId' => 'getPet',
                        'parameters' => [['name' => 'petId', 'in' => 'path', 'required' => true, 'example' => 123]],
                        'responses' => ['200' => ['description' => 'ok']],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $item = $result['items'][0];
        $this->assertTrue($item['path_pattern_enabled']);
        // A whole-segment parameter stays a {name} wildcard; the example value is not baked into the URL.
        $this->assertStringContainsString('/pets/{petId}', $item['raw_curl']);
        $this->assertStringNotContainsString('123', $item['raw_curl']);
    }

    public function test_partial_segment_and_hyphenated_parameters_fall_back_to_literal_examples(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/files/{name}.json' => ['get' => [
                    'parameters' => [['name' => 'name', 'in' => 'path', 'required' => true, 'example' => 'report']],
                    'responses' => ['200' => ['description' => 'ok']],
                ]],
                '/orgs/{org-id}/members/{id}' => ['get' => [
                    'parameters' => [['name' => 'org-id', 'in' => 'path', 'required' => true, 'example' => 'acme']],
                    'responses' => ['200' => ['description' => 'ok']],
                ]],
            ],
        ]);
        $items = $this->mapper()->map($doc)['items'];

        $this->assertFalse($items[0]['path_pattern_enabled']);
        $this->assertStringContainsString('/files/report.json', $items[0]['raw_curl']);
        // Only the valid whole-segment {id} stays a wildcard; {org-id} is replaced by its example.
        $this->assertTrue($items[1]['path_pattern_enabled']);
        $this->assertStringContainsString('/orgs/acme/members/{id}', $items[1]['raw_curl']);
    }

    // --- query parameters ---

    public function test_query_parameters_appended_to_url(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'listPets',
                        'parameters' => [
                            ['name' => 'limit', 'in' => 'query', 'example' => 10],
                            ['name' => 'offset', 'in' => 'query', 'example' => 0],
                        ],
                        'responses' => ['200' => ['description' => 'ok']],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertStringContainsString('limit=10', $result['items'][0]['raw_curl']);
        $this->assertStringContainsString('offset=0', $result['items'][0]['raw_curl']);
    }

    // --- header parameters ---

    public function test_header_parameters_added_to_curl(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'listPets',
                        'parameters' => [['name' => 'X-Request-Id', 'in' => 'header', 'example' => 'abc']],
                        'responses' => ['200' => ['description' => 'ok']],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertStringContainsString('X-Request-Id', $result['items'][0]['raw_curl']);
        $this->assertStringContainsString('abc', $result['items'][0]['raw_curl']);
    }

    // --- request body ---

    public function test_json_request_body_added_as_data_raw(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'post' => [
                        'operationId' => 'createPet',
                        'requestBody' => [
                            'content' => [
                                'application/json' => [
                                    'schema' => ['type' => 'object', 'example' => ['name' => 'Fido', 'age' => 3]],
                                ],
                            ],
                        ],
                        'responses' => ['201' => ['description' => 'created']],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $curl = $result['items'][0]['raw_curl'];
        $this->assertStringContainsString('--data-raw', $curl);
        $this->assertStringContainsString('Fido', $curl);
        $this->assertStringContainsString('Content-Type', $curl);
    }

    // --- response mapping ---

    public function test_response_examples_become_mock_responses(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'listPets',
                        'responses' => [
                            '200' => [
                                'description' => 'ok',
                                'content' => [
                                    'application/json' => [
                                        'examples' => [
                                            'empty' => ['value' => []],
                                            'one-pet' => ['value' => [['id' => 1, 'name' => 'Fido']]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $responses = $result['items'][0]['responses'];
        $this->assertCount(2, $responses);
        $this->assertSame(200, $responses[0]['status_code']);
        $labels = array_column($responses, 'external_label');
        $this->assertContains('empty', $labels);
        $this->assertContains('one-pet', $labels);
    }

    public function test_placeholder_response_added_when_no_examples(): void
    {
        $result = $this->mapper()->map($this->simpleGetDoc());
        $item = $result['items'][0];
        $this->assertCount(1, $item['responses']);
        $this->assertSame(200, $item['responses'][0]['status_code']);
        // Should warn about no examples.
        $allWarnings = array_merge($result['warnings'], $item['warnings']);
        $this->assertTrue(array_reduce($allWarnings, fn ($c, $w) => $c || str_contains($w, 'placeholder'), false));
    }

    public function test_multiple_status_codes_produce_separate_responses(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'getPet',
                        'responses' => [
                            '200' => ['description' => 'ok', 'content' => ['application/json' => ['example' => ['id' => 1]]]],
                            '404' => ['description' => 'not found', 'content' => ['application/json' => ['example' => ['error' => 'not found']]]],
                        ],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $codes = array_column($result['items'][0]['responses'], 'status_code');
        sort($codes);
        $this->assertSame([200, 404], $codes);
    }

    // --- tag-based folders ---

    public function test_tags_populate_folders(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => ['get' => ['tags' => ['pets', 'animals'], 'operationId' => 'listPets', 'responses' => ['200' => ['description' => 'ok']]]],
                '/owners' => ['get' => ['tags' => ['pets'], 'operationId' => 'listOwners', 'responses' => ['200' => ['description' => 'ok']]]],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $this->assertContains('pets', $result['folders']);
        $this->assertContains('animals', $result['folders']);
        // De-duplicated.
        $this->assertSame(2, count(array_unique($result['folders'])));
    }

    // --- security warning ---

    public function test_security_on_operation_emits_warning(): void
    {
        $doc = json_encode([
            'openapi' => '3.0.3',
            'info' => ['title' => 'x', 'version' => '1'],
            'servers' => [['url' => 'https://api.example.com']],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'listPets',
                        'security' => [['bearerAuth' => []]],
                        'responses' => ['200' => ['description' => 'ok']],
                    ],
                ],
            ],
        ]);
        $result = $this->mapper()->map($doc);
        $item = $result['items'][0];
        $allWarnings = array_merge($result['warnings'], $item['warnings']);
        $this->assertTrue(array_reduce($allWarnings, fn ($c, $w) => $c || str_contains($w, 'Security scheme'), false));
    }
}
