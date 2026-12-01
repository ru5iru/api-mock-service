## What is being tested

<!-- Describe the behaviour, invariant, or scenario this covers.
     e.g. "CurlHasher::variants() must always return exactly five candidates — one per
     header-normalisation policy (V1–V5). Previously there was no test asserting the fixed
     count, only tests for specific hash values." -->

## Why it wasn't covered before

<!-- New behaviour just added, a gap spotted during review, a production incident that
     exposed missing coverage, or a regression guard for a bug that was fixed?
     e.g. "The five-variant contract existed implicitly in EndpointMatcher's IN(...) query
     but was never asserted directly. A V6 policy could be added without any test failing." -->

## Test layer

<!-- Which suite does this live in, and why that layer?
     e.g. "Unit — CurlHasher has no DB or HTTP dependencies; a unit test runs in <1 ms
     and can exhaustively cover the combinatorial input space."
     Layers: Unit · Feature (SQLite) · Browser (Playwright) · Frontend (Node --test) · Setup (Python) -->

## Test plan

- [ ] New test(s) pass in isolation (`php artisan test --filter <TestClassName>`)
- [ ] `make test` passes locally (no regressions)
- [ ] CI `test` job green
- [ ] CI `containers` job green
