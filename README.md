# Credential Health Contract

[![CI](https://github.com/nowo-tech/credential-health-contract/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/credential-health-contract/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/credential-health-contract.svg?style=flat)](https://packagist.org/packages/nowo-tech/credential-health-contract) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/credential-health-contract.svg)](https://packagist.org/packages/nowo-tech/credential-health-contract) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/credential-health-contract.svg?style=social&label=Star)](https://github.com/nowo-tech/credential-health-contract) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** [Install from Packagist](https://packagist.org/packages/nowo-tech/credential-health-contract) · Give it a **star** on [GitHub](https://github.com/nowo-tech/credential-health-contract) so more developers can find it.

A framework-free **credential health contract** shared by nowo-tech kits and their hosts. A kit (SlackKit, AuthKit,
MailKit, ...) tells the host what it knows about the **third-party credentials** it uses (an app's client secret, a
bot token, a signing secret, an API key): where the value comes from, when it expires, when it last worked or failed
and why, and whether the provider revoked it. The host (the host application's *Integration credentials health* page and its
hourly check) collects every kit's reports and decides what to show and whom to alert.

**No dependencies beyond PHP**: no Symfony, no Doctrine, no PSR package (`psr/event-dispatcher` is only suggested).
**No secrets**: a report never carries a secret value, a fragment of one, a provider message, a URL or personal data,
and the value objects refuse the obvious mistakes.

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**.

Its value objects are immutable and the package keeps no static state.

## Installation

```bash
composer require nowo-tech/credential-health-contract:^0.1
```

## What is here

| Type | Role |
|------|------|
| `CredentialHealthReporterInterface` | Kit side: `kit()` + `report(): iterable<CredentialHealthReport>`; container tag `nowo.credential_health_reporter` |
| `CredentialHealthReport` | Final readonly, validated report of one credential; `identity()`, `lastOutcomeFailed()`, `identityOf()` |
| `CredentialStatus` | `ok`, `warning`, `expired`, `failing`, `revoked`, `unknown`; `isBroken()` |
| `CredentialSource` | `db`, `env`, `none` |
| `CredentialKind` | `client_secret`, `oauth_token`, `api_key`, `webhook_secret`, `private_key`, `certificate`, `access_key_pair`, `password`, `other` |
| `ExpirySource` | `typed`, `provider`, `derived` |
| `FailureCategory` | `auth`, `revoked`, `expired`, `quota`, `transport`, `other`; `needsAction()` |
| `CredentialRevokedEvent` | PSR-14 event (plain object) once per revoked/expired transition; `identity()`, `dedupeKey()` |
| `ConnectionHealthReporterInterface` | Optional: per-person / per-organisation connections as counts; `CONNECTION_TAG` = `nowo.connection_health_reporter` (one class may implement both interfaces) |
| `ConnectionHealthCounts` | Final readonly, validated tally per status, in total and per tenant |
| `InvalidCredentialHealthReport` | `InvalidArgumentException` with fixed, value-free messages |

## Kit side in one glance

```php
use Nowo\CredentialHealthContract\{CredentialHealthReport, CredentialHealthReporterInterface, CredentialKind, CredentialSource, CredentialStatus};

final readonly class SlackCredentialHealthReporter implements CredentialHealthReporterInterface
{
    public function kit(): string
    {
        return 'slack-kit';
    }

    public function report(): iterable
    {
        // One grouped query over the kit's own tables; no outbound call, nothing memoised.
        yield new CredentialHealthReport(
            key: 'app.client_secret',
            kit: 'slack-kit',
            provider: 'slack',
            kind: CredentialKind::ClientSecret,
            tenantKey: null,
            source: CredentialSource::Db,
            status: CredentialStatus::Ok,
            label: 'Slack app A0123 · client secret',
            manageRoute: 'nowo_slack_kit_admin_app',
        );
    }
}
```

Register it for autoconfiguration in the kit's extension (`registerForAutoconfiguration(CredentialHealthReporterInterface::class)->addTag(CredentialHealthReporterInterface::TAG)`), and the host collects it with `#[AutowireIterator(CredentialHealthReporterInterface::TAG)]`. The full kit-side example (status, outcome persistence, the event) and the host-side aggregator are in [USAGE](docs/USAGE.md).

## The contract

| Element | Rule |
|---------|------|
| Stateless reporter | Every `report()` call reads the kit's own stores; nothing memoised in properties (worker mode, kernel reset off). |
| No outbound call | The data come from the kit's own last calls and stored state; probing a provider is the host's business. |
| Bounded cost | A small constant number of queries per call (target one), never one per tenant or row; stream with a generator. |
| Complete | Every credential the kit holds, configured or not (`source: none`, `status: unknown` = "not set up"). `(kit, key, tenantKey)` is unique per call. |
| No secrets, no personal data | No secret value, prefix, suffix, hash or length; no provider message (`lastFailureCode` comes from a per-kit allow-list of machine codes); no host, URL, e-mail, person name or workspace/mailbox address. |
| Labels | Words separated by spaces, built from constants and public, non-personal ids, never from keys. The last 4 characters of a client id only for an app registered **by the instance itself**, never a tenant's own app id. `@` (and `＠`, `﹫`) and `//` are refused, as are secret-shaped values (best-effort guard; hosts and domain names are not detected). |
| No filtering | A reporter never filters by the current user or request: the host filters by permission and tenant. |
| Broken is a report | `report()` never throws for a broken credential; it may throw only when the kit's own storage is down. |
| Outcome writes | Kits persisting call outcomes throttle only same-outcome writes (at most once a minute per credential); an outcome change (success → failure, failure → success) is written **immediately**. |
| Last outcome | `lastOutcomeFailed()` is true when there is a failure and no success, or the failure is at least as recent as the success: **at equal timestamps the failure wins**. |
| Revocation event | `CredentialRevokedEvent` once per durable transition into revoked/expired on provider evidence, after commit; hosts claim on `dedupeKey()`. |
| Tenancy | `tenantKey = null` is an instance credential; otherwise the opaque key the host gave the kit (≤ 64 chars, never a name). Per-person credentials appear only as `ConnectionHealthCounts`. |

## Versioning

- **0.x**: a minor may break only with an [UPGRADING](docs/UPGRADING.md) note and a heads-up to hosts. 1.0.0 is
  planned after the second wave of kits (SlackKit, AuthKit, MailKit, TeamsKit) ships against 0.x.
- **From 1.0**: a new `CredentialKind`, `FailureCategory` or `ExpirySource` case, or an optional trailing constructor
  parameter, is a minor: consumers read stored values with `tryFrom()` and fall back (`Other`, or treat an unknown
  expiry source as typed), and never use an exhaustive `match` without `default`. A new `CredentialStatus` or
  `CredentialSource` case is a **major** (hosts branch on every status and source). Removing or renaming a case, a field or an interface method is a major;
  enum **values** never change. Interfaces gain methods only in a major; new capabilities come as new optional
  interfaces.
- Kits and hosts require `^0.1` (then `^1.0`).

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)

### Additional documentation

- [PSR evaluation (REQ-CS-007)](docs/PSR.md)
- [Branching](docs/BRANCHING.md)
- [GitHub Actions CI requirements](docs/GITHUB_CI.md)

## Tests and coverage

- Tests: PHPUnit (`tests/Unit`), CI on PHP 8.2–8.5
- PHP: 100% lines and methods (CI gate; `make test-coverage-100`)
- TS/JS: N/A
- Python: N/A

## License

MIT. See [LICENSE](LICENSE).
