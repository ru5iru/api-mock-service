# Changelog

All notable changes to MockDeck are documented here.

## [Unreleased]

### Added

- **MCP `export_openapi`** — read-only, run-scoped export of an agent's mocks as an OpenAPI 3.0.3 document (redacted, capped at 200 mocks and the upload size limit). Tool count is now 21.

### Fixed

- **OpenAPI import** — whole-segment path parameters (`/users/{id}`) are now kept as wildcard segments. They were replaced by their example value, so imported mocks only matched that one id. Partial-segment or hyphenated parameters still fall back to a literal example, with a warning.

### Added

- **OpenAPI 3.0 import/export** — import OpenAPI 3.0.x JSON as mocks (local `$ref`, path/query/header parameters, request and response examples, tag collections, correlation-key update/clone modes) and export mocks as an OpenAPI 3.0.3 document, from the dashboard Import / Export page.
- **MCP** — `preview_openapi_import` (`read`) and `apply_openapi_import` (`write`, idempotent), bringing the tool count to 20.

## [1.0.0] - 2026-12-02

### Added

- **MCP server** — 18 tools in three phases covering the full mock lifecycle:
  - Phase 1 (core CRUD): `start_test_run`, `create_mock`, `update_mock`, `list_test_runs`, `list_mocks`, `get_mock`, `validate_mock`, `get_mock_url`, `reset_test_run`, `finish_test_run`
  - Phase 2 (diagnostics + verification): `peek_next_response`, `explain_match`, `get_unmatched_requests`, `get_calls`, `assert_calls`
  - Phase 3 (templates + Postman): `preview_template`, `apply_postman_import`, `preview_postman_import`
  - Credential lifecycle with per-run scoping, revocation and 90-day audit log pruning
  - Two-tier rate limiting: `throttle:mcp-auth` (30 req/min, pre-auth) → `throttle:mcp` (60 req/min, post-auth)
  - `McpAuditRedactor` auto-redacts secrets from MCP audit rows via `McpInvocation.target` Attribute mutator
  - MCP idempotency guard (`McpIdempotency`) prevents duplicate writes under concurrent tool calls
  - Origin validation (`McpBoundary`) with configurable `allowed_origins` in `config/mcp.php`
  - Transport: `laravel/mcp 1.0.2`, protocol `2025-11-25`

- **Wave 2 matching** — extended endpoint matching capabilities:
  - Path-parameter matching: whole path segments such as `{id}` match any value and expose `$request.path.id` in templates and callbacks
  - Header exclusions (`excluded_headers`) and query exclusions (`excluded_query_params`) allow partial matching by omitting specific fields from the canonical signature
  - Fault injection: configurable error plans (delay, timeout, HTTP error) on a per-response basis
  - Response rules: conditional response selection using header, query and body JSON-path conditions with `equals`, `contains`, `regex` and `exists` operators

- **Verification API** — `mdv_` bearer token authentication for CI assertions:
  - `GET /api/v1/verify/endpoints/{uuid}/calls` — read bounded evidence (20 recent calls, 64 fields, 256-byte scalars, 64 KiB body limit)
  - `POST /api/v1/verify/endpoints/{uuid}/assert` — assert call counts with optional field-matching conditions
  - `POST /api/v1/verify/endpoints/{uuid}/reset` — reset counters for a single endpoint/environment
  - `POST /api/v1/verify/reset-all` — reset all endpoint counters in an environment
  - Sensitive field names (authorization, cookie, password, secret, token, etc.) retain hash-only projections

- **Postman Collection import** — imports Postman Collection v2.1 JSON:
  - Nested folders flatten to `Folder / Subfolder` MockDeck Collections
  - Variable resolution via companion Environment file or exclusion mode
  - `{{variable}}` path segments map to `{name}` path-parameter matching (Wave 2)
  - Partial-segment variables stay literal with a warning
  - Bearer, Basic, API-key and `noauth` auth types imported; others generate a warning
  - All five body modes supported (raw JSON/text, urlencoded, formdata text, GraphQL, none)
  - Saved response examples become MockDeck responses; Postman dynamic variable mapping (`$guid`, `$timestamp`, etc.)
  - Correlation key enables Update matching and batch undo
  - MCP tools `preview_postman_import` / `apply_postman_import` for agent-driven import

- **Portable configuration format v1.5** — native JSON export/import with backward compatibility for versions 1, 1.0, 1.1, 1.2, 1.3, 1.4:
  - Two-phase import: `ConfigImporter::preview()` caches a SHA-256 digest; `ConfigImporter::apply()` verifies it before writing
  - Import modes: create-only, upsert (update matching), clone
  - `external_source` field on endpoints and `external_label` on responses for Postman import provenance
  - Secret handling: callback signing secrets and environment values exported with encryption markers

