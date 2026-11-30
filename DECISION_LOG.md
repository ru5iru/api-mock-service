# Decision log

This file records key non-trivial decisions made during the development of MockDeck. Each entry explains what was decided, why, and what trade-offs were accepted. Entries are newest-first.

Agent note: read this file at the start of any session before proposing changes in the areas covered below.

---

## 2026-11 — IPv6 bracket stripping in SSRF validation (R2-07)

**Decision:** Strip brackets from IPv6 host literals before calling `filter_var(FILTER_VALIDATE_IP)` in `CallbackDelivery::validateUrl()`.

**Why:** PHP's `parse_url('http://[::1]/hook')['host']` returns `'[::1]'` — brackets preserved per RFC 3986. `filter_var('[::1]', FILTER_VALIDATE_IP)` returns `false` because the brackets are not part of the IP address syntax. Without the strip step, `http://[::1]/hook` and `http://[fc00::1]/hook` bypass the SSRF gate entirely.

**Fix:** `$rawIp = strlen($host) >= 2 && $host[0] === '[' && substr($host, -1) === ']' ? substr($host, 1, -1) : $host;` — applied before every `filter_var` call on the host.

**Trade-offs:** None. The correct fix is unambiguous.

---

## 2026-11 — Five-variant matching (V1–V5)

**Decision:** `CurlHasher::variants()` produces exactly five candidate digests covering different header normalization policies. `EndpointMatcher` sends all five in a single `IN (...)` query.

**Why:** A fixed variant set enables a single indexed lookup per invocation. An open-ended or extensible set would require either N lookups or a full table scan. The five policies cover the meaningful combinations of header case and presence sensitivity without combinatorial explosion.

**Consequence:** Adding a sixth variant (V6) is not a free change. It requires: a new `CurlNormalizer` policy, a new entry in `CurlHasher::variants()`, a migration to recompute stored digests, and updated tests. Never add a V6 without all four changes.

---

## 2026-11 — No DNS resolution in SSRF validation

**Decision:** `CallbackDelivery::validateUrl()` blocks reserved/private IPv4 and IPv6 ranges by IP address, but does not perform a DNS lookup to resolve hostnames before allowing them.

**Why:** Synchronous DNS resolution on every callback delivery attempt adds meaningful latency. It is also bypassable via DNS rebinding: a hostname that resolves to a public IP at validation time may resolve to a private IP at delivery time. The stated control for hostname-based SSRF is network-layer egress firewall rules applied to the Docker network. DNS-based filtering creates a false sense of security against a threat it cannot reliably block.

**Trade-offs:** A deployment without egress firewall rules relies on the operator to configure them. This is documented in [SECURITY.md](SECURITY.md) and [docs/SETUP.md](docs/SETUP.md).

---

## 2026-11 — PolyForm Strict License 1.0.0

**Decision:** MockDeck is released under the PolyForm Strict License 1.0.0, not MIT or another permissive license.

**Why:** MockDeck is a personal tool built for a specific use case. The PolyForm Strict License allows anyone to view and study the source code, and to use it for non-commercial purposes, while reserving commercial use, redistribution, and modification-for-redistribution to the copyright holder. This prevents the tool from being packaged and resold without permission while keeping it accessible to individual developers.

**Consequence:** Do not change the license without explicit instruction from Rusiru Rathmina. Do not add language to any file that implicitly expands or narrows the license terms.

**Reference:** [docs/LICENSING.md](docs/LICENSING.md)

---

## 2026-10 — Two-phase config import (preview → apply)

**Decision:** Every configuration import goes through `ConfigImporter::preview()` then `ConfigImporter::apply()`. Preview validates the payload and caches a SHA-256 digest of it. Apply re-reads the cache and verifies the digest before persisting.

**Why:** A single-phase import that validates and persists in one operation exposes a TOCTOU window: a concurrent request or a stale form resubmission could apply a different payload than the one the user reviewed. The two-phase approach ensures the applied payload is exactly the one that was validated and displayed in the preview step.

**Trade-offs:** Requires the preview session to be intact at apply time. Preview results expire with the session. Agents must call `preview()` and `apply()` as a matched pair — never merge them.

---

## 2026-10 — Cleartext dashboard password in .env

**Decision:** The dashboard password is stored as a cleartext string in `.env` and compared using `hash_equals()`.

**Why:** MockDeck is a single-operator tool. The `.env` file must already be secret — if an attacker has read access to it, they have full access to the application regardless of password hashing. Using bcrypt would add a dependency and complexity without providing a meaningful security gain against the actual threat model (accidental exposure of a running dashboard). `hash_equals()` prevents timing attacks.

**Trade-offs:** A leaked `.env` file immediately yields the dashboard password. This is acceptable because a leaked `.env` already yields full database access. The design decision is documented in [SECURITY.md](SECURITY.md) and is out-of-scope for vulnerability reports.

---

## 2026-10 — Request events never stored in PostgreSQL

**Decision:** `MockRequestLogger` writes to rotating log files and stdout only. It records metadata — masked URL, HTTP method, status code, timing — but never request headers, body, or response body.

**Why:** Storing request events in the database would create an unbounded table with writes on every invocation. File-based logs are rotation-bounded and do not affect database performance. Headers and body are excluded to prevent accidental credential capture in log files.

**Consequence:** The database has no invocation event table. Do not add one. If structured invocation logging is ever added, it must remain bounded and must exclude headers and body.

---

## 2026-10 — Polymorphic revisions table with no cascading FK

**Decision:** The `revisions` table stores immutable JSON snapshots of endpoints and responses. The foreign key to the parent record (endpoint or response) deliberately has no `ON DELETE CASCADE`.

**Why:** Preserving revision history when a parent record is deleted is an intentional audit-trail property. If the FK cascaded, deleting an endpoint would silently erase its entire history. The pruning command (`PruneRevisions`) retains the latest 50 revisions per entity and removes older ones on a schedule — this is the only mechanism for revision table growth control.

**Consequence:** Orphaned revisions (revisions whose parent was deleted) are intentional. Do not add a cascade. Do not change the pruning retention threshold without understanding the storage impact.

---

## 2026-10 — Queue payload encryption

**Decision:** `DeliverCallback` implements `ShouldBeEncrypted`.

**Why:** Callback queue payloads contain the resolved request body, headers, and callback URL — information that may include secrets or credentials from the endpoint's response configuration (e.g. a signing secret). Encrypting the payload with the application key prevents a database read of the `jobs` table from leaking this information.

**Trade-offs:** Encrypted payloads cannot be inspected without the application key. This is an acceptable trade-off for a single-operator tool where key access is equivalent to full application access.

---

## 2026-10 — MCP rate limiters: pre-auth and post-auth quotas

**Decision:** MCP routes use two rate limiters applied in this order: `throttle:mcp-auth` (30 req/min, pre-auth) followed by `throttle:mcp` (60 req/min, post-auth). The unauthenticated quota is narrower.

**Why:** Placing a tighter limiter before authentication ensures that credential brute-force attempts are rate-limited without consuming the quota of legitimate authenticated callers. If the authenticated limiter ran first, an unauthenticated flood could exhaust the per-IP post-auth quota.

**Consequence:** The middleware order on `routes/mock.php` must remain exactly: `McpBoundary → throttle:mcp-auth → AuthenticateMcpCredential → throttle:mcp → AuditRejectedMcpCalls`. Never reorder these.
