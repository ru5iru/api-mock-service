# Security policy

## Scope

MockDeck is a **self-hosted, single-operator development tool**. It is not designed for public internet exposure or multi-tenant use. The threat model assumes the service runs on a trusted development machine or a private LAN/VPN.

In-scope for vulnerability reports:

- Authentication bypass on the dashboard or verification API
- SSRF via the callback URL (`CallbackDelivery::validateUrl()`)
- MCP authentication bypass or permission escalation
- Injection (SQL, command, template) in any request path
- Credential or secret leakage in API responses, logs, or exports
- Session fixation or hijacking
- Insecure defaults in the distributed Docker and nginx configuration

Out of scope:

- Attacks that require read access to `.env` or the host filesystem (the attacker already has access)
- nginx/PostgreSQL/PHP CVEs not specific to MockDeck's configuration
- Callback hostname-based SSRF — DNS resolution of callback targets is intentionally deferred to network-layer egress controls (see *Design decisions* below)
- Dashboard credentials stored as a cleartext env string — this is a documented single-operator design decision (see below)
- Self-XSS — the dashboard is a single-operator tool; injecting content that only affects the authenticated operator is not a security boundary

## Supported versions

Only the latest commit on `main` is supported. There are no stable release branches or backport commitments.

## Reporting a vulnerability

**Do not open a public GitHub issue for security vulnerabilities.**

Report privately via [GitHub Security Advisories](https://github.com/ru5iru/api-mock-service/security/advisories/new). Include:

1. A clear description of the vulnerability and its impact
2. The affected file(s) and line numbers
3. A reproduction case — a curl command, test script, or step-by-step sequence
4. If you have a fix or suggested approach, include it

You will receive an acknowledgement within 7 days. The expected timeline from report to fix is 14–30 days depending on severity. Critical SSRF or authentication bypasses will be treated as the highest priority.

Please do not disclose the issue publicly until a fix has been merged or 90 days have elapsed, whichever comes first.

## Design decisions that are not vulnerabilities

The following behaviours are intentional. Do not report them as security issues:

| Behaviour | Rationale |
|-----------|-----------|
| Callback URL hostname targets are not DNS-resolved before validation | Blocking by resolved IP requires a synchronous DNS lookup on every delivery attempt, adds latency, and is bypassed by DNS rebinding anyway. Egress firewall rules are the stated control for hostname-based SSRF in a trusted deployment. |
| Dashboard password stored as a cleartext env string | The dashboard is a single-operator tool. The `.env` file must already be secret. Using bcrypt would add dependency complexity without a meaningful security gain. Credential comparison is constant-time (`hash_equals`). |
| `unsafe-inline` in Content-Security-Policy | Required by Livewire v4 (Alpine.js and morphdom inject inline scripts at runtime). Tracked upstream: https://github.com/livewire/livewire/discussions/5083 |
| HSTS not set in nginx config | The distributed config supports HTTP-only deployments. Operators running HTTPS should add HSTS at their reverse proxy or load balancer. |
| Request logs never stored in PostgreSQL | Log files are rotation-bounded and never contain request headers or body — by design. |

## Security controls summary

| Control | Implementation |
|---------|---------------|
| Dashboard authentication | Rate-limited login; constant-time credential comparison; session regeneration on login; `SameSite=Lax` + `HttpOnly` cookies |
| MCP authentication | HMAC-verified token; revocation re-checked on every request; per-tier permission enforcement |
| Verification API | Static bearer token (`VERIFICATION_API_TOKEN`); rate-limited |
| SSRF (callbacks) | Private/reserved IPv4 ranges blocked; IPv6 loopback and unique-local blocked; scheme restricted to HTTP/HTTPS; brackets stripped before IP validation |
| Secret redaction | `McpAuditRedactor` applied on every `McpInvocation.target` write; sensitive query params masked in logged URLs |
| Queue payload | `DeliverCallback` implements `ShouldBeEncrypted` |
| Outbound callbacks | `allow_redirects: false`; bounded timeout/retry; optional HMAC-signed delivery |
| Data retention | Automated pruning commands for callback attempts (90 d), MCP invocations (90 d), and revision rows (latest 50 per entity) |

## Audit history

| Round | Date | Findings | Report |
|-------|------|----------|--------|
| Round 1 | 2026-10 | 21 findings (security, reliability, infrastructure) | Internal |
| Round 2 | 2026-11-28 | 7 findings; R2-07 (HIGH) IPv6 SSRF bypass fixed | Internal — HEAD `8a52d07` |
