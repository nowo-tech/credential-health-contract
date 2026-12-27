# Usage

## Table of contents

- [Roles](#roles)
- [Kit side: implement the reporter](#kit-side-implement-the-reporter)
  - [Register the reporter](#register-the-reporter)
  - [Status semantics](#status-semantics)
  - [Persisting call outcomes](#persisting-call-outcomes)
  - [Dispatching the revocation event](#dispatching-the-revocation-event)
  - [Connection counts (optional)](#connection-counts-optional)
- [Host side: aggregate the reports](#host-side-aggregate-the-reports)
  - [The aggregator](#the-aggregator)
  - [Handling the revocation event](#handling-the-revocation-event)
- [Validation rules](#validation-rules)
- [Privacy and security rules](#privacy-and-security-rules)
- [Worker mode](#worker-mode)

## Roles

- A **kit** (SlackKit, AuthKit, MailKit, TeamsKit, ...) implements `CredentialHealthReporterInterface`, and optionally
  `ConnectionHealthReporterInterface`, and dispatches `CredentialRevokedEvent`.
- A **host** (Symfony Beacon) collects every tagged reporter, maps each report to its own rows, evaluates, shows and
  alerts. Call figures (24 h / 7 d / error %) are **not** part of this contract: they come from HttpLog's read port,
  linked by the host's own provider map.

## Kit side: implement the reporter

A reporter reads the kit's own tables (one grouped query), builds one `CredentialHealthReport` per credential and
streams them. It makes no outbound call, memoises nothing, filters by no user or tenant, and never throws for a
broken credential.

```php
<?php

declare(strict_types=1);

namespace Acme\SlackKit\Health;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\FailureCategory;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use Psr\Log\LoggerInterface;

final readonly class SlackCredentialHealthReporter implements CredentialHealthReporterInterface
{
    /** Machine codes the kit may report; anything else becomes null with category Other. */
    private const CODES = ['invalid_auth', 'token_revoked', 'account_inactive', 'app_uninstalled', 'invalid_client', 'ratelimited'];

    public function __construct(
        private SlackAppConfigProvider $appConfig,         // the kit's own services
        private InstallationHealthReader $installations,   // one grouped SELECT, yields rows
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function kit(): string
    {
        return 'slack-kit';
    }

    public function report(): iterable
    {
        $config = $this->appConfig->current(); // db / env / none, no secret leaves the kit

        $app = fn (string $label): CredentialHealthReport => new CredentialHealthReport(
            key: 'app.client_secret',
            kit: $this->kit(),
            provider: 'slack',
            kind: CredentialKind::ClientSecret,
            tenantKey: null,
            source: CredentialSource::from($config->source),
            status: match ($config->source) {
                'none' => CredentialStatus::Unknown,
                'env' => CredentialStatus::Warning,
                default => CredentialStatus::Ok,
            },
            label: $label,
            manageRoute: 'nowo_slack_kit_admin_app',
        );
        try {
            // The instance's own app id is public: it may appear. A tenant's own app id may not.
            yield $app('Slack app ' . $config->appId . ' · client secret');
        } catch (InvalidCredentialHealthReport) {
            yield $app('Slack app · client secret'); // stored id refused: fall back to a constant label
        }

        foreach ($this->installations->rows() as $row) { // generator: thousands of workspaces stay cheap
            try {
                yield $this->installationReport($row);
            } catch (InvalidCredentialHealthReport) {
                // One bad row (say, an invalid stored owner scope) must not cost the whole report. Log a fixed
                // message with the row id only, never the refused value.
                $this->logger->warning('Slack installation skipped from credential health.', ['installation' => $row->id]);
            }
        }
    }

    private function installationReport(InstallationHealthRow $row): CredentialHealthReport
    {
        $category = $row->lastFailureCategory !== null
            ? (FailureCategory::tryFrom($row->lastFailureCategory) ?? FailureCategory::Other)
            : null;

        return new CredentialHealthReport(
            key: 'workspace.bot_token',
            kit: $this->kit(),
            provider: 'slack',
            kind: CredentialKind::OAuthToken,
            tenantKey: $row->ownerScope,         // the opaque key the host gave the kit; null = default install
            source: CredentialSource::Db,
            status: $this->status($row, $category),
            label: 'Slack workspace · bot token', // never the workspace name or domain
            lastSuccessAt: $row->lastSuccessAt,
            lastFailureAt: $category !== null ? $row->lastFailureAt : null,
            lastFailureCategory: $category,
            lastFailureStatusClass: $category !== null ? $row->lastFailureStatusClass : null, // '4xx', '5xx', 'none'
            lastFailureCode: $category !== null && in_array($row->lastFailureCode, self::CODES, true) ? $row->lastFailureCode : null,
            revokedAt: $row->revokedAt,
            manageRoute: 'nowo_slack_kit_admin_installations',
        );
    }

    private function status(InstallationHealthRow $row, ?FailureCategory $category): CredentialStatus
    {
        if ($row->revokedAt !== null) {
            return CredentialStatus::Revoked;
        }
        $failedLast = $row->lastFailureAt !== null
            && ($row->lastSuccessAt === null || $row->lastFailureAt >= $row->lastSuccessAt); // failure wins a tie
        if ($failedLast && $category === FailureCategory::Expired) {
            return CredentialStatus::Expired;
        }
        if ($failedLast && ($category?->needsAction() || $category === FailureCategory::Quota || $row->consecutiveTransportFailures >= 3)) {
            return CredentialStatus::Failing;
        }
        if ($row->lastSuccessAt !== null && $row->lastSuccessAt > $this->clock->now()->modify('-7 days')) {
            return CredentialStatus::Ok;
        }

        return CredentialStatus::Unknown;
    }
}
```

Labels are display text: words separated by spaces, built from constants and public, non-personal ids, never from
keys (`Slack workspace · bot token`, not `workspace.bot_token`). Catch `InvalidCredentialHealthReport` per row: fall
back to a constant label when a stored id is refused, or skip the row (logging its id only), so one bad row never
breaks the whole report.

A credential that was revoked and whose value the kit then deleted keeps its stored source (`db` or `env`) with
status `revoked`; `source: none` means "never configured", not "withdrawn".

`CredentialHealthReport` refuses inconsistent data (see [Validation rules](#validation-rules)): pass
`lastFailureCategory` exactly when `lastFailureAt` is set, `expirySource` exactly when `expiresAt` is set, and
`revokedAt` only with status `revoked`. Dates may be in any time zone; the report normalises them to UTC seconds.

### Register the reporter

The package ships no DI code. In the kit's extension, register for autoconfiguration when the kit's health feature is
on (`health.enabled`, default `true`); the host needs no configuration:

```php
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;

if ($config['health']['enabled']) {
    $container->registerForAutoconfiguration(CredentialHealthReporterInterface::class)
        ->addTag(CredentialHealthReporterInterface::TAG);
    $container->registerForAutoconfiguration(ConnectionHealthReporterInterface::class)
        ->addTag(ConnectionHealthReporterInterface::CONNECTION_TAG);
}
```

### Status semantics

Recommended thresholds (the host may recompute from the raw fields; Beacon does):

1. `revoked` if `revokedAt` is set;
2. else `expired` if `expiresAt <= now`, or the last failure has category `expired` and is newer than the last success;
3. else `failing` if the last outcome failed with `needsAction()` (auth, revoked, expired) or `quota`, or after 3 or
   more consecutive `transport` failures;
4. else `warning` if `expiresAt` is within 30 days, `source = env` (except bootstrap credentials), or a known scope is
   missing;
5. else `ok` if configured and at least one success in the last 7 days;
6. otherwise `unknown`.

`expiresAt` is the date a person must renew the value (typed by a person, reported by the provider, or read from the
credential itself: `ExpirySource::Typed` / `Provider` / `Derived`). Do not set it for short-lived tokens the kit
refreshes itself. Provider and derived dates both count as provider-reported for advance warnings and win over a
typed date.

### Persisting call outcomes

Each kit keeps its own small table or columns (`last_success_at`, `last_failure_at`, category, status class, code),
written by the client that makes the calls, never by `report()`:

- **Same outcome as stored**: write at most once a minute per credential (a conditional
  `UPDATE ... WHERE last_success_at < :now - 60s`), so a busy credential does not cost a write per call.
- **Outcome change** (success → failure, failure → success): write **immediately**, so a fresh failure or a recovery
  is never hidden by the throttle.

```php
// In the kit's API client, after a call that used the credential.
$this->outcomes->record(
    credential: 'workspace.bot_token',
    ownerScope: $scope,
    success: $ok,
    category: $ok ? null : FailureCategory::Auth,
    statusClass: $ok ? null : '4xx',
    code: $ok ? null : 'invalid_auth',
    at: $this->clock->now(),
); // throttles same-outcome writes to one a minute; writes an outcome change at once
```

### Dispatching the revocation event

Dispatch `CredentialRevokedEvent` when the kit **durably records** a transition into revoked / expired on provider
evidence (Slack `tokens_revoked` / `app_uninstalled` / `token_revoked` / `account_inactive`; `invalid_grant` when
refreshing an instance-held token; Entra `AADSTS7000222` → `expired`). Never on a single `401` / `invalid_auth` (that is
a `failing` report) and never for a person's own grant (that is a connection count).

Only the worker whose conditional update moved the row dispatches, after commit:

```php
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialRevokedEvent;
use Nowo\CredentialHealthContract\FailureCategory;

$moved = $this->connection->executeStatement(
    'UPDATE slack_installation SET revoked_at = :at, revoked_reason = :code WHERE id = :id AND revoked_at IS NULL',
    ['at' => $now->format('Y-m-d H:i:s'), 'code' => 'tokens_revoked', 'id' => $installationId],
);

if ($moved === 1) { // this worker made the transition: dispatch once, after the write is committed
    $this->dispatcher->dispatch(new CredentialRevokedEvent(
        kit: 'slack-kit',
        key: 'workspace.bot_token',
        provider: 'slack',
        kind: CredentialKind::OAuthToken,
        tenantKey: $ownerScope,
        revokedAt: $now,
        category: FailureCategory::Revoked, // Revoked or Expired only
        code: 'tokens_revoked',
    ));
}
```

The event re-arms only when the credential is replaced or reinstalled (the new value clears `revoked_at`). A crash
between commit and dispatch loses the event, but the next `report()` shows `revoked`, so the host converges within one
hourly run.

### Connection counts (optional)

Per-person credentials (delegated mailbox tokens, personal ClickUp tokens, user OAuth links) are **never** reported one
by one. A kit that owns such rows implements `ConnectionHealthReporterInterface` with one grouped query per kind (the
same class may also implement `CredentialHealthReporterInterface`: the tags are `TAG` and `CONNECTION_TAG`):

```php
use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;

final readonly class MailboxConnectionHealthReporter implements ConnectionHealthReporterInterface
{
    public function connectionCounts(): iterable
    {
        $zero = ['ok' => 0, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 0, 'unknown' => 0];
        $totals = $zero;
        $perTenant = [];
        foreach ($this->mailboxes->countByTenantAndHealth() as [$tenantKey, $status, $count]) { // GROUP BY
            $totals[$status] += $count;
            if ($tenantKey !== null) {
                $perTenant[$tenantKey] ??= $zero;
                $perTenant[$tenantKey][$status] += $count;
            }
        }

        yield new ConnectionHealthCounts(
            kit: 'mail-kit',
            kind: 'delegated_mailboxes',
            provider: 'microsoft',
            credentialKeys: ['graph.app.client_secret'],
            totals: $totals,         // every status present; fold warning into ok
            perTenant: $perTenant,   // empty when the kit stores no tenant
        );
    }
}
```

## Host side: aggregate the reports

### The aggregator

One service, shared by the page and the hourly check. Per call it iterates every reporter, isolates failures (one
broken kit shows as "reporter unavailable", never blanks the page or the hourly run; a reporter that fails mid-stream
is dropped whole, never kept half), refuses reports carrying another kit's id, drops duplicate identities (first wins,
logged once) and keeps nothing between calls.

```php
<?php

declare(strict_types=1);

namespace App\CredentialHealth;

use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Throwable;
use UnexpectedValueException;

final readonly class CredentialHealthAggregator
{
    /**
     * @param iterable<CredentialHealthReporterInterface> $reporters
     */
    public function __construct(
        #[AutowireIterator(CredentialHealthReporterInterface::TAG)]
        private iterable $reporters,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Call from a page load or the hourly check only, never per request.
     */
    public function collect(): CredentialHealthSnapshot
    {
        /** @var array<string, CredentialHealthReport> $reports */
        $reports = [];
        $unavailable = [];
        foreach ($this->reporters as $reporter) {
            $kit = $reporter->kit();
            $kitReports = [];
            try {
                foreach ($reporter->report() as $report) {
                    if ($report->kit !== $kit) {
                        throw new UnexpectedValueException('A reporter returned a report of another kit.');
                    }
                    $identity = $report->identity();
                    if (isset($reports[$identity]) || isset($kitReports[$identity])) {
                        $this->logger->warning('Duplicate credential health report ignored.', ['identity' => $identity]);
                        continue;
                    }
                    $kitReports[$identity] = $report;
                }
            } catch (Throwable $e) {
                // Drop this kit's partial output: half a report would hide credentials as "missing".
                $unavailable[] = $kit;
                $this->logger->error('Credential health reporter unavailable.', ['kit' => $kit, 'exception' => $e::class]);

                continue;
            }
            $reports += $kitReports;
        }

        return new CredentialHealthSnapshot($reports, $unavailable); // value object, built per call
    }
}
```

Then the host:

- maps `(kit, key)` to its own row (Beacon: a host map to readiness row ids); unmapped reports are ignored;
- shows `tenantKey = null` reports as instance rows and tenant reports only to people allowed to see that tenant
  (the host maps the opaque key back to its organisation);
- recomputes its own status from the raw fields if it wants (`lastOutcomeFailed()`, `expiresAt`, `revokedAt`, ...);
- escapes `label` as text; links `manageRoute` + `manageRouteParameters` through its router (and may override it);
- reads stored enum values with `tryFrom()` and falls back to `Other` / `Unknown`.

### Handling the revocation event

```php
use Nowo\CredentialHealthContract\CredentialRevokedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class AlertOnCredentialRevoked
{
    public function __invoke(CredentialRevokedEvent $event): void
    {
        // Claim first (unique key): a redelivery or a second worker never alerts twice.
        if (!$this->claims->claim('credential_revoked', $event->dedupeKey())) {
            return;
        }
        $this->alerts->credentialRevoked($event->identity(), $event->category, $event->code);
    }
}
```

`dedupeKey()` is `sha256(identity . '|' . revokedAt as Y-m-d\TH:i:s\Z)`; it ignores the category and the code. Hosts
tolerate repeats and out-of-order delivery.

## Validation rules

Every refusal is an `InvalidCredentialHealthReport` (an `InvalidArgumentException`) with a fixed message that never
contains the refused value.

| Field | Rule |
|---|---|
| `kit`, `provider` | `KEY_PATTERN` `/^[a-z0-9][a-z0-9_.:-]{0,63}$/` |
| `key` | `KEY_PATTERN`, and nothing secret-shaped (below; `slack.bot_token.default` is fine) |
| `tenantKey` (report, event, `perTenant` keys) | null, or 1–64 printable ASCII characters (`TENANT_KEY_PATTERN`); no leading or trailing whitespace; no `@`; no `//`; no `SECRET_PREFIX_PATTERN` match. No long-run rule: UUID tenant keys are fine |
| `label` | 1–120 characters of valid UTF-8; no control, format (bidi) or line/paragraph separator characters; no `@`, `＠` (U+FF20) or `﹫` (U+FE6B); no `//`; nothing secret-shaped (below) |
| `expiresAt` / `expirySource` | both or neither |
| `lastFailureAt` / `lastFailureCategory` | both or neither |
| `lastFailureStatusClass` | requires `lastFailureAt`; `1xx`–`5xx` or `none` |
| `lastFailureCode` | requires `lastFailureAt`; `CODE_PATTERN` `/^[A-Za-z0-9_.:-]{1,64}$/` (a machine code, never a message); nothing secret-shaped (`AADSTS7000222`, `invalid_grant` are fine) |
| `revokedAt` | requires status `revoked` |
| `source = none` | requires status `unknown`; no `expiresAt`, `lastSuccessAt` or `lastFailureAt` |
| `manageRoute` | a route name (`ROUTE_PATTERN`), never a URL or a path |
| `manageRouteParameters` | require `manageRoute`; at most 16; names `KEY_PATTERN` and not integer-like (`"7"`), use snake_case (`installation_id`) so they are valid route variables; values int, or a non-empty string of at most 128 bytes with no control character, `@`, `//` or secret-shaped content |
| Dates | normalised to UTC, second precision |

**Secret-shaped** (a best-effort guard, not a secret scanner): a well-known secret prefix (`SECRET_PREFIX_PATTERN`:
Slack `xox?-`, `-----BEGIN`, AWS `AKIA…` / `ASIA…` key ids, `sk_live_` / `sk_test_`, GitHub `gh?_`, JWT `eyJ…`), or a
run of `SECRET_RUN_MIN` (24) or more token characters `[A-Za-z0-9+/=_-]` that contains a digit. That last rule also
refuses a full GUID: only the last 4 characters of an instance-registered client id may appear. Hosts and domain names
(`acme.example.com`) are **not** detected: kits must not put them in labels.

`CredentialRevokedEvent` applies the same rules to `kit`, `key`, `provider`, `tenantKey` and `code`, and refuses any
category other than `revoked` or `expired`. `ConnectionHealthCounts` checks `kit` / `provider` (`KEY_PATTERN`), `kind`
(`KIND_PATTERN`, snake_case), `credentialKeys` (a list of distinct keys, same rules as `key`), the `perTenant` keys
(tenant key rules; any array shape is accepted, so a list would mean tenant keys `"0"`, `"1"`, ...), and every tally: exactly one int ≥ 0 per
`CredentialStatus` value (stored in case order). A numeric tenant key becomes an int key of `$perTenant` (PHP array
semantics): cast it with `(string)`.

## Privacy and security rules

1. No secret value, prefix, suffix, hash or length in any field (not even "…f3a9").
2. Public identifiers in `label` only when not personal: the provider name, a Slack app id, the **last 4 characters**
   of a client id **registered by the instance itself** (never a tenant's own app id, which can identify a customer).
3. No provider error body or message: `lastFailureCode` comes from a per-kit allow-list of machine codes; anything
   else becomes `null` with category `other`. No host, URL, path, query, header, IP, e-mail, person name or
   workspace/mailbox address.
4. `label` is display text built from constants and public ids; the host escapes it.
5. `manageRoute` is a route name, never a URL; parameters are scalar and non-personal.
6. Reports and events are safe to log at info level and to send in an alert e-mail as they are.
7. Reporters do no outbound I/O: no SSRF surface, no token use while reporting.
8. Exception messages are fixed strings.

## Worker mode

Reporters, the aggregator and listeners hold no per-call state (FrankenPHP worker mode, kernel reset off): every call
reads the stores again and builds new value objects. The value objects of this package are immutable and the package
has no static state.
