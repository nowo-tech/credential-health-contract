<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * Why the last call that used a credential failed. The values are stable and shared with hosts (Beacon's
 * CredentialSignal failure categories). New cases are minor releases: read stored values with tryFrom() and treat an
 * unknown value as Other.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum FailureCategory: string
{
    /** Rejected: invalid client, secret or token (401, invalid_client, invalid_auth). */
    case Auth = 'auth';

    /** The provider says it was withdrawn (token_revoked, app_uninstalled, invalid_grant). */
    case Revoked = 'revoked';

    /** The provider says it expired (AADSTS7000222, expired refresh token). */
    case Expired = 'expired';

    /** Rate limit, quota or billing (429, ratelimited). */
    case Quota = 'quota';

    /** No usable answer (DNS, TLS, timeout, 5xx). */
    case Transport = 'transport';

    /** Anything else attributable to the credential (missing scope, app not found). */
    case Other = 'other';

    /**
     * Whether the credential itself needs a person: Auth, Revoked or Expired.
     */
    public function needsAction(): bool
    {
        return match ($this) {
            self::Auth, self::Revoked, self::Expired  => true,
            self::Quota, self::Transport, self::Other => false,
        };
    }
}
