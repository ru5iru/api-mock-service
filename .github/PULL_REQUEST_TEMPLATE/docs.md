## What changed and why

<!-- Which files were updated and what was inaccurate, missing, or out of date?
     e.g. "README.md stated the native config format was 1.4; it has been 1.5 since the
     two-phase import was introduced. ARCHITECTURE.md's sequence diagram still showed
     the old single-phase flow. Updated both to match the current implementation." -->

## Verification

<!-- How did you confirm the documentation is now correct?
     e.g. "Cross-checked the version number against ConfigImporter::FORMAT_VERSION.
     Followed the SETUP.md steps in a fresh checkout — all commands ran without error."
     Delete if covered by the checklist items below. -->

## Checklist

- [ ] All internal links resolve (`grep -rn '\[.*\](.*\.md' docs/ README.md` returns no 404s)
- [ ] Code examples compile / run as written
- [ ] Version numbers and command output match the current codebase
- [ ] CI `test` job green (frontend tests assert against markdown content)
