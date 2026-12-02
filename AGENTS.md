# MockDeck — Agent guide

This file is intended to be read by AI coding agents at the start of any session on MockDeck. It describes the architecture, invariants, testing workflow, and conventions you must follow when working on this repository.

**Also read at session start:**

| File | When it matters |
|------|-----------------|
| [DECISION_LOG.md](DECISION_LOG.md) | Before proposing any structural change — explains *why* key design choices were made and what must not be undone |
| [LEARNINGS.md](LEARNINGS.md) | Before touching PHP services, Playwright tests, Docker config, or CI — catalogues non-obvious constraints and pitfalls |

---

## Repository layout

```
app/
  Console/Commands/       Artisan commands (Prune*, PruneMcpInvocations, …)
  Http/
    Controllers/          Dashboard + invocation controllers
    Middleware/           DashboardAccess, McpBoundary, AuthenticateMcpCredential, …
  Jobs/                   DeliverCallback (queued, encrypted, 3 retries)
  Livewire/               Dashboard components — all dashboard CRUD lives here
  Models/                 Eloquent models; McpInvocation has an auto-redacting mutator
  Services/
    Callbacks/            CallbackDelivery — SSRF validation + HMAC signing
    Config/               Import/export boundary (ConfigImporter, ConfigExporter)
    Curl/                 CurlParser, CurlHasher, CurlNormalizer (canonicalization)
    Logging/              MockRequestLogger — metadata only, never headers/body
    Mcp/                  McpAuditRedactor, McpIdempotency, MCP tool handlers
    Mutations/            EndpointRequestService, response selection
    Templates/            ResponseTemplateEngine, FakerPHP binding
config/
  mock.php                All application-specific tunables
  mcp.php                 MCP permission tiers and allowed_origins
docker/
  nginx/                  default.conf, http-internal.conf, same-port.conf, https.conf, app-locations.conf
  entrypoint.sh           First-start .env copy, storage chown, migration guard
routes/
  web.php                 Dashboard (guarded by DashboardAccess)
  mock.php                Invocation + MCP endpoints
  verification.php        Verification API (VerifyApiToken)
tests/
  Feature/                PHPUnit feature tests (SQLite, in-memory)
  Unit/                   PHPUnit unit tests
  Browser/                Playwright smoke tests (Node)
  Frontend/               Node --test frontend unit tests
  Setup/                  Python setup-script tests
```

---

## Architecture invariants — do not break these

### Canonicalization
`CurlNormalizer` is the **only** canonicalization implementation. Any change to its output is a stored-signature-breaking migration. If you change normalization rules, you must also write a migration that reparses `raw_curl` and rebuilds every stored canonical/hash. Never bypass `CurlNormalizer` to compute a hash.

### Five-variant matching
`CurlHasher::variants()` produces exactly five candidate digests (V1–V5 header policies). `EndpointMatcher` sends them all in one `IN (...)` query. **Do not add a V6 policy** without adding the corresponding invocation candidate, `CurlNormalizer` logic, and tests. Breaking the fixed-set guarantee prevents indexed lookups.

### Route middleware order on `routes/mock.php`
MCP routes must keep this exact stack order:
```
McpBoundary → throttle:mcp-auth → AuthenticateMcpCredential → throttle:mcp → AuditRejectedMcpCalls
```
Auth must come after the first rate limiter so unauthenticated callers consume the pre-auth quota, not the post-auth quota. Never reorder.

### SSRF validation in `CallbackDelivery::validateUrl()`
`validateUrl()` is `public`, returns `void`, and throws `\InvalidArgumentException` on rejection. The method strips IPv6 URL brackets (`[::1]` → `::1`) before calling `filter_var(FILTER_VALIDATE_IP)`. Do not remove this bracket-strip step — without it, `http://[::1]/hook` and `http://[fc00::1]/hook` pass unblocked.

### Request logs never enter PostgreSQL
`MockRequestLogger` writes only to rotating files / stdout. It logs metadata (URL with sensitive query params masked, status, timing) — never request headers, body, or response body. Do not add DB writes to the logger.

### `McpInvocation.target` auto-redaction
The `target` Attribute mutator on `McpInvocation` calls `McpAuditRedactor::redact()` on every write. This is the primary audit-log sanitization mechanism. Do not remove it, and do not add a second `target` setter.

### Config import is two-phase
Every import goes through `ConfigImporter::preview()` then `ConfigImporter::apply()`. Preview caches a SHA-256 digest; apply verifies it. Never merge these into a single operation.

### Session cookie flags
`SESSION_SECURE_COOKIE=true` must be set in `.env.example`. `config/session.php` reads `env('SESSION_SECURE_COOKIE')` with no default — leaving it unset in `.env.example` silently disables the `Secure` flag on HTTPS deployments.

---

