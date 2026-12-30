# GitHub Actions CI: requirements and configuration

Operator guide for the GitHub Actions workflows of this repository and for **REQ-GIT-001** (no AI co-author trailers in commit messages).

## Table of contents

- [Workflows](#workflows)
- [Rule: no AI co-author trailers](#rule-no-ai-co-author-trailers)
- [Files](#files)
- [Makefile targets](#makefile-targets)
- [CI job](#ci-job)
- [Verify locally](#verify-locally)
- [Clean published history](#clean-published-history)
- [Common pitfalls](#common-pitfalls)
- [Related documents](#related-documents)

## Workflows

| File | Name | Runs on |
|---|---|---|
| [`.github/workflows/ci.yml`](../.github/workflows/ci.yml) | CI | `push`, `pull_request` |
| [`.github/workflows/forward-compat.yml`](../.github/workflows/forward-compat.yml) | Forward compatibility | `push`, `pull_request` |
| [`.github/workflows/pr-lint.yml`](../.github/workflows/pr-lint.yml) | GitHub PR Lint | `pull_request` |
| [`.github/workflows/release.yml`](../.github/workflows/release.yml) | Create Release | `push` |
| [`.github/workflows/stale.yml`](../.github/workflows/stale.yml) | Stale Issues and Pull Requests | `schedule` |
| [`.github/workflows/sync-releases.yml`](../.github/workflows/sync-releases.yml) | Sync Releases | `workflow_dispatch`, `schedule` |

## Rule: no AI co-author trailers

Commit messages must not contain `Co-authored-by` trailers that attribute a commit to an AI tool, for example:

```text
Co-authored-by: Cursor <cursoragent@cursor.com>
```

The same applies to Claude and `anthropic.com` trailers (matched without regard to case).

Commits list human authors only. Tool attribution belongs in pull request descriptions or release notes, not in `git log`. The CI job exists because local hooks can be missing in a clone and local `git replace` references can hide trailers.

## Files

| File | Role |
|---|---|
| `.scripts/check-no-cursor-coauthor.sh` | Fails if a reachable commit has a forbidden trailer |
| `.scripts/check-no-claude-coauthor.sh` | Claude / `anthropic.com` trailer check, called by the script above |
| `.scripts/strip-cursor-coauthor-from-history.sh` | Rewrites commit messages of a local branch |
| `.githooks/commit-msg` | Removes forbidden trailers before the commit is created |
| `.cursor/rules/01-git-commits.mdc` | Editor agent rule: do not add the trailers |

## Makefile targets

```makefile
check-no-cursor-coauthor:
	@chmod +x .scripts/check-no-cursor-coauthor.sh .scripts/check-no-claude-coauthor.sh
	@./.scripts/check-no-cursor-coauthor.sh HEAD

strip-cursor-coauthor-from-history:
	@chmod +x .scripts/strip-cursor-coauthor-from-history.sh
	@./.scripts/strip-cursor-coauthor-from-history.sh main

setup-hooks:
	@chmod +x .githooks/pre-commit .githooks/commit-msg 2>/dev/null || true
	@git config core.hooksPath .githooks
	@echo "Git hooks installed (.githooks — includes commit-msg for REQ-GIT-001)."
```

`make release-check` runs `check-no-cursor-coauthor`.

Run `make setup-hooks` once per clone.

## CI job

The `git-hygiene` job of [`.github/workflows/ci.yml`](../.github/workflows/ci.yml):

```yaml
git-hygiene:
  name: Git history (no agent co-author)
  runs-on: ubuntu-latest
  steps:
    - name: Checkout code
      uses: actions/checkout@v7
      with:
        fetch-depth: 0

    - name: Check for Cursor / Claude co-author trailers (REQ-GIT-001)
      run: |
        chmod +x .scripts/check-no-cursor-coauthor.sh .scripts/check-no-claude-coauthor.sh
        ./.scripts/check-no-cursor-coauthor.sh HEAD
```

`fetch-depth: 0` is required: a shallow clone can hide older commits and let the job pass by mistake.

## Verify locally

```bash
make check-no-cursor-coauthor
git replace -l   # should print nothing
git --no-replace-objects log HEAD --format=%B | grep -i co-authored-by || echo clean
```

On failure the script lists the offending commits.

## Clean published history

Only needed when the check fails on a fresh clone. `git replace` does not help, because it does not change the remote.

1. Start with a clean working tree.
2. Remove local replace references: `git replace -d $(git replace -l)`.
3. Rewrite the messages: `make strip-cursor-coauthor-from-history`.
4. Verify with `make check-no-cursor-coauthor`.
5. Publishing the rewritten branch needs a forced push and may need the release tags to be created again. Agree on this with the maintainers first; branch protection can block it.

## Common pitfalls

| Problem | Fix |
|---|---|
| Hook present but `make setup-hooks` never run | Run it once per clone |
| Check run only before the release commit | Run it again after the commit and before `git push` |
| Shallow checkout in CI | Use `fetch-depth: 0` |
| Local `git replace` makes the local check pass | Delete the replace references |

## Related documents

- [Contributing](CONTRIBUTING.md)
- [Release](RELEASE.md)
