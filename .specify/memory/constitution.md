# Constitution — Nowo CredentialHealthContract

## Purpose

Framework-free credential health contract between nowo-tech kits and their hosts: `CredentialHealthReporterInterface`,
the validated `CredentialHealthReport`, its enums, `CredentialRevokedEvent`, and the optional connection counts.
Namespace `Nowo\CredentialHealthContract\`.

## Non-negotiables

1. No runtime dependency beyond PHP (no Symfony, Doctrine or PSR packages in `require`; `psr/event-dispatcher` only in `suggest`).
2. No secret, provider message, URL or personal data can travel in a report or an event; constructors refuse what they can detect, with fixed messages.
3. The public surface follows README "Versioning": 0.x minors may break with an UPGRADING note; from 1.0 enum values and interface methods are frozen within a major.
4. No mutable state (FrankenPHP worker mode, kernel reset false); PHPStan FrankenPHP rulesets and Igor stay clean.
5. PHPStan level max with empty `ignoreErrors`; line and method coverage of `src/` = 100%.
6. REQ-GIT-001: no AI co-author trailers in commits.
7. Implementations live in the kits; aggregation and alerting in the hosts; no DI code here.
