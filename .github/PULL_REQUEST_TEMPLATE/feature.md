## What and why

<!-- What behaviour does this add and what problem does it solve? -->

## Test plan

- [ ] `make test` passes locally
- [ ] CI `test` job green
- [ ] CI `containers` job green
- [ ] <!-- manual verification step, or delete -->

## Checklist

- [ ] New behaviour has tests
- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No new outbound HTTP call bypasses `CallbackDelivery::validateUrl()`
- [ ] No request headers or body written to any log destination
- [ ] New MCP tool has a permission tier entry in `config/mcp.php` (if applicable)
- [ ] New dashboard route has the `dashboard.access` middleware alias (if applicable)
