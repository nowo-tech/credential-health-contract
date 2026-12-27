<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\Internal\Guard;
use SensitiveParameter;

use function hash;

/**
 * PSR-14 event (a plain object; this package does not depend on psr/event-dispatcher): a credential the kit uses has
 * just been revoked, or has expired, according to the provider.
 *
 * The kit dispatches it once per transition, after its own durable write: only the worker whose conditional update
 * moved the row dispatches, after commit. It re-arms only when the credential is replaced or reinstalled. Never on a
 * single 401 / invalid_auth (that is a Failing report) and never for a person's own grant (connection counts).
 * Delivery is at-least-once-ish: hosts claim on {@see self::dedupeKey()} and tolerate repeats and out-of-order
 * delivery; a lost event is caught up by the next report().
 *
 * Ids and machine codes only: safe to log and to put in an alert e-mail as it is.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class CredentialRevokedEvent
{
    public string $kit;
    public string $key;
    public string $provider;
    public ?string $tenantKey;
    public DateTimeImmutable $revokedAt;
    public ?string $code;

    /**
     * @param string $kit kit id ({@see CredentialHealthReporterInterface::kit()})
     * @param string $key the credential's key, as in its {@see CredentialHealthReport}
     * @param string $provider vendor id
     * @param CredentialKind $kind what sort of credential it is
     * @param string|null $tenantKey opaque tenant key; null = instance credential
     * @param DateTimeImmutable $revokedAt when the provider withdrew it or it expired (normalised to UTC, seconds)
     * @param FailureCategory $category Revoked or Expired only (the constructor refuses the others)
     * @param string|null $code provider machine code (`tokens_revoked`, `app_uninstalled`, `invalid_grant`,
     *                          `AADSTS7000222`), never a message
     *
     * @throws InvalidCredentialHealthReport when a rule is broken
     */
    public function __construct(
        string $kit,
        #[SensitiveParameter]
        string $key,
        string $provider,
        public CredentialKind $kind,
        #[SensitiveParameter]
        ?string $tenantKey,
        DateTimeImmutable $revokedAt,
        public FailureCategory $category,
        #[SensitiveParameter]
        ?string $code = null,
    ) {
        $this->kit       = Guard::id($kit, 'The kit must match CredentialHealthReport::KEY_PATTERN.');
        $this->key       = Guard::key($key, 'The key must match CredentialHealthReport::KEY_PATTERN and must not look like a secret.');
        $this->provider  = Guard::id($provider, 'The provider must match CredentialHealthReport::KEY_PATTERN.');
        $this->tenantKey = Guard::tenantKey($tenantKey);
        if ($category !== FailureCategory::Revoked && $category !== FailureCategory::Expired) {
            throw new InvalidCredentialHealthReport('A revocation event has category revoked or expired.');
        }
        $this->code      = Guard::code($code);
        $this->revokedAt = Guard::utc($revokedAt);
    }

    /**
     * Same as {@see CredentialHealthReport::identity()}: `kit|key|tenantKey`.
     */
    public function identity(): string
    {
        return CredentialHealthReport::identityOf($this->kit, $this->key, $this->tenantKey);
    }

    /**
     * `sha256(identity . '|' . revokedAt as Y-m-d\TH:i:s\Z)`, lowercase hex: hosts claim on it so a redelivery never
     * alerts twice. Independent of the category and the code (a revocation is one transition).
     */
    public function dedupeKey(): string
    {
        return hash('sha256', $this->identity() . '|' . $this->revokedAt->format('Y-m-d\TH:i:s\Z'));
    }
}
