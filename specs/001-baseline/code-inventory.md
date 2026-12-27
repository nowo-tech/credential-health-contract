# Code inventory — 001-baseline (100%)

| File | Covered by |
|---|---|
| `src/CredentialHealthReporterInterface.php` | FR-001; `tests/Unit/ContractTest.php` |
| `src/CredentialHealthReport.php` | FR-002, FR-003, FR-008; `tests/Unit/CredentialHealthReportTest.php` |
| `src/CredentialStatus.php` | FR-004; `tests/Unit/EnumsTest.php` |
| `src/CredentialSource.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/CredentialKind.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/ExpirySource.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/FailureCategory.php` | FR-002; `tests/Unit/EnumsTest.php` |
| `src/CredentialRevokedEvent.php` | FR-005; `tests/Unit/CredentialRevokedEventTest.php` |
| `src/ConnectionHealthReporterInterface.php` | FR-006; `tests/Unit/ContractTest.php` |
| `src/ConnectionHealthCounts.php` | FR-006; `tests/Unit/ConnectionHealthCountsTest.php` |
| `src/InvalidCredentialHealthReport.php` | FR-002; every refusal test |
| `src/Internal/Guard.php` | FR-002, FR-005, FR-006 (internal) |

Total: 12 files (`git ls-files src | wc -l`).
