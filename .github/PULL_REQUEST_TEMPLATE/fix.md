## Root cause

<!-- What was wrong and why did it happen? One or two sentences. -->

## Fix

<!-- How does this change address it? -->

## Test plan

- [ ] Regression test included that would have caught this bug
- [ ] `make test` passes locally
- [ ] CI `test` job green
- [ ] CI `containers` job green
- [ ] <!-- manual verification step, or delete -->

## Checklist

- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No new outbound HTTP call bypasses `CallbackDelivery::validateUrl()`
- [ ] No request headers or body written to any log destination
