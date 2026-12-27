<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * Where the credential's value currently comes from. The database is the norm; the environment is a fallback.
 * Same values as SlackKit's SlackAppConfig source.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum CredentialSource: string
{
    /** Stored (encrypted) in the database and editable by a person. */
    case Db = 'db';

    /** Read from the environment (fallback). */
    case Env = 'env';

    /** Not configured: the report must have status Unknown and no outcome or expiry date. */
    case None = 'none';
}
