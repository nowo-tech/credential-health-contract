<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * Who knows a credential's expiry date. Provider and Derived dates both need a person to renew the credential and
 * count as provider-reported for advance warnings; a provider date wins over a typed one.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum ExpirySource: string
{
    /** A person typed it (InstanceSettings `expires: true`). */
    case Typed = 'typed';

    /** The provider reported it (Graph passwordCredentials[].endDateTime, HubSpot). */
    case Provider = 'provider';

    /** Read from the credential itself (Apple JWT `exp`, certificate notAfter). */
    case Derived = 'derived';
}
