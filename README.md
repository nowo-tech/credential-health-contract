# credential-health-contract

Shared PHP contract for reporting the health of third-party credentials across nowo-tech bundles:

- `CredentialHealthReporterInterface`: per credential, last success, last failure with a category, and a provider-reported expiry. No external call inside `report()`; no secrets, hosts or messages in the result; worker-safe.
- `CredentialRevokedEvent` (PSR-14).
- The failure category enum: auth, revoked, expired, quota, transport, other.
- The report DTO.

Status: empty. The code lands with the approved contract and its audit.

License: MIT.
