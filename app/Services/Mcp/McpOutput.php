<?php

namespace App\Services\Mcp;

use App\Models\TestRun;

final class McpOutput
{
    public function safe(array $data, ?TestRun $run = null): array
    {
        $data = app(McpAuditRedactor::class)->redact($data);
        $data = $this->stripScriptSource($data);
        $secrets = $run?->environment->variables()->where('is_secret', true)->get()->pluck('value')->filter(fn ($value) => is_string($value) && $value !== '')->all() ?? [];
        $clean = function ($value) use (&$clean, $secrets) {
            if ($value instanceof \stdClass) {
                return (object) array_map($clean, get_object_vars($value));
            }
            if (is_array($value)) {
                return array_map($clean, $value);
            }

            return is_string($value) && $secrets !== [] ? str_replace($secrets, '[REDACTED]', $value) : $value;
        };

        return $clean($data);
    }

    /** Script source is display-only; strip it from MCP output and idempotency cache so raw JS never leaves via the API. */
    private function stripScriptSource(mixed $value, string $parentKey = ''): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $result = [];
        foreach ($value as $k => $v) {
            if ($parentKey === 'scripts' && is_array($v)) {
                $result[$k] = $this->stripScriptSource(array_diff_key($v, ['source' => null]), (string) $k);
            } else {
                $result[$k] = $this->stripScriptSource($v, (string) $k);
            }
        }

        return $result;
    }
}
