# Architecture

The full architecture and extension guide is at **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)**. This file is a quick-reference summary for agents and contributors. Read the full document before making structural changes.

---

## Core design principles

- **Administration and invocation are separated.** `routes/web.php` owns the dashboard; `routes/mock.php` owns the invocation + MCP runtime. They share no state at request time.
- **One canonicalization implementation.** `CurlNormalizer` is the only place canonicalization happens. Any change to its output is a stored-digest-breaking event and requires a migration.
- **Fixed-set matching.** `CurlHasher::variants()` produces exactly five candidate digests (V1–V5). Do not add a sixth without updating the invocation pipeline and tests.
- **Request logs never enter the database.** `MockRequestLogger` writes rotating files / stdout only. It records metadata (masked URL, status, timing) — never headers or body.
- **Portable configuration is a strict boundary.** `Services/Config` is the only layer that converts between Eloquent models and the portable JSON format. No other service reproduces import/export logic.

---

## Request lifecycle

```
Incoming HTTP request
  → routes/mock.php
  → throttle:mock-invoke
  → ResolveTestRun
  → MockInvocationController
      → IncomingRequestFactory      (parse + validate)
      → CurlNormalizer              (canonicalize)
      → CurlHasher::variants()      (5 candidate digests)
      → EndpointMatcher             (single IN (...) query)
      → ResponseSelector            (weighted random)
      → FaultInjectionService       (opt-in fault plan)
      → ResponseTemplateEngine      (Faker template render)
      → HTTP response
      → MockRequestLogger           (async metadata log)
      → DeliverCallback (job)       (async, if configured)
```

---

## MCP request lifecycle

```
Incoming MCP request
  → routes/mock.php
  → McpBoundary                     (Origin check + payload size)
  → throttle:mcp-auth               (30 req/min — pre-auth quota)
  → AuthenticateMcpCredential       (token + revocation check)
  → throttle:mcp                    (60 req/min — post-auth quota)
  → AuditRejectedMcpCalls
  → MCP tool handler
      → McpIdempotency              (transaction guard)
      → domain service              (CRUD / verify / diagnostics)
      → McpInvocation::save()       (target auto-redacted via mutator)
```

---

## Key service contracts

| Service | Contract |
|---------|----------|
| `CurlNormalizer` | Deterministic; output changes = migration required |
| `CallbackDelivery::validateUrl()` | `public`, returns `void`, throws `\InvalidArgumentException` on rejection |
| `ConfigImporter` | Two-phase: `preview()` → `apply()` with SHA-256 digest verification |
| `ResponseTemplateEngine` | Stateless render; `preview()` does not persist |
| `McpAuditRedactor` | Called automatically by `McpInvocation.target` Attribute mutator |
| `RequestCredentialPolicy::maskUrl()` | Masks sensitive query params in logged URLs |
| `MockRequestLogger` | Metadata only — never logs headers, body, or response content |

---

## Database tables

| Table | Contents |
|-------|----------|
| `mock_endpoints` | UUID, raw curl, canonical text, digest, signature version, flags |
| `mock_responses` | UUID, status, headers, body, delay, weight, template, callback config (signing secret encrypted) |
| `callback_attempts` | Encrypted resolved requests, retry/result metadata |
| `revisions` | Immutable JSON snapshots per endpoint/response; no cascading FK by design |
| `mcp_invocations` | Redacted MCP audit rows; pruned after 90 days |
| `jobs` / `failed_jobs` | Laravel queue backing for `DeliverCallback` |

Request events are **never** stored in PostgreSQL.

---

## Failure semantics (preserved as API behaviour)

| Condition | Response |
|-----------|----------|
| URL cannot be normalized | JSON 400 with safe diagnostic |
| No matching endpoint | JSON 404 with method and mock URL |
| Endpoint has no response | JSON 500 naming the endpoint ID |
| Template render error | JSON 500 with path/token; `X-MockDeck-Template-Error: 1` |
| Endpoint + response found | Configured status, headers, body, bounded delay |

Do not change these responses without updating the client contract in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

---

## Where to look for more

| Topic | File |
|-------|------|
| Full architecture + extension guide | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Operator setup | [docs/SETUP.md](docs/SETUP.md) |
| User feature guide | [docs/USER_GUIDE.md](docs/USER_GUIDE.md) |
| MCP protocol | [docs/MCP.md](docs/MCP.md) |
| Verification API | [docs/VERIFICATION_API.md](docs/VERIFICATION_API.md) |
| Import / export format | [docs/CONFIG_IMPORT_EXPORT.md](docs/CONFIG_IMPORT_EXPORT.md) |
| Postman import | [docs/POSTMAN_IMPORT.md](docs/POSTMAN_IMPORT.md) |
| HTTPS setup | [docs/HTTPS.md](docs/HTTPS.md) |
| Agent conventions | [AGENTS.md](AGENTS.md) |
| Contributing | [CONTRIBUTING.md](CONTRIBUTING.md) |
| Security policy | [SECURITY.md](SECURITY.md) |
| Key design decisions and rationale | [DECISION_LOG.md](DECISION_LOG.md) |
| Non-obvious constraints and pitfalls | [LEARNINGS.md](LEARNINGS.md) |
