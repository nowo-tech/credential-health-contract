<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialRevokedEvent;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\FailureCategory;
use Nowo\CredentialHealthContract\Internal\Guard;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function hash;

#[CoversClass(CredentialRevokedEvent::class)]
#[CoversClass(Guard::class)]
final class CredentialRevokedEventTest extends TestCase
{
    public function testEvent(): void
    {
        $event = new CredentialRevokedEvent(
            'slack-kit',
            'workspace.bot_token',
            'slack',
            CredentialKind::OAuthToken,
            'org-42',
            new DateTimeImmutable('2026-12-27 11:30:15.250000', new DateTimeZone('Europe/Madrid')),
            FailureCategory::Revoked,
            'tokens_revoked',
        );

        self::assertSame('slack-kit', $event->kit);
        self::assertSame('workspace.bot_token', $event->key);
        self::assertSame('slack', $event->provider);
        self::assertSame(CredentialKind::OAuthToken, $event->kind);
        self::assertSame('org-42', $event->tenantKey);
        self::assertSame(FailureCategory::Revoked, $event->category);
        self::assertSame('tokens_revoked', $event->code);
        self::assertSame('2026-12-27T10:30:15.000000+00:00', $event->revokedAt->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('UTC', $event->revokedAt->getTimezone()->getName());
        self::assertSame('slack-kit|workspace.bot_token|org-42', $event->identity());
        self::assertSame(
            hash('sha256', 'slack-kit|workspace.bot_token|org-42|2026-12-27T10:30:15Z'),
            $event->dedupeKey(),
        );
    }

    public function testIdentityMatchesTheReport(): void
    {
        $at     = new DateTimeImmutable('2026-12-27 10:00:00 UTC');
        $event  = new CredentialRevokedEvent('auth-kit', 'social.microsoft', 'microsoft', CredentialKind::ClientSecret, null, $at, FailureCategory::Expired);
        $report = new CredentialHealthReport(
            'social.microsoft',
            'auth-kit',
            'microsoft',
            CredentialKind::ClientSecret,
            null,
            CredentialSource::Db,
            CredentialStatus::Revoked,
            'Microsoft sign-in · client …1a2b',
            revokedAt: $at,
        );

        self::assertNull($event->code);
        self::assertSame($report->identity(), $event->identity());
        self::assertSame('auth-kit|social.microsoft|', $event->identity());
    }

    public function testDedupeKeyIsStableAcrossRedeliveriesAndTimeZones(): void
    {
        $utc         = new CredentialRevokedEvent('slack-kit', 'workspace.bot_token', 'slack', CredentialKind::OAuthToken, null, new DateTimeImmutable('2026-12-27 10:00:00 UTC'), FailureCategory::Revoked, 'app_uninstalled');
        $madrid      = new CredentialRevokedEvent('slack-kit', 'workspace.bot_token', 'slack', CredentialKind::OAuthToken, null, new DateTimeImmutable('2026-12-27 11:00:00.999', new DateTimeZone('Europe/Madrid')), FailureCategory::Expired, 'tokens_revoked');
        $later       = new CredentialRevokedEvent('slack-kit', 'workspace.bot_token', 'slack', CredentialKind::OAuthToken, null, new DateTimeImmutable('2026-12-27 10:00:01 UTC'), FailureCategory::Revoked);
        $otherTenant = new CredentialRevokedEvent('slack-kit', 'workspace.bot_token', 'slack', CredentialKind::OAuthToken, 't1', new DateTimeImmutable('2026-12-27 10:00:00 UTC'), FailureCategory::Revoked);

        self::assertSame($utc->dedupeKey(), $madrid->dedupeKey());
        self::assertNotSame($utc->dedupeKey(), $later->dedupeKey());
        self::assertNotSame($utc->dedupeKey(), $otherTenant->dedupeKey());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $utc->dedupeKey());
    }

    /**
     * @return iterable<string, array{FailureCategory}>
     */
    public static function refusedCategories(): iterable
    {
        yield 'auth' => [FailureCategory::Auth];
        yield 'quota' => [FailureCategory::Quota];
        yield 'transport' => [FailureCategory::Transport];
        yield 'other' => [FailureCategory::Other];
    }

    #[DataProvider('refusedCategories')]
    public function testRefusesNonRevocationCategories(FailureCategory $category): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage('A revocation event has category revoked or expired.');

        new CredentialRevokedEvent('slack-kit', 'workspace.bot_token', 'slack', CredentialKind::OAuthToken, null, new DateTimeImmutable(), $category);
    }

    /**
     * @return iterable<string, array{string, string, string, string|null, string|null, string}>
     */
    public static function refusedFields(): iterable
    {
        yield 'kit' => ['Slack', 'k', 'slack', null, null, 'The kit must match'];
        yield 'key' => ['slack-kit', 'k|x', 'slack', null, null, 'The key must match'];
        yield 'provider' => ['slack-kit', 'k', '', null, null, 'The provider must match'];
        yield 'tenant' => ['slack-kit', 'k', 'slack', '', null, 'tenant key'];
        yield 'code' => ['slack-kit', 'k', 'slack', null, 'token was revoked by user', 'machine code'];
        yield 'code secret' => ['slack-kit', 'k', 'slack', null, 'xoxb-1', 'machine code'];
        yield 'key secret' => ['slack-kit', 'xoxb-1', 'slack', null, null, 'must not look like a secret'];
        yield 'tenant e-mail' => ['slack-kit', 'k', 'slack', 'a@b.c', null, 'tenant key'];
        yield 'tenant whitespace' => ['slack-kit', 'k', 'slack', 'org ', null, 'tenant key'];
    }

    #[DataProvider('refusedFields')]
    public function testRefusesInvalidFields(string $kit, string $key, string $provider, ?string $tenantKey, ?string $code, string $messagePart): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage($messagePart);

        new CredentialRevokedEvent($kit, $key, $provider, CredentialKind::OAuthToken, $tenantKey, new DateTimeImmutable(), FailureCategory::Revoked, $code);
    }
}
