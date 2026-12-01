# Contributing to MockDeck

MockDeck is a personal tool released under the **PolyForm Strict License 1.0.0**. It is source-available, not open-source: commercial use, redistribution, and modification-for-redistribution require separate written permission from the copyright holder (Rusiru Rathmina). See [LICENSE](LICENSE) and [docs/LICENSING.md](docs/LICENSING.md).

Contributions — bug reports, feature suggestions, and pull requests — are welcome from people who have accepted those terms.

---

## Before you start

- Read [AGENTS.md](AGENTS.md) for the architecture invariants and things that must never change without a migration or coordinated update.
- Read [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the full design.
- Check existing issues and open PRs to avoid duplicating work.

---

## Reporting bugs

Open a GitHub issue with:

1. **MockDeck version / commit SHA** — `git rev-parse HEAD`
2. **Stack and deploy mode** — OS, Docker version, HTTP vs HTTPS, any `.env` overrides relevant to the bug
3. **Reproduction steps** — a minimal curl, endpoint config, or sequence of UI actions
4. **Expected vs actual behaviour**
5. **Logs** — `make logs` output, or the structured JSON events from `storage/logs/`

For security issues, do **not** open a public issue. See [SECURITY.md](SECURITY.md).

---

## Development setup

```bash
# Prerequisites: Docker Compose v2, Python 3, curl, GNU Make
make setup     # creates .env, generates placeholder secrets
make up        # builds image and starts all services
make health    # confirms the app is reachable
```

Full prerequisites and troubleshooting are in [docs/SETUP.md](docs/SETUP.md).

---

## Workflow

### 1. Branch

```bash
git checkout main && git pull
git checkout -b <type>/<short-description>
```

Branch type prefix — choose one:

| Prefix | When to use |
|--------|-------------|
| `feat/` | New behaviour or feature |
| `fix/` | Bug fix |
| `docs/` | Documentation only |
| `refactor/` | Internal restructure with no behaviour change |
| `test/` | Tests only |

### 2. Make changes

- Stage only the files you changed: `git add <specific files>`. Never `git add -A` or `git add .`.
- Run `make format` after editing PHP to apply Pint style fixes.
- Run `make test` and confirm all tests pass before committing.

### 3. Commit

Keep commits focused — one logical change per commit. The commit body should explain **why**, not just **what**.

Commit message format:
```
<type>(<scope>): <short imperative summary>

<optional body — what problem this solves and why this approach>

[Co-Authored-By: <name> <email>  ← optional, for pair-programmed or AI-assisted commits]
```

Add `Co-Authored-By` trailers when credit is shared (e.g. pair programming or AI assistance). Omit them for commits that are entirely your own work.

Type tokens: `feat`, `fix`, `docs`, `refactor`, `test`, `chore`.

Scope examples: `callbacks`, `mcp`, `nginx`, `config`, `pruning`, `auth`.

### 4. Open a PR

Five PR templates live in `.github/PULL_REQUEST_TEMPLATE/`, one per branch type. GitHub does not auto-select a template from the branch name — pick one via the `template` query parameter or the GitHub web UI chooser:

| Branch prefix | Template |
|---------------|----------|
| `feat/` | [`feature.md`](.github/PULL_REQUEST_TEMPLATE/feature.md) |
| `fix/` | [`fix.md`](.github/PULL_REQUEST_TEMPLATE/fix.md) |
| `docs/` | [`docs.md`](.github/PULL_REQUEST_TEMPLATE/docs.md) |
| `refactor/` | [`refactor.md`](.github/PULL_REQUEST_TEMPLATE/refactor.md) |
| `test/` | [`test.md`](.github/PULL_REQUEST_TEMPLATE/test.md) |

**Web UI:** when opening a PR on GitHub, click the template chooser dropdown next to the description field.

**CLI:** pass `--body-file` with a local copy, or open the URL with `?template=<filename>`:

```bash
# open the browser to pre-fill the right template
gh pr create --base master --title "<title>" --web
# GitHub will show the chooser; select the matching template
```

If you are writing the body inline:

```bash
gh pr create --base master \
  --title "<short title matching the commit>" \
  --body "$(cat .github/PULL_REQUEST_TEMPLATE/fix.md)"
```

### 5. Review and merge

- Both CI jobs (`test` and `containers`) must be green.
- At least one approval is required before merge.
- Squash-merge into `main`. Delete the branch after merge.
- Do not force-push to `main`.

---

## Testing

| Command | What it covers |
|---------|----------------|
| `make test` | Full PHPUnit suite (SQLite in-memory) |
| `make test-unit` | Unit suite only |
| `make test-feature` | Feature suite only |
| `make mcp-test` | MCP-scoped tests |
| `make frontend-test` | Frontend JS unit tests (Node `--test`) |
| `make browser-test` | Playwright read-only smoke (needs running instance) |
| `make lint` | Pint style check |
| `make validate` | Full CI gate — run before opening a PR |

New behaviour must come with new tests. Bug fixes must include a regression test that would have caught the bug.

---

## Code style

- **PHP 8.3** — `readonly`, `enum`, named arguments, intersection types.
- Concrete service classes, controllers, jobs, and commands are `final`. Abstract classes and interfaces are not.
- Constructor injection throughout. Never `new` a service class directly in tests — use `app(ClassName::class)` from the Laravel container (many classes are `final readonly`).
- All `DB::raw()` and `whereRaw()` calls must use `?` bound parameters.
- Never use `eval()`, `exec()`, `shell_exec()`, `passthru()`, or `unserialize()`.
- Laravel Pint enforces formatting. Run `make format` before committing.

---

## Canonicalization rule — read before touching signatures

Any change to `CurlNormalizer` output changes stored digests for every existing endpoint. If you change a canonicalization rule you **must** also write a Laravel migration that reparses every stored `raw_curl` and rebuilds the canonical string and hash. See [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — *Canonicalization contract* and *Origin-independent matching*.

---

## Licence reminder

By submitting a contribution you confirm that you have the right to contribute it under the terms of the PolyForm Strict License 1.0.0, and that you agree your contribution may be distributed under those same terms. See [docs/LICENSING.md](docs/LICENSING.md) for the full licensing history.
