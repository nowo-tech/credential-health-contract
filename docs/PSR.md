# PSR evaluation (REQ-CS-007)

| PSR | Status | Notes |
| --- | --- | --- |
| PSR-1 / PSR-12 (coding style) | Adopted | PHP-CS-Fixer `@PER-CS` + `@Symfony` (`.php-cs-fixer.dist.php`), CI gate. |
| PSR-4 (autoloading) | Adopted | `Nowo\CredentialHealthContract\` → `src/`. |
| PSR-14 (events) | Compatible, not required | `CredentialRevokedEvent` is a plain object any PSR-14 dispatcher accepts; `psr/event-dispatcher` is only suggested. |
| PSR-3 (logger) | N/A | The contract logs nothing; reports and events are safe to log by hosts. |
| PSR-11 (container) | N/A | No services; kits tag their reporters, hosts collect them. |
| PSR-20 (clock) | N/A | No time-dependent code; kits and hosts use their own clock to compute statuses. |
| PSR-7/15/17/18 (HTTP) | N/A | No HTTP; reporters make no outbound call. |

Adding a PSR dependency to `require` would break the "nothing but PHP" promise of this package and needs a major
release.
