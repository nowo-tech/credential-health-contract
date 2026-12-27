# Configuration

This package has **no configuration**: it is a set of interfaces, value objects and enums.

What is configurable lives elsewhere:

- **Kits** decide whether their reporter is registered (`health.enabled`, default `true`), which provider machine
  codes they allow in `lastFailureCode`, and their default `manageRoute`.
- **Hosts** decide how reports map to their own rows, which status thresholds they apply, who sees tenant rows and
  who is alerted.

The status thresholds in [USAGE.md](USAGE.md#status-semantics) are recommendations, not settings of this package.
