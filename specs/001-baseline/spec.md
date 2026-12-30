# Feature Specification: CredentialHealthContract baseline (100% code coverage)

**Feature Branch**: `001-baseline`
**Created**: 2026-12-27
**Status**: Implemented (0.1.0)
**Code inventory**: [`code-inventory.md`](code-inventory.md)  
**Integrator specification**: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md) (integrator docs: [installation](../../docs/INSTALLATION.md), [configuration](../../docs/CONFIGURATION.md), [usage](../../docs/USAGE.md))  
**Input**: host application spec 331 *Integration credentials health*, block D (FR-025 – FR-027, T018 – T027); design
`contract-credential-health-0.1` approved 2026-12-27 (Q-CH-1..12 as recommended + Revision 1).

## Summary

`nowo-tech/credential-health-contract` lets kits tell their host what they know about the third-party credentials they
use, and lets hosts aggregate it, without a shared store, without secrets and without depending on each other. It
depends on nothing but PHP.

## User Scenarios & Testing

### User Story 1 — A kit reports its credentials (Priority: P1)

**Acceptance**: **Given** a kit reporter, **When** the host calls `report()`, **Then** it gets one
`CredentialHealthReport` per credential (configured or not), each unique by `identity()`, with no secret, URL or
personal data; **Given** a label containing `@`, `//` or a secret-shaped value, **Then** the constructor throws
`InvalidCredentialHealthReport` with a fixed message.

### User Story 2 — The host aggregates safely (Priority: P1)

**Acceptance**: **Given** one reporter that throws, **When** the host aggregates, **Then** the others' reports are kept
and the broken kit is listed as unavailable; **Given** two reports with the same identity, **Then** the first wins.

### User Story 3 — Revocation alerts once (Priority: P1)

**Acceptance**: **Given** a `CredentialRevokedEvent` delivered twice (any time zone, any microseconds), **Then**
`dedupeKey()` is equal; **Given** a category other than revoked/expired, **Then** the constructor refuses it.

### User Story 4 — Per-person connections as counts (Priority: P2)

**Acceptance**: **Given** a kit with delegated mailboxes, **When** it reports, **Then** it yields
`ConnectionHealthCounts` with one int ≥ 0 per status, in total and per tenant, and no row per person.

## Requirements

### Kit reporting

- **FR-001**: `CredentialHealthReporterInterface::report()` is stateless, makes no outbound call, has bounded cost,
  never filters by the current user and never throws for a broken credential.
- **FR-007**: Kits throttle same-outcome writes to one a minute per credential and write outcome changes immediately
  (documented kit obligation).

### Report value object and labels

- **FR-002**: `CredentialHealthReport` validates every field (README / USAGE "Validation rules"), normalises dates to
  UTC seconds, and refuses labels with `@`, `//`, control characters or secret-shaped values.
- **FR-003**: `lastOutcomeFailed()` is true when the failure is at least as recent as the last success (failure wins a
  tie) or there is no success.
- **FR-008**: The label may contain the last 4 characters of a client id only for an instance-registered app
  (documented kit obligation; full GUIDs refused by the constructor).

### Statuses and enums

- **FR-004**: `CredentialStatus` has six cases including `expired`; enum values are stable.

### Revocation event

- **FR-005**: `CredentialRevokedEvent` accepts only categories revoked/expired; `dedupeKey()` =
  `sha256(identity|revokedAt Y-m-d\TH:i:s\Z)`.

### Connection counts

- **FR-006**: `ConnectionHealthCounts` tallies have exactly one int ≥ 0 per `CredentialStatus` value.

The package has no bundle or dependency injection code, controllers, forms, Twig templates, commands, assets or
translations, so there are no requirements for those domains.

## Key entities

- **`CredentialHealthReport`**: what a kit knows about one credential, without the secret.
- **`ConnectionHealthCounts`**: per-person connections as counts by status.
- **`CredentialRevokedEvent`**: the revocation or expiry of a credential, with a de-duplication key.
- **Reporters**: `CredentialHealthReporterInterface` and `ConnectionHealthReporterInterface`, implemented by the kits.

## Assumptions

- The host application collects the reporters, aggregates their reports and decides what to alert.
- Kits keep their own record of the last success and failure; the contract stores nothing.

## Success Criteria

- **SC-001**: 100% line and method coverage of `src/` (CI gate).
- **SC-002**: PHPStan level max, PHP-CS-Fixer, Rector and Igor clean.
- **SC-003**: `require` contains `php` only.
- **SC-004**: The [code inventory](code-inventory.md) maps all 12 files of `git ls-files src` to a requirement.

## Non-goals

- Implementations of the reporters: they live in the kits.
- Aggregation, evaluation and alerting: they live in the host application.
- Dependency injection code and persistence.
- Calls to credential providers.
- Secret scanning: the label and value guards are best effort and do not detect hosts or domain names.

## Validation commands

```bash
composer validate --strict
composer qa
composer test-coverage-100
composer rector-dry
composer igor
git ls-files src | wc -l   # must equal the inventory total (12)
```
