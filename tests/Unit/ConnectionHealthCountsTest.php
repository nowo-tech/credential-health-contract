<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\Internal\Guard;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_repeat;

#[CoversClass(ConnectionHealthCounts::class)]
#[CoversClass(Guard::class)]
final class ConnectionHealthCountsTest extends TestCase
{
    private const TALLY = ['unknown' => 1, 'ok' => 10, 'warning' => 0, 'expired' => 0, 'failing' => 2, 'revoked' => 3];

    public function testCounts(): void
    {
        $counts = new ConnectionHealthCounts(
            'mail-kit',
            'delegated_mailboxes',
            'microsoft',
            ['graph.app.client_secret'],
            self::TALLY,
            ['org-1' => self::TALLY, '42' => ['ok' => 1, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 0, 'unknown' => 0]],
        );
        $okPerTenant = [];
        foreach ($counts->perTenant as $tenantKey => $tally) {
            $okPerTenant[(string) $tenantKey] = $tally['ok'];
        }

        self::assertSame('mail-kit', $counts->kit);
        self::assertSame('delegated_mailboxes', $counts->kind);
        self::assertSame('microsoft', $counts->provider);
        self::assertSame(['graph.app.client_secret'], $counts->credentialKeys);
        // Normalised to the enum's case order.
        self::assertSame(['ok' => 10, 'warning' => 0, 'expired' => 0, 'failing' => 2, 'revoked' => 3, 'unknown' => 1], $counts->totals);
        self::assertSame(['ok', 'warning', 'expired', 'failing', 'revoked', 'unknown'], array_keys($counts->perTenant['org-1']));
        self::assertSame(['org-1' => 10, '42' => 1], $okPerTenant);
        self::assertSame(['org-1', 42], array_keys($counts->perTenant)); // numeric tenant key: int (PHP arrays)
        self::assertSame(10, $counts->count(CredentialStatus::Ok));
        self::assertSame(3, $counts->count(CredentialStatus::Revoked));
    }

    public function testNotTenantScoped(): void
    {
        $counts = new ConnectionHealthCounts('clickup-kit', 'personal_tokens', 'clickup', [], self::TALLY);

        self::assertSame([], $counts->credentialKeys);
        self::assertSame([], $counts->perTenant);
    }

    /**
     * @return iterable<string, array{string, string, string, array<mixed>, array<mixed>, array<mixed>, string}>
     */
    public static function refused(): iterable
    {
        $t = self::TALLY;

        yield 'kit' => ['Mail', 'k', 'p', [], $t, [], 'The kit must match'];
        yield 'kind camel' => ['mail-kit', 'delegatedMailboxes', 'p', [], $t, [], 'connection kind'];
        yield 'kind kebab' => ['mail-kit', 'delegated-mailboxes', 'p', [], $t, [], 'connection kind'];
        yield 'kind too long' => ['mail-kit', 'a' . str_repeat('b', 64), 'p', [], $t, [], 'connection kind'];
        yield 'provider' => ['mail-kit', 'k', 'P P', [], $t, [], 'The provider must match'];
        yield 'keys not a list' => ['mail-kit', 'k', 'p', ['a' => 'x'], $t, [], 'credentialKeys must be a list'];
        yield 'key not a string' => ['mail-kit', 'k', 'p', [1], $t, [], 'A credential key must match'];
        yield 'key invalid' => ['mail-kit', 'k', 'p', ['App'], $t, [], 'A credential key must match'];
        yield 'key secret' => ['mail-kit', 'k', 'p', ['xoxb-1'], $t, [], 'A credential key must match'];
        yield 'keys duplicated' => ['mail-kit', 'k', 'p', ['app.secret', 'app.secret'], $t, [], 'must not contain duplicates'];
        yield 'tenant key e-mail' => ['mail-kit', 'k', 'p', [], $t, ['ops@example.com' => $t], 'tenant key'];
        yield 'tenant key url' => ['mail-kit', 'k', 'p', [], $t, ['https://x' => $t], 'tenant key'];
        yield 'tenant key padded' => ['mail-kit', 'k', 'p', [], $t, [' org' => $t], 'tenant key'];
        yield 'tally missing case' => ['mail-kit', 'k', 'p', [], ['ok' => 1, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 0], [], 'A tally must have'];
        yield 'tally extra key' => ['mail-kit', 'k', 'p', [], $t + ['paused' => 1], [], 'A tally must have'];
        yield 'tally wrong key' => ['mail-kit', 'k', 'p', [], ['ok' => 1, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 0, 'healthy' => 0], [], 'A tally must have'];
        yield 'tally negative' => ['mail-kit', 'k', 'p', [], ['ok' => -1] + $t, [], 'A tally must have'];
        yield 'tally string count' => ['mail-kit', 'k', 'p', [], ['ok' => '1'] + $t, [], 'A tally must have'];
        yield 'tenant key empty' => ['mail-kit', 'k', 'p', [], $t, ['' => $t], 'tenant key'];
        yield 'tenant key too long' => ['mail-kit', 'k', 'p', [], $t, [str_repeat('t', 65) => $t], 'tenant key'];
        yield 'tenant tally not an array' => ['mail-kit', 'k', 'p', [], $t, ['org-1' => 5], 'A tally must have'];
        yield 'tenant tally incomplete' => ['mail-kit', 'k', 'p', [], $t, ['org-1' => ['ok' => 1]], 'A tally must have'];
    }

    /**
     * @param array<mixed> $credentialKeys
     * @param array<mixed> $totals
     * @param array<mixed> $perTenant
     */
    #[DataProvider('refused')]
    public function testRefused(string $kit, string $kind, string $provider, array $credentialKeys, array $totals, array $perTenant, string $messagePart): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage($messagePart);

        /* @phpstan-ignore argument.type, argument.type, argument.type */
        new ConnectionHealthCounts($kit, $kind, $provider, $credentialKeys, $totals, $perTenant);
    }
}
