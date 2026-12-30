# Contributing

Thanks for helping. This package is deliberately small: the credential health contract between kits and hosts
(interfaces, value objects, enums, one exception), with no dependencies beyond PHP.

## Table of contents

- [Code of Conduct](#code-of-conduct)
- [What belongs here](#what-belongs-here)
- [Getting started](#getting-started)
- [Quality gates](#quality-gates)
- [Backward compatibility](#backward-compatibility)
- [Commits and pull requests](#commits-and-pull-requests)
- [Cursor Agent chat](#cursor-agent-chat)

## Code of Conduct

Everyone taking part in this project follows the [Code of Conduct](../CODE_OF_CONDUCT.md).

## What belongs here

Only what a kit and a host must agree on to exchange credential health: the reporter interfaces, the report and
counts value objects, the enums and the revocation event. Implementations live in the kits (SlackKit, AuthKit,
MailKit, ...); aggregation, evaluation and alerting live in the host (Symfony Beacon). No DI code, no persistence.

If a change would add a `require` entry, it is almost certainly in the wrong repository.

## Getting started

```bash
make setup-hooks     # once: installs .githooks (commit-msg strips AI co-author trailers, REQ-GIT-001)
make up              # PHP 8.2 dev container (Docker)
make qa              # cs-check + phpstan + test
make release-check   # the full chain before a release (REQ-MAKE-002)
```

Without Docker, the same gates run with `composer install && composer qa`.

## Quality gates

- `composer cs-check` / `composer cs-fix` — PHP-CS-Fixer.
- `composer phpstan` — level max, empty `ignoreErrors`.
- `composer test` — PHPUnit; `composer test-coverage` must stay at 100% of lines and methods (CI enforces it).
- `composer rector-dry` — Rector, no pending changes.
- `composer igor` — Igor worker-state audit (REQ-CS-008).
- `composer validate --strict` and `composer audit`.

CI runs the tests on PHP 8.2–8.5 plus PHPStan and the style check; all must pass.

## Backward compatibility

Every element here is public API for kits and hosts released independently of this one (README "Versioning"):

- 0.x: a minor may break, with an UPGRADING note and a heads-up to hosts.
- From 1.0: a new `CredentialKind`, `FailureCategory` or `ExpirySource` case or an **optional trailing** constructor
  parameter is a minor; a new `CredentialStatus` or `CredentialSource` case is a major; adding an interface
  method, tightening a validation rule, removing or renaming a case, a field or a method is a major. Enum values never
  change. New capabilities come as new optional interfaces.
- `Internal\Guard` is not public API.

## Commits and pull requests

- Conventional commit subjects (`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`).
- No AI co-author trailers of any kind (REQ-GIT-001). Run `make setup-hooks` before your first commit, and
  `make check-no-cursor-coauthor` after the release commit and **before** `git push`.
- One topic per pull request, with the changelog entry in the same pull request.
- `main` is protected: pull request plus green CI, no force-push, no deletion (REQ-GIT-002).

## Cursor Agent chat

Submit with **Ctrl+Enter** (macOS: **⌘+Enter**) so Enter inserts a newline, and queue follow-up messages instead of
interrupting the running agent:

```json
{
  "cursor.composer.queueMessageDefaultBehavior": "queue"
}
```
