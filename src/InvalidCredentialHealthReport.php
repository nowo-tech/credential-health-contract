<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

use InvalidArgumentException;

/**
 * A value object of this package was built with a value that breaks one of its rules.
 *
 * The message is a fixed string naming the rule; it never echoes the refused value back (the value could be a secret
 * pasted by mistake), so the exception is safe to log.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class InvalidCredentialHealthReport extends InvalidArgumentException
{
}
