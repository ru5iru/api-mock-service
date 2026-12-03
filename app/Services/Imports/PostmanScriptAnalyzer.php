<?php

namespace App\Services\Imports;

/**
 * Inert static analysis of Postman event arrays.
 *
 * Scripts are NEVER executed. This class reads source text and applies
 * regex heuristics only. No JavaScript interpreter is involved.
 */
final class PostmanScriptAnalyzer
{
    /**
     * Collect script metadata from a Postman events array.
     *
     * @param  list<mixed>  $events  The raw `event` array from a Postman item/folder/collection.
     * @return list<array{type: string, line_count: int, source: string, set_names: list<string>}>
     *                                                                                             One entry per non-empty script, in document order.
     *                                                                                             `type`       — 'prerequest' or 'test'
     *                                                                                             `line_count` — number of non-empty lines
     *                                                                                             `source`     — full source text (joined lines, never executed)
     *                                                                                             `set_names`  — variable names extracted from pm.*.set("name", …) calls
     */
    public function analyze(array $events): array
    {
        $results = [];
        foreach ($events as $event) {
            if (! is_array($event)) {
                continue;
            }
            $exec = $event['script']['exec'] ?? [];
            $lines = is_array($exec)
                ? array_map(fn (mixed $line): string => is_scalar($line) ? (string) $line : '', $exec)
                : (is_string($exec) ? explode("\n", $exec) : []);

            $source = implode("\n", $lines);
            if (trim($source) === '') {
                continue;
            }
            $listen = is_string($event['listen'] ?? null) ? $event['listen'] : '';
            $type = $listen === 'prerequest' ? 'prerequest' : 'test';
            $nonEmptyLines = count(array_filter($lines, fn (string $l): bool => trim($l) !== ''));

            $results[] = [
                'type' => $type,
                'line_count' => $nonEmptyLines,
                'source' => $source,
                'set_names' => $this->extractSetNames($source),
            ];
        }

        return $results;
    }

    /**
     * Extract variable names from static pm.*.set("name", …) call sites.
     *
     * Matches string-literal first arguments only. Dynamic arguments (variables,
     * template literals, expressions) are intentionally skipped — they cannot be
     * resolved without execution.
     *
     * Recognized call forms:
     *   pm.globals.set("name", …)
     *   pm.environment.set("name", …)
     *   pm.collectionVariables.set("name", …)
     *   pm.variables.set("name", …)   (read-layer alias)
     *
     * @return list<string> Deduplicated variable names, in first-seen order.
     */
    public function extractSetNames(string $source): array
    {
        $pattern = '/\bpm\s*\.\s*(?:globals|environment|collectionVariables|variables)\s*\.\s*set\s*\(\s*(["\'])([^"\']+)\1/';
        preg_match_all($pattern, $source, $matches, PREG_SET_ORDER);

        $names = [];
        $seen = [];
        foreach ($matches as $match) {
            $name = $match[2];
            if (! isset($seen[$name])) {
                $names[] = $name;
                $seen[$name] = true;
            }
        }

        return $names;
    }
}
