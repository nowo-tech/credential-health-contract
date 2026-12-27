# Upgrading

## Table of contents

- [To 0.1.0](#to-010)
- [Policy](#policy)

## To 0.1.0

First release. Nothing to migrate.

Kits: require `nowo-tech/credential-health-contract: ^0.1`, implement `CredentialHealthReporterInterface` (and
`ConnectionHealthReporterInterface` when they own per-person connections), register it for autoconfiguration with the
interface's `TAG`, and dispatch `CredentialRevokedEvent` once per revoked/expired transition. See
[USAGE.md](USAGE.md#kit-side-implement-the-reporter).

Hosts: require `^0.1`, collect the tagged reporters through one aggregator (see
[USAGE.md](USAGE.md#host-side-aggregate-the-reports)) and claim revocation events on `dedupeKey()`.

## Policy

- **0.x**: a minor release may break; each break is announced here with the steps for kits and hosts, and hosts get a
  heads-up before the release.
- **From 1.0**: a new `CredentialKind`, `FailureCategory` or `ExpirySource` case, or an optional trailing constructor
  parameter, is a minor (read stored values with `tryFrom()` and a fallback). A new `CredentialStatus` or
  `CredentialSource` case is a **major**, as is removing or renaming a case, a field or an interface method
  (announced here). Enum values never change.
