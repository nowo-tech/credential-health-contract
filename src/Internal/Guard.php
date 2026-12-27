<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use SensitiveParameter;

use function preg_match;
use function preg_match_all;
use function str_contains;
use function strlen;
use function trim;

/**
 * Shared, stateless checks of the package's value objects. Not part of the public API: it may change in any release.
 *
 * Every refusal is an InvalidCredentialHealthReport with a fixed message that never contains the refused value; the
 * checked values are marked #[SensitiveParameter] so they never show in a stack trace either.
 *
 * @internal
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class Guard
{
    /** "@", FULLWIDTH COMMERCIAL AT (U+FF20), SMALL COMMERCIAL AT (U+FE6B). */
    private const AT_SIGNS = ['@', "\u{FF20}", "\u{FE6B}"];

    /**
     * kit and provider ids.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function id(#[SensitiveParameter] string $value, string $message): string
    {
        if (preg_match(CredentialHealthReport::KEY_PATTERN, $value) !== 1) {
            throw new InvalidCredentialHealthReport($message);
        }

        return $value;
    }

    /**
     * Credential keys: an id that must not look like a secret either (a key is never derived from the value).
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function key(#[SensitiveParameter] string $value, string $message): string
    {
        if (preg_match(CredentialHealthReport::KEY_PATTERN, $value) !== 1 || self::looksLikeASecret($value)) {
            throw new InvalidCredentialHealthReport($message);
        }

        return $value;
    }

    /**
     * Opaque tenant key: printable ASCII, no surrounding whitespace, no e-mail, no URL or path, no secret prefix.
     * No long-run rule: UUID tenant keys are legitimate.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function tenantKey(#[SensitiveParameter] ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (preg_match(CredentialHealthReport::TENANT_KEY_PATTERN, $value) !== 1
            || trim($value) !== $value
            || self::hasAtSign($value)
            || str_contains($value, '//')
            || preg_match(CredentialHealthReport::SECRET_PREFIX_PATTERN, $value) === 1) {
            throw new InvalidCredentialHealthReport('The tenant key must be 1 to 64 printable ASCII characters, without surrounding whitespace, "@", "//" or a secret prefix.');
        }

        return $value;
    }

    /**
     * @throws InvalidCredentialHealthReport
     */
    public static function code(#[SensitiveParameter] ?string $value): ?string
    {
        if ($value !== null && (preg_match(CredentialHealthReport::CODE_PATTERN, $value) !== 1 || self::looksLikeASecret($value))) {
            throw new InvalidCredentialHealthReport('The failure code must be a provider machine code of 1 to 64 characters [A-Za-z0-9_.:-].');
        }

        return $value;
    }

    /**
     * Display text built from constants and public, non-personal ids.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function label(#[SensitiveParameter] string $value): string
    {
        if (preg_match('/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]{1,' . CredentialHealthReport::LABEL_MAX . '}$/u', $value) !== 1) {
            throw new InvalidCredentialHealthReport('The label must be 1 to 120 characters of valid UTF-8 without control characters.');
        }
        if (self::hasAtSign($value)) {
            throw new InvalidCredentialHealthReport('The label must not contain "@" (no e-mail address or account handle).');
        }
        if (str_contains($value, '//')) {
            throw new InvalidCredentialHealthReport('The label must not contain "//" (no URL).');
        }
        if (self::looksLikeASecret($value)) {
            throw new InvalidCredentialHealthReport('The label looks like it contains a secret, a token or a full identifier.');
        }

        return $value;
    }

    /**
     * Values that may be shown or logged: not empty, no control characters, no e-mail, no URL, nothing secret-shaped.
     *
     * @throws InvalidCredentialHealthReport
     */
    public static function routeParameterValue(#[SensitiveParameter] string $value): string
    {
        if ($value === ''
            || strlen($value) > CredentialHealthReport::ROUTE_PARAMETER_VALUE_MAX
            || preg_match('/^[^\p{Cc}\p{Cf}\p{Zl}\p{Zp}]*$/u', $value) !== 1
            || self::hasAtSign($value)
            || str_contains($value, '//')
            || self::looksLikeASecret($value)) {
            throw new InvalidCredentialHealthReport('A manage route parameter value is not allowed (1 to 128 bytes, no control character, e-mail, URL or secret-shaped value).');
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

    private static function hasAtSign(string $value): bool
    {
        foreach (self::AT_SIGNS as $sign) {
            if (str_contains($value, $sign)) {
                return true;
            }
        }

        return false;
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
