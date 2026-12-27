<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\ExpirySource;
use Nowo\CredentialHealthContract\FailureCategory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * The enum values are part of the contract: they are stored and shared with hosts, and never change.
 */
#[CoversClass(CredentialStatus::class)]
#[CoversClass(FailureCategory::class)]
final class EnumsTest extends TestCase
{
    public function testStableValues(): void
    {
        self::assertSame(['ok', 'warning', 'expired', 'failing', 'revoked', 'unknown'], array_map(static fn (CredentialStatus $c): string => $c->value, CredentialStatus::cases()));
        self::assertSame(['db', 'env', 'none'], array_map(static fn (CredentialSource $c): string => $c->value, CredentialSource::cases()));
        self::assertSame(
            ['client_secret', 'oauth_token', 'api_key', 'webhook_secret', 'private_key', 'certificate', 'access_key_pair', 'password', 'other'],
            array_map(static fn (CredentialKind $c): string => $c->value, CredentialKind::cases()),
        );
        self::assertSame(['typed', 'provider', 'derived'], array_map(static fn (ExpirySource $c): string => $c->value, ExpirySource::cases()));
        self::assertSame(['auth', 'revoked', 'expired', 'quota', 'transport', 'other'], array_map(static fn (FailureCategory $c): string => $c->value, FailureCategory::cases()));
    }

    public function testBrokenStatuses(): void
    {
        self::assertFalse(CredentialStatus::Ok->isBroken());
        self::assertFalse(CredentialStatus::Warning->isBroken());
        self::assertTrue(CredentialStatus::Expired->isBroken());
        self::assertTrue(CredentialStatus::Failing->isBroken());
        self::assertTrue(CredentialStatus::Revoked->isBroken());
        self::assertFalse(CredentialStatus::Unknown->isBroken());
    }

    public function testCategoriesThatNeedAPerson(): void
    {
        self::assertTrue(FailureCategory::Auth->needsAction());
        self::assertTrue(FailureCategory::Revoked->needsAction());
        self::assertTrue(FailureCategory::Expired->needsAction());
        self::assertFalse(FailureCategory::Quota->needsAction());
        self::assertFalse(FailureCategory::Transport->needsAction());
        self::assertFalse(FailureCategory::Other->needsAction());
    }

    public function testUnknownStoredValuesFallBack(): void
    {
        self::assertSame(CredentialKind::Other, CredentialKind::tryFrom(self::stored('quantum_key')) ?? CredentialKind::Other);
        self::assertSame(FailureCategory::Other, FailureCategory::tryFrom(self::stored('cosmic_ray')) ?? FailureCategory::Other);
    }

    private static function stored(string $value): string
    {
        return $value;
    }
}
