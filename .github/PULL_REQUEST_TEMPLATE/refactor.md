## Why

<!-- What structural problem does this address? Name the specific smell, constraint, or friction.
     e.g. "EndpointRequestService had grown to 340 lines with three unrelated responsibilities:
     request normalisation, variant selection, and response rendering. Extracting rendering
     into ResponseSelector makes each class independently testable and easier to reason about." -->

## Approach

<!-- How did you restructure the code? What did you move, extract, rename, or simplify?
     e.g. "Extracted ResponseSelector from EndpointRequestService. Moved the five variant
     methods into CurlHasher where they belong. No interface changes — callers are unaffected." -->

## Behaviour change

<!-- Confirm there is none. If behaviour did change, this is the wrong template — open a `fix`
     or `feat` PR instead.

     e.g. "None. All existing tests pass without modification. The public API surface of
     EndpointRequestService is identical." -->

**None** — this is a pure internal restructure.

## Test plan

- [ ] Existing tests pass without modification (`make test`)
- [ ] CI `test` job green
- [ ] CI `containers` job green

## Checklist

- [ ] `CurlNormalizer` output is unchanged — or a digest-rebuild migration is included
- [ ] No behaviour change introduced (no new branches, no changed return values, no altered side effects)
- [ ] No public API surface changed without a corresponding update to callers
