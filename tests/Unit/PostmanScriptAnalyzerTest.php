<?php

namespace Tests\Unit;

use App\Services\Imports\PostmanScriptAnalyzer;
use PHPUnit\Framework\TestCase;

final class PostmanScriptAnalyzerTest extends TestCase
{
    private PostmanScriptAnalyzer $analyzer;

    protected function setUp(): void
    {
        $this->analyzer = new PostmanScriptAnalyzer;
    }

    // ── analyze() ──────────────────────────────────────────────────────────

    public function test_empty_events_returns_empty_array(): void
    {
        self::assertSame([], $this->analyzer->analyze([]));
    }

    public function test_blank_script_is_skipped(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => ['', '   ', '']]]];
        self::assertSame([], $this->analyzer->analyze($events));
    }

    public function test_prerequest_type_is_detected(): void
    {
        $events = [['listen' => 'prerequest', 'script' => ['exec' => ['console.log("hi");']]]];
        $result = $this->analyzer->analyze($events);
        self::assertCount(1, $result);
        self::assertSame('prerequest', $result[0]['type']);
    }

    public function test_test_type_is_default_for_unknown_listen(): void
    {
        $events = [['listen' => 'somethingelse', 'script' => ['exec' => ['x();']]]];
        $result = $this->analyzer->analyze($events);
        self::assertSame('test', $result[0]['type']);
    }

    public function test_line_count_excludes_blank_lines(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => ['line1', '', 'line3', '  ']]]];
        $result = $this->analyzer->analyze($events);
        self::assertSame(2, $result[0]['line_count']);
    }

    public function test_source_joins_exec_array_with_newlines(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => ['a', 'b', 'c']]]];
        $result = $this->analyzer->analyze($events);
        self::assertSame("a\nb\nc", $result[0]['source']);
    }

    public function test_exec_as_string_is_handled(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => "line1\nline2"]]];;
        $result = $this->analyzer->analyze($events);
        self::assertCount(1, $result);
        self::assertSame("line1\nline2", $result[0]['source']);
    }

    public function test_multiple_non_empty_scripts_are_all_returned(): void
    {
        $events = [
            ['listen' => 'prerequest', 'script' => ['exec' => ['pre();']]],
            ['listen' => 'test', 'script' => ['exec' => ['test();']]],
        ];
        $result = $this->analyzer->analyze($events);
        self::assertCount(2, $result);
        self::assertSame('prerequest', $result[0]['type']);
        self::assertSame('test', $result[1]['type']);
    }

    public function test_non_array_event_entries_are_skipped(): void
    {
        self::assertSame([], $this->analyzer->analyze(['not_an_array', null, 42]));
    }

    // ── extractSetNames() ──────────────────────────────────────────────────

    public function test_pm_environment_set_double_quotes(): void
    {
        $source = 'pm.environment.set("authToken", responseBody.token);';
        self::assertSame(['authToken'], $this->analyzer->extractSetNames($source));
    }

    public function test_pm_environment_set_single_quotes(): void
    {
        $source = "pm.environment.set('userId', data.id);";
        self::assertSame(['userId'], $this->analyzer->extractSetNames($source));
    }

    public function test_pm_globals_set_is_extracted(): void
    {
        $source = 'pm.globals.set("globalToken", token);';
        self::assertSame(['globalToken'], $this->analyzer->extractSetNames($source));
    }

    public function test_pm_collection_variables_set_is_extracted(): void
    {
        $source = 'pm.collectionVariables.set("collVar", value);';
        self::assertSame(['collVar'], $this->analyzer->extractSetNames($source));
    }

    public function test_pm_variables_set_is_extracted(): void
    {
        $source = 'pm.variables.set("readLayerVar", val);';
        self::assertSame(['readLayerVar'], $this->analyzer->extractSetNames($source));
    }

    public function test_multiple_distinct_names_are_returned_in_order(): void
    {
        $source = <<<'JS'
            pm.environment.set("tokenA", a);
            pm.globals.set("tokenB", b);
            pm.environment.set("tokenC", c);
            JS;
        self::assertSame(['tokenA', 'tokenB', 'tokenC'], $this->analyzer->extractSetNames($source));
    }

    public function test_duplicate_names_are_deduplicated(): void
    {
        $source = <<<'JS'
            pm.environment.set("token", a);
            pm.globals.set("token", b);
            JS;
        self::assertSame(['token'], $this->analyzer->extractSetNames($source));
    }

    public function test_dynamic_first_argument_is_not_extracted(): void
    {
        $source = 'pm.environment.set(varName, value);';
        self::assertSame([], $this->analyzer->extractSetNames($source));
    }

    public function test_template_literal_first_argument_is_not_extracted(): void
    {
        $source = 'pm.environment.set(`${prefix}Token`, value);';
        self::assertSame([], $this->analyzer->extractSetNames($source));
    }

    public function test_whitespace_around_method_call_is_tolerated(): void
    {
        $source = 'pm . environment . set ( "spacedVar" , val );';
        self::assertSame(['spacedVar'], $this->analyzer->extractSetNames($source));
    }

    public function test_empty_source_returns_empty_array(): void
    {
        self::assertSame([], $this->analyzer->extractSetNames(''));
    }

    public function test_pm_get_calls_are_not_extracted(): void
    {
        $source = 'const v = pm.environment.get("token");';
        self::assertSame([], $this->analyzer->extractSetNames($source));
    }

    public function test_set_names_appear_in_analyze_output(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => ['pm.environment.set("myVar", x);']]]];
        $result = $this->analyzer->analyze($events);
        self::assertSame(['myVar'], $result[0]['set_names']);
    }

    public function test_script_with_no_set_calls_has_empty_set_names(): void
    {
        $events = [['listen' => 'test', 'script' => ['exec' => ['console.log("done");']]]];
        $result = $this->analyzer->analyze($events);
        self::assertSame([], $result[0]['set_names']);
    }
}
