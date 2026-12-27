# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Table of contents

- [[Unreleased]](#unreleased)
- [[0.1.0] - 2026-12-27](#010---2026-12-27)

## [Unreleased]

## [0.1.0] - 2026-12-27

First release (0.1.0): the credential health contract of Symfony Beacon spec 331 (block D), shared by kits and hosts.

### Added

- **Reporter port.** `CredentialHealthReporterInterface` (`kit()`, `report(): iterable<CredentialHealthReport>`,
  container tag `nowo.credential_health_reporter`): one report per third-party credential a kit holds, configured or
  not; stateless, no outbound call, bounded cost, no secrets, no filtering by user or tenant, never throws for a
  broken credential.
- **`CredentialHealthReport`.** Final readonly, validated in the constructor: key / kit / provider patterns, opaque
  tenant key (1–64 printable ASCII), source, status, kind, expiry date + source, last success, last failure +
  category + status class (`4xx`, `none`) + machine code, revocation date, manage route name + scalar parameters.
  Dates normalised to UTC seconds. `identity()` (`kit|key|tenantKey`), `identityOf()`, and `lastOutcomeFailed()`, where
  the failure wins a tie with the last success. The label is refused when it contains `@`, `//`, control or bidi
  characters, or something secret-shaped (well-known token prefixes, long digit-bearing token runs, full GUIDs), so
  only the last 4 characters of an instance-registered client id can appear.
- **Enums** with stable values: `CredentialStatus` (`ok`, `warning`, `expired`, `failing`, `revoked`, `unknown`;
  `isBroken()`), `CredentialSource` (`db`, `env`, `none`), `CredentialKind` (9 kinds), `ExpirySource` (`typed`,
  `provider`, `derived`), `FailureCategory` (`auth`, `revoked`, `expired`, `quota`, `transport`, `other`;
  `needsAction()`). From 1.0 a new `CredentialStatus` or `CredentialSource` case is a major; a new `CredentialKind`,
  `FailureCategory` or `ExpirySource` case is a minor.
- **`CredentialRevokedEvent`.** Plain PSR-14 event dispatched once per durable revoked/expired transition (category
  `revoked` or `expired` only); `identity()` and `dedupeKey()` (`sha256(identity|revokedAt)`) for host claims.
- **Connection counts (optional).** `ConnectionHealthReporterInterface` (`CONNECTION_TAG` = `nowo.connection_health_reporter`) and
  `ConnectionHealthCounts`: per-person / per-organisation connections as validated status tallies, in total and per
  tenant; never one row per person.
- `InvalidCredentialHealthReport` (`InvalidArgumentException`) with fixed, value-free messages.
- Audit ZQZ (2026-12-27) folded in before the release: tenant keys refuse `@`, `//`, surrounding whitespace and
  secret prefixes (report, event and `perTenant` keys; UUIDs stay valid); labels refuse `//` (not only `://`) and the
  `＠` / `﹫` look-alikes; keys and failure codes get the secret-shape check; manage route parameters are capped at 16
  and refuse empty values; duplicate `credentialKeys` are refused; the checked constructor parameters are
  `#[\SensitiveParameter]`; the connection tag is `ConnectionHealthReporterInterface::CONNECTION_TAG`, so one class
  may implement both reporter interfaces.
- No runtime dependency beyond PHP (`>=8.2 <8.7`); `psr/event-dispatcher` suggested only.

### Documentation

- README contract table, versioning and BC policy (0.x, then 1.0 after the second wave of kits).
- `docs/USAGE.md`: a kit-side reporter (per-row `InvalidCredentialHealthReport` handling with a constant fallback
  label), registration, status semantics, outcome persistence (same-outcome writes
  throttled to one a minute per credential, an outcome change written immediately), the revocation event with a
  once-per-transition conditional update, connection counts, and a host-side aggregator (drops a failing kit's partial output, refuses reports of another kit) and event
  listener.
- House scaffold from transaction-contract: Makefile + Docker dev container, CI (PHP 8.2–8.5, 100% coverage gate,
  PHPStan level max + FrankenPHP rulesets, Rector, Igor, PHP-CS-Fixer, `composer audit`), PR lint, release,
  sync-releases, stale and forward-compatibility workflows, `.githooks`, Spec Kit baseline `specs/001-baseline`.

[Unreleased]: https://github.com/nowo-tech/credential-health-contract/commits/main
