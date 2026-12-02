# Learnings

Non-obvious constraints, gotchas, and pitfalls discovered during development. Future agent sessions should read this file to avoid repeating past mistakes.

This file is **append-only** (newest entries at the top). Do not edit existing entries; add new ones when you discover a non-obvious constraint.

Agent note: read this file at the start of any session involving PHP, Playwright, Docker, or CI changes.

---

## 2026-11 — `gh pr create` uses GraphQL, which is blocked in Claude Code sessions

`gh pr create` relies on GitHub's GraphQL API. Claude Code sessions run through a network proxy that blocks GraphQL. Creating a PR from a Claude Code session requires the REST API instead:

```bash
gh api repos/{owner}/{repo}/pulls \
  -f title="<title>" \
  -f head="<branch>" \
  -f base="<base>" \
  -f body="<body>"
```

This returns JSON; the PR URL is at `.html_url`.

---

## 2026-11 — Playwright `check({ force: true })` does not bypass viewport reachability

Playwright's `{ force: true }` option on `check()` bypasses actionability checks (enabled, visible, stable) but does **not** bypass the requirement that the element be within the physical viewport bounds. An element that is scrolled below the bottom of the viewport will still throw `Element is outside of the viewport`.

**Pattern that fails:**
```js
await container.scrollIntoViewIfNeeded(); // scrolls the container
await container.locator('summary').click(); // opens dropdown — may push content below viewport
await container.getByLabel('some checkbox').check({ force: true }); // throws if checkbox is now below fold
```

**Correct pattern:**
```js
await container.scrollIntoViewIfNeeded();
await container.locator('summary').click();
const checkbox = container.getByLabel('some checkbox');
await checkbox.scrollIntoViewIfNeeded(); // scroll the target after the dropdown opens
await checkbox.check({ force: true });
```

Relevant test: `tests/Browser/registry-workspace-smoke.mjs`, tag filter section.

---

## 2026-11 — PHP's `parse_url` preserves IPv6 brackets; `filter_var(FILTER_VALIDATE_IP)` rejects them

```php
parse_url('http://[::1]/hook')['host'] // returns '[::1]', not '::1'
filter_var('[::1]', FILTER_VALIDATE_IP) // returns false — brackets are not part of the IP address
```

Any code path that validates an IP address extracted from a URL must strip the brackets first:

```php
$rawIp = ($host[0] === '[' && substr($host, -1) === ']')
    ? substr($host, 1, -1)
    : $host;
filter_var($rawIp, FILTER_VALIDATE_IP); // correctly validates
```

This was the root cause of SSRF bypass R2-07 (November 2026).

---

## 2026-11 — `scrollIntoViewIfNeeded()` on a `<details>` container does not guarantee children are in viewport after expansion

Scrolling a `<details>` element into view positions it at the top/center of the viewport. After clicking `<summary>` to open the dropdown, the expanded content (checkboxes, list items) may extend below the bottom of the viewport. Each interactive element inside the expanded content must be individually scrolled into view before interacting with it.

See also: Playwright `check({ force: true })` entry above.

---

## 2026-10 — `final readonly` service classes cannot be instantiated with `new` in tests

Many service classes in MockDeck are declared `final readonly`. PHP does not allow calling `new` on a `final readonly` class with constructor dependencies that themselves require the container. Always resolve services via the Laravel container:

```php
// Wrong — throws for classes with injected dependencies
$service = new CallbackDelivery(...);

// Correct
$service = app(CallbackDelivery::class);
```

This applies to test classes in `tests/Feature/`. Use `app(ClassName::class)` for any service resolution in tests.

---

## 2026-10 — Canonicalization changes break every stored endpoint digest

`CurlNormalizer` output is stored as `canonical_text` and `hash` on every `mock_endpoints` row. Any change to normalization logic — reordering headers, changing URL encoding, altering whitespace — produces a different hash for the same curl command. Existing endpoints will silently fail to match until their digests are recomputed.

**Required steps for any canonicalization change:**
1. Write the normalization change in `CurlNormalizer`.
2. Write a Laravel migration that iterates `mock_endpoints`, reparses `raw_curl`, and rebuilds `canonical_text` and `hash` for every row.
3. Advance the `signature_version` column.
4. Update tests in `tests/Unit/` and `tests/Feature/` to cover both the old and new digest values during the migration window.

Do not make canonicalization changes without all four steps.

---

## 2026-10 — CI `test` job uses SQLite; PostgreSQL-specific behaviour only surfaces in `containers`

The `test` CI job runs PHPUnit against an in-memory SQLite database. Many PostgreSQL-specific constructs (certain `whereRaw` syntax, `ILIKE`, `::cast` expressions, `ON CONFLICT` clauses) silently succeed on SQLite or are skipped by the query builder. A test that passes in `test` may fail in `containers`.

**Implication:** Any query that relies on PostgreSQL-specific behaviour must be tested in the `containers` job. Do not mark a fix complete until both jobs are green.

---

## 2026-10 — `USER www-data` in Dockerfile without full chown breaks entrypoint `.env` creation

`docker/entrypoint.sh` creates `.env` from `.env.example` on first start. If the image sets `USER www-data` without also running `chown -R www-data:www-data /var/www/html` before that directive, the entrypoint cannot create or write `.env`. The container starts silently with no `.env`, and all `env()` calls return `null`.

**Symptom:** Dashboard returns HTTP 500 on first boot with a fresh volume; `make logs` shows `APP_KEY` not set.

**Fix:** Ensure the `chown` runs in the Dockerfile before the `USER` directive.

---

## 2026-10 — Config import `format_version` is strict; older versions are rejected

`ConfigImporter` validates `format_version` against an allow-list. The current version is `'1.5'`. Payloads with `format_version: '1.4'` or earlier are rejected with a validation error unless the importer has an explicit upgrade path for that version.

When writing export tests, assert `format_version === '1.5'` exactly. Do not hardcode older versions in fixtures without also testing the upgrade path.

---

## 2026-10 — Non-fast-forward push after a branch is shared with remote

If a branch was pushed to `origin` during a previous session and then commits were added to `master` and merged, the remote branch may have diverged. A second push attempt for the same branch will be rejected as non-fast-forward. Use `git push --force origin <branch>` only for fix/feature branches, never for `main`.

---

## 2026-10 — `ShouldBeEncrypted` on jobs requires `APP_KEY` to be set before dispatching

Jobs that implement `ShouldBeEncrypted` are encrypted with the application key at dispatch time. If `APP_KEY` is empty or not set (as during a first-boot before `.env` is populated), dispatching such a job throws a `RuntimeException`. Ensure `APP_KEY` is set before any queue-related test or operation.
