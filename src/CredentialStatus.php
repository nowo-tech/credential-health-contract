<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * A kit's verdict on one credential. The values are stable (stored, logged and shared with hosts).
 *
 * Recommended thresholds (README "Status semantics"; a host is free to recompute from the raw report fields):
 * Revoked if revokedAt is set; else Expired if expiresAt has passed or the last failure (newer than the last success)
 * has category Expired; else Failing if the last outcome failed with a category that needs action or Quota, or after
 * 3 or more consecutive Transport failures; else Warning if it expires within 30 days, comes from the environment or
 * misses a known scope; else Ok if configured and successful at least once in 7 days; otherwise Unknown.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum CredentialStatus: string
{
    /** Configured, last outcome a success (or no failure), not expiring soon. */
    case Ok = 'ok';

    /** Works, but needs attention: expires within 30 days, environment fallback, missing scope. */
    case Warning = 'warning';

    /** The expiry date has passed, or the provider said "expired". */
    case Expired = 'expired';

    /** The last outcome failed for a credential reason (auth, quota, repeated transport failures). */
    case Failing = 'failing';

    /** The provider or a person withdrew it; a new value or a reinstall is needed. */
    case Revoked = 'revoked';

    /** Not configured, or no call ever observed. */
    case Unknown = 'unknown';

    /**
     * Whether the credential no longer works: Expired, Failing or Revoked.
     */
    public function isBroken(): bool
    {
        return match ($this) {
            self::Expired, self::Failing, self::Revoked => true,
            self::Ok, self::Warning, self::Unknown      => false,
        };
    }
}
