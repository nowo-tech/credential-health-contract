# Code inventory: 001-baseline (100%)

Last audited: 2026-12-30

Requirement ids are defined in [spec.md](spec.md#requirements).

## Kit-side ports

| File | Covered by |
|---|---|
| `src/CredentialHealthReporterInterface.php` | FR-001; `tests/Unit/ContractTest.php` |
| `src/ConnectionHealthReporterInterface.php` | FR-006; `tests/Unit/ContractTest.php` |

## Value objects

| File | Covered by |
|---|---|
| `src/CredentialHealthReport.php` | FR-002, FR-003, FR-008; `tests/Unit/CredentialHealthReportTest.php` |
| `src/ConnectionHealthCounts.php` | FR-006; `tests/Unit/ConnectionHealthCountsTest.php` |

## Enums

| File | Covered by |
|---|---|
| `src/CredentialStatus.php` | FR-004; `tests/Unit/EnumsTest.php` |
| `src/CredentialSource.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/CredentialKind.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/ExpirySource.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/FailureCategory.php` | FR-002; `tests/Unit/EnumsTest.php` |

## Events

| File | Covered by |
|---|---|
| `src/CredentialRevokedEvent.php` | FR-005; `tests/Unit/CredentialRevokedEventTest.php` |

## Errors and internal checks

| File | Covered by |
|---|---|
| `src/InvalidCredentialHealthReport.php` | FR-002; every refusal test |
| `src/Internal/Guard.php` | FR-002, FR-005, FR-006 (internal) |

## Coverage summary

| Category | Files |
|---|---|
| Kit-side ports | 2 |
| Value objects | 2 |
| Enums | 5 |
| Events | 1 |
| Errors and internal checks | 2 |
| Total production sources | 12 |

Audit command: `git ls-files src | wc -l`.