## Development environment

```bash
make setup       # generates .env, fills placeholder secrets
make up          # docker compose up --build --wait
make health      # checks APP_URL/up
make shell       # sh into the app container
```

Credentials are written to `.env` by `make setup`. The dashboard is at `http://localhost:18473/dashboard` by default.

---

## Running tests

| Command | What it runs |
|---------|-------------|
| `make test` | Full PHPUnit suite (SQLite in-memory, no Docker DB needed) |
| `make test-unit` | Unit suite only |
| `make test-feature` | Feature suite only |
| `make mcp-test` | MCP-scoped tests |
| `make mcp-offline-test` | MCP with network=none (real client) |
| `make frontend-test` | Node --test frontend unit tests |
| `make browser-test` | Playwright read-only smoke (needs running instance) |
| `make lint` | Pint style check (no writes) |
| `make format` | Pint style fix |
| `make validate` | Full CI-equivalent gate: compose + tokens + setup + frontend + image + composer + pint + phpunit |

Run `make test` before every commit. Run `make validate` before opening a PR.

---

## Code conventions

- **PHP 8.3** — use `readonly`, `enum`, intersection types, and named arguments where they clarify intent.
- Class modifiers: use `final` for all concrete service classes, controllers, jobs, and commands; never `final` on abstract classes or interfaces.
- Services that have dependencies are constructor-injected. Use the Laravel container — do not `new` service classes directly in tests (many are `final readonly`).
- All `DB::raw()` and `whereRaw()` calls must use `?` bound parameters, never string interpolation.
- Never use `eval()`, `exec()`, `shell_exec()`, `passthru()`, or `unserialize()`.
- JSON responses use `response()->json()`; never `echo` or `print` in controllers.
- Laravel Pint enforces code style. Run `make format` after editing PHP. CI will fail on style violations.

---

## Sensitive areas requiring extra care

| Area | File | Why |
|------|------|-----|
| SSRF gate | `app/Services/Callbacks/CallbackDelivery.php` | Real outbound network calls; IPv6 bracket stripping is critical |
| Canonicalization | `app/Services/Curl/CurlNormalizer.php` | Stored digest depends on exact output |
| Secret redaction | `app/Services/Mcp/McpAuditRedactor.php` | Strips credentials from MCP audit rows |
| Import boundary | `app/Services/Config/ConfigImporter.php` | Two-phase; must verify digest on apply |
| Auth middleware | `app/Http/Middleware/AuthenticateMcpCredential.php` | Must re-check revocation on every request |
| Rate limiters | `app/Providers/AppServiceProvider.php` | Named limiters (`mock-invoke`, `mcp-auth`, `mcp`, `verification`) must not be loosened |

---

## Commit and branch conventions

Branch names:
```
feat/<short-description>
fix/<short-description>
docs/<short-description>
refactor/<short-description>
test/<short-description>
```

**Before making any commit, ask the operator:**
1. Which co-authors (if any) should be attributed — name and email or GitHub noreply address.
2. Whether a tool/session identifier trailer should be included (e.g. a session URL or agent identifier).
3. Any other project-specific trailer lines they require for this session.

Never invent or assume attribution details. If the operator does not respond, omit all attribution trailers and note in the commit body that attribution was not provided.

Commit message format:
```
<type>(<scope>): <short imperative summary>

<optional body — what problem this solves and why this approach>

[Co-Authored-By: <name> <email>  ← only if operator confirmed]
[<any other trailers confirmed by operator>]
```

PR description: use the matching template from `.github/PULL_REQUEST_TEMPLATE/` — one file per branch type (`feature.md`, `fix.md`, `docs.md`, `refactor.md`, `test.md`). See [CONTRIBUTING.md](CONTRIBUTING.md) for how to select a template from the CLI or the GitHub web UI.

Squash-merge after CI is green and at least one review has approved. Delete the branch after merge.

---

## CI jobs

| Job | Environment | Covers |
|-----|-------------|--------|
| `test` | SQLite · PHP 8.3 · Playwright | PHPUnit + Playwright browser smoke |
| `containers` | Docker + PostgreSQL 16 | Compose validation + DB-backed feature tests |

Both jobs must be green before merge.

---

## Things never to do

- Do not `git add -A` or `git add .` — always stage specific files to avoid committing `.env`, credentials, or build artifacts.
- Do not skip hooks with `--no-verify`.
- Do not force-push to `main`.
- Do not change the PolyForm Strict License without Rusiru's explicit instruction.
- Do not add a new outbound HTTP call without routing it through `CallbackDelivery::validateUrl()` first.
- Do not write request headers or body to any log destination.
- Do not add a new dashboard route without the `dashboard.access` middleware alias.
- Do not add a new MCP tool without a corresponding permission tier entry in `config/mcp.php`.
