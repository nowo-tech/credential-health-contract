# Spec-driven development

## Table of contents

- [Layers](#layers)
- [User stories](#user-stories)
- [Validation](#validation)

## Layers

1. **Product behaviour** — what `nowo-tech/credential-health-contract` guarantees: the README contract table and
   [USAGE.md](USAGE.md). PHPUnit and PHPStan enforce it in CI.
2. **Spec Kit baseline** — [`specs/001-baseline/spec.md`](../specs/001-baseline/spec.md) and the 100% code inventory
   [`specs/001-baseline/code-inventory.md`](../specs/001-baseline/code-inventory.md); the operator manual is
   [SPEC-KIT.md](SPEC-KIT.md).
3. **Repository REQs** — the nowo-tech bundle standards (`BUNDLES_FULL_SPECS_DETAILS.md`: Makefile, CI, docs,
   security) mapped to Makefile targets: `release-check` (REQ-MAKE-002), `check-no-cursor-coauthor` (REQ-GIT-001),
   `igor` (REQ-CS-008), `test-coverage` / `test-coverage-100` (REQ-TEST-003/006/008).

## User stories

- **US-01** — A kit implements `CredentialHealthReporterInterface` and reports every credential it holds, without a
  secret, a URL or personal data, and without depending on the host.
- **US-02** — A host aggregates every tagged reporter per call; one broken reporter never blanks the page.
- **US-03** — A kit dispatches `CredentialRevokedEvent` once per revoked/expired transition; the host claims on
  `dedupeKey()` and alerts once.
- **US-04** — A kit with per-person connections reports them as `ConnectionHealthCounts` only.

## Validation

```bash
make release-check
git ls-files src | wc -l   # must equal the inventory count
```
