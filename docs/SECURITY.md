# Security

Security posture of `nowo-tech/credential-health-contract`.

## Table of contents

- [Scope](#scope)
- [Reporting a vulnerability](#reporting-a-vulnerability)
- [Attack surface](#attack-surface)
- [Information disclosure](#information-disclosure)
- [Dependencies and update policy](#dependencies-and-update-policy)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)

## Scope

This package contains interfaces, immutable value objects, enums and one exception: the credential health contract
between kits and hosts. It has no services, no I/O, no database access, no file access, no network access, no
configuration and no runtime dependencies beyond PHP itself.

## Reporting a vulnerability

Report privately to <hectorfranco@nowo.tech>. Do not open a public issue for an unfixed vulnerability.

## Attack surface

Effectively none. The executable code is constructor validation (regular expressions on short strings, bounded
lengths), UTC normalisation of dates and a SHA-256 of an identity. Nothing here builds SQL, makes a call, or touches a
resource. The regular expressions are anchored and linear; inputs are length-bounded before any unbounded scan except
the label's secret-shape scan, which is linear in the (120-character) label.

## Information disclosure

The contract exists to show credential health **without** disclosing credentials:

- A report carries no secret value, prefix, suffix, hash or length, no provider error body or message, no host, URL,
  e-mail, person name or workspace/mailbox address (README "The contract", USAGE "Privacy and security rules").
- The constructor enforces what it can: labels refuse `@` (and `＠`, `﹫`), `//`, control / bidi characters and
  secret-shaped values (well-known token prefixes, long digit-bearing token runs, full GUIDs); keys and failure codes
  get the same secret-shape check; tenant keys refuse `@`, `//`, surrounding whitespace and secret prefixes; hosts and
  domain names are **not** detected; failure codes are short machine codes;
  route targets are route names, never URLs; route parameters are scalar and screened like labels. The secret-shape
  check is a best-effort guard, not a scanner: kits remain responsible for building labels from constants and public,
  non-personal ids only (the last 4 characters of a client id only for an app the instance itself registered).
- Exception messages are fixed strings: a refused value (possibly a secret pasted by mistake) is never echoed, and
  the checked constructor parameters are `#[\SensitiveParameter]`, so they never appear in a stack trace.
- Per-person credentials appear only as counts.

## Dependencies and update policy

`require` is `php: >=8.2 <8.7` and nothing else, so there is no third-party supply chain to track. Development
tooling (PHPUnit, PHPStan, PHP-CS-Fixer, Rector) is `require-dev` and never ships: `.gitattributes` marks
`tests/`, `.github/` and every tooling config `export-ignore`, so the distributed archive contains only `src/`,
`LICENSE`, `README.md`, `composer.json` and `docs/CHANGELOG.md` (check with `git archive HEAD | tar t`).

## Release security checklist (12.4.1)

| Item | Status (0.1.x) |
| --- | --- |
| `docs/SECURITY.md` and `.github/SECURITY.md` present | ✅ |
| `.env` files ignored; no secrets in the repository | ✅ |
| Safe defaults | ✅ (no configuration, no I/O) |
| Input validation | ✅ (every value object validated in its constructor; fixed messages) |
| `composer audit` clean | ✅ (CI) |
| No secrets / personal data in logs | ✅ (no logging; reports and events carry no secret or personal data by contract) |
| Cryptography, permissions, limits | — (none) |
| REQ-SEC-004 AI audit recorded | ✅ ZQZ 2026-12-27, GO after fixes |
