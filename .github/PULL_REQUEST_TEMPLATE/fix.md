## Root cause

<!-- What was wrong and why did it happen? Be specific — name the class, method, or config key involved.
     e.g. "CallbackDelivery::validateUrl() passed the raw URL string to filter_var(FILTER_VALIDATE_IP)
     without first stripping IPv6 brackets, so http://[::1]/hook was treated as a hostname string
     rather than an IP address and slipped past the private-range check." -->

## Steps to reproduce

<!-- A minimal sequence that demonstrates the bug before this fix.
     A curl, a UI sequence, a failing test invocation, or a short code snippet is ideal.
     e.g.:
       curl -s -X POST http://localhost:18473/mock \
         -H 'Content-Type: application/json' \
         -d '{"url":"http://[fc00::1]/hook"}'
       # Expected: 422 Unprocessable Entity
       # Actual:   202 Accepted (request dispatched to private address)
     Delete this section if the regression test below makes the reproduction self-evident. -->

## Fix

<!-- How does this change address the root cause?
     e.g. "Strip brackets from the URL host before the IP validation call:
     preg_replace('/^\[|\]$/', '', $host). Added a test for the IPv6 bracket
     case to CallbackUrlValidationTest." -->

## Test plan

- [ ] Regression test included that would have caught this bug before this fix
- [ ] `make test` passes locally
- [ ] CI `test` job green
- [ ] CI `containers` job green
- [ ] <!-- manual verification step, e.g. "ran the reproduction curl above and got 422" — or delete -->

## Checklist

- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No new outbound HTTP call bypasses `CallbackDelivery::validateUrl()`
- [ ] No request headers or body written to any log destination