- **Collections, tags and environments**:
  - Endpoints grouped into Collections (flat, named, 255-byte limit)
  - Tags on endpoints for filtering and bulk operations
  - Environments with named variables; active environment affects instance-wide mock traffic
  - Environment variable encryption at rest; secret values write-only in the dashboard
  - Per-environment verification counters and evidence windows

- **Response templating** — FakerPHP binding in response bodies:
  - `{{method.argument}}` syntax resolved at serve time against the active environment
  - `ResponseTemplateEngine` stateless render; `preview()` does not persist
  - JSON Builder with schema rows, Faker catalog picker and argument inputs
  - Template errors return HTTP 500 with `X-MockDeck-Template-Error: 1` and path/token diagnostic

- **Callback simulation** — async outbound HTTP notifications on match:
  - `CallbackDelivery::validateUrl()` enforces SSRF validation: private ranges, loopback, link-local, metadata endpoints, and IPv6 blocked; bracket stripping for `[::1]`-style URLs
  - HMAC-SHA256 signing of raw resolved body bytes; configurable secret per response
  - `DeliverCallback` queue job with `ShouldBeEncrypted` and 3 retries; callback attempts logged to `callback_attempts` table
  - Resend action in the dashboard log inspector

- **Request logging** — structured metadata log (never headers or body):
  - `MockRequestLogger` writes rotating files / stdout only
  - Logged fields: masked URL (sensitive query params hidden), method, status, timing, matched endpoint ID, environment
  - `RequestCredentialPolicy::maskUrl()` strips sensitive parameter values

- **Dashboard workbench v7 UI**:
  - Persistent top bar, left navigation rail (52px desktop, 40px mobile), contextual sidebar (252px), context drawer at ≤950px
  - Light / Dark / System themes with no flash on load; warm amber accent palette
  - Single-key shortcuts (N, /, ?); Ctrl+Enter / ⌘+Enter saves
  - Request/Matching/Responses split editor; Callback and Settings tabs
  - Endpoint history dialog with before/after diff viewer
  - Log inspector with compact (69px) and comfortable (84px) density
  - Import/export workspace with Postman and native transfer
  - In-app Documentation section with 60ch prose column, section links and copy commands
  - v7 CSS design system: `public/css/tokens.css`, `public/css/app.css`; JetBrains Mono self-hosted
  - `make design-validate` / `scripts/validate_design_tokens.py` verify token coverage and contrast ratios

- **Five-variant matching** — `CurlHasher::variants()` produces V1–V5 header policies; `EndpointMatcher` sends all five in one `IN (...)` indexed query

- **Revisions** — immutable JSON snapshots per endpoint/response; no cascading FK by design; History dialog shows diff

- **MCP invocation pruning** — `PruneMcpInvocations` command removes rows older than 90 days; `PruneFailed*` for queue jobs

### Changed

- **License**: changed from MIT to [PolyForm Strict License 1.0.0](https://polyformproject.org/licenses/strict/1.0.0). Previously released MIT versions remain available under their original terms. See `LICENSE`, `licenses/MIT-HISTORICAL.txt` and `docs/LICENSING.md`.
- Port default changed from `8080` to **18473**
- Config format advanced from 1.0 through **1.5**; each version backward-compatible with previous

### Fixed

#### Security audit R1 (21 findings)

- SQL injection risk in raw query construction — now uses `?` bound parameters throughout
- Missing `Content-Security-Policy`, `X-Content-Type-Options`, `Referrer-Policy` and `Permissions-Policy` headers added to Nginx config
- Dashboard rate limiting on login route
- MCP credential revocation checked on every authenticated request
- Queue payload encryption (`ShouldBeEncrypted`) on `DeliverCallback`
- Response body size limits enforced
- `SESSION_SECURE_COOKIE=true` enforced in `.env.example`
- `server_tokens off` in all Nginx server blocks
- Low/nit items: file upload size cap, missing CSRF on unauthenticated endpoints, header injection in response authoring

#### Security audit R2 (7 findings)

- **R2-01 (critical)**: IPv6 SSRF bypass — `CallbackDelivery::validateUrl()` now strips URL brackets (`[::1]` → `::1`) before `filter_var(FILTER_VALIDATE_IP)`; without this, `http://[::1]/hook` and `http://[fc00::1]/hook` passed unblocked
- **R2-02**: Missing unit tests for `validateUrl()` — full unit test suite added in `tests/Unit/CallbackDeliveryValidateUrlTest.php`
- **R2-03**: Config export included MCP credential hashes — now excluded from all exports
- **R2-04**: Docker `chown` did not cover `/var/www/html` — entrypoint extended; www-data can now write `.env` on first start
- **R2-05**: Nginx `server_tokens` missing from internal virtual hosts — suppressed in all server blocks
- **R2-06**: Session `Secure` flag lacked a default — `SESSION_SECURE_COOKIE` now has no default; `.env.example` sets `true` explicitly
- **R2-07**: IPv6 SSRF bypass (same as R2-01; recorded as separate audit item)
