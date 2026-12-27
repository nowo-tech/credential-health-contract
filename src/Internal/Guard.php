<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;

use function preg_match;
use function preg_match_all;
use function str_contains;
use function strlen;

/**
 * Shared, stateless checks of the package's value objects. Not part of the public API: it may change in any release.
 *
 * Every refusal is an InvalidCredentialHealthReport with a fixed message that never contains the refused value.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class Guard
{
    /**
     * @throws InvalidCredentialHealthReport
     */
    public static function id(string $value, string $message): string
    {
        if (preg_match(CredentialHealthReport::KEY_PATTERN, $value) !== 1) {
            throw new InvalidCredentialHealthReport($message);
        }

        return $value;
    }

    /**
     * @throws InvalidCredentialHealthReport
     */
    public static function tenantKey(?string $value): ?string
    {
        if ($value !== null && preg_match(CredentialHealthReport::TENANT_KEY_PATTERN, $value) !== 1) {
            throw new InvalidCredentialHealthReport('The tenant key must be 1 to 64 printable ASCII characters.');
        }

        return $value;
    }

    /**
     * @throws InvalidCredentialHealthReport
     */
    public static function code(?string $value): ?string
    {
        if ($value !== null && preg_match(CredentialHealthReport::CODE_PATTERN, $value) !== 1) {
            throw new InvalidCredentialHealthReport('The failure code must be a provider machine code of 1 to 64 characters [A-Za-z0-9_.:-].');
        }

        return $value;
    }

    /**
     * Display text built from constants and public, non-personal ids.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function label(string $value): string
    {
        if (preg_match('/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]{1,' . CredentialHealthReport::LABEL_MAX . '}$/u', $value) !== 1) {
            throw new InvalidCredentialHealthReport('The label must be 1 to 120 characters of valid UTF-8 without control characters.');
        }
        if (str_contains($value, '@')) {
            throw new InvalidCredentialHealthReport('The label must not contain "@" (no e-mail address or account handle).');
        }
        if (str_contains($value, '://')) {
            throw new InvalidCredentialHealthReport('The label must not contain "://" (no URL).');
        }
        if (self::looksLikeASecret($value)) {
            throw new InvalidCredentialHealthReport('The label looks like it contains a secret, a token or a full identifier.');
        }

        return $value;
    }

    /**
     * Free-text values that may be shown or logged: no control characters, no e-mail, no URL, nothing secret-shaped.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function routeParameterValue(string $value): string
    {
        if (strlen($value) > CredentialHealthReport::ROUTE_PARAMETER_VALUE_MAX
            || preg_match('/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]*$/u', $value) !== 1
            || str_contains($value, '@')
            || str_contains($value, '://')
            || self::looksLikeASecret($value)) {
            throw new InvalidCredentialHealthReport('A manage route parameter value is not allowed (at most 128 bytes, no control character, e-mail, URL or secret-shaped value).');
        }

        return $value;
    }

    /**
     * @return ($value is null ? null : DateTimeImmutable)
     */
    public static function utc(?DateTimeImmutable $value): ?DateTimeImmutable
    {
        if (!$value instanceof DateTimeImmutable) {
            return null;
        }

        return (new DateTimeImmutable('@' . $value->getTimestamp()))->setTimezone(new DateTimeZone('UTC'));
    }

    private static function looksLikeASecret(string $value): bool
    {
        if (preg_match(CredentialHealthReport::SECRET_PREFIX_PATTERN, $value) === 1) {
            return true;
        }
        if (preg_match_all('/[A-Za-z0-9+\/=_-]{' . CredentialHealthReport::SECRET_RUN_MIN . ',}/', $value, $runs) > 0) {
            foreach ($runs[0] as $run) {
                if (preg_match('/\d/', $run) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
