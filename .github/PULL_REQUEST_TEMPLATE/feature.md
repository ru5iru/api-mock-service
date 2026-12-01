## Problem

<!-- What gap or pain does this address? One or two sentences is enough.
     e.g. "Agents using the MCP server had no way to preview a template render
     without committing a response body, making iterative authoring difficult." -->

## Approach

<!-- How did you solve it? Mention key design decisions and anything you ruled out.
     e.g. "Added a stateless preview() call to ResponseTemplateEngine that resolves
     Faker bindings against a supplied context map without touching the DB.
     Considered a dry-run flag on the existing save path but that would have
     tangled template errors with validation errors." -->

## Scope

<!-- What is explicitly NOT included in this PR, to set expectations.
     Delete this section if there's nothing worth calling out. -->

## Test plan

- [ ] `make test` passes locally
- [ ] CI `test` job green
- [ ] CI `containers` job green
- [ ] <!-- describe the manual smoke you ran, e.g. "curl'd the new endpoint, confirmed 200 and correct body" -->

## Checklist

- [ ] New behaviour has tests covering the happy path and key failure modes
- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No new outbound HTTP call bypasses `CallbackDelivery::validateUrl()`
- [ ] No request headers or body written to any log destination
- [ ] New MCP tool has a permission tier entry in `config/mcp.php` *(if applicable)*
- [ ] New dashboard route uses the `dashboard.access` middleware alias *(if applicable)*
