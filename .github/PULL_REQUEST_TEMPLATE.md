## Why

<!-- What problem does this solve or what behaviour does it add? One or two sentences. -->

## Type

- [ ] `feat` — new behaviour
- [ ] `fix` — bug fix
- [ ] `docs` — documentation only
- [ ] `refactor` — no behaviour change
- [ ] `test` — tests only

## Test plan

- [ ] `make test` passes locally
- [ ] CI `test` job green
- [ ] CI `containers` job green
- [ ] <!-- any manual step, or delete this line -->

## Checklist

- [ ] Commits are focused and follow the conventional format
- [ ] New behaviour has tests; bug fixes include a regression test
- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No new outbound HTTP call bypasses `CallbackDelivery::validateUrl()`
- [ ] No request headers or body written to any log destination
