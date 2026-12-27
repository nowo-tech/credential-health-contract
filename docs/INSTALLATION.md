# Installation

```bash
composer require nowo-tech/credential-health-contract:^0.1
```

Requirements: PHP 8.2 – 8.6. No other dependency: no Symfony, no Doctrine, no PSR package. A kit that dispatches
`CredentialRevokedEvent` through PSR-14 already requires `psr/event-dispatcher` (suggested here, not required).

The package ships only interfaces, value objects, enums and one exception. There is no bundle and no DI code:

- a **kit** implements `CredentialHealthReporterInterface` and registers it for autoconfiguration with
  `CredentialHealthReporterInterface::TAG` in its own extension;
- a **host** collects the tagged services (`#[AutowireIterator(CredentialHealthReporterInterface::TAG)]`).

See [USAGE.md](USAGE.md).
