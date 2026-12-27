<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\ExpirySource;
use Nowo\CredentialHealthContract\FailureCategory;
use Nowo\CredentialHealthContract\Internal\Guard;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function str_contains;
use function str_repeat;

use const DATE_ATOM;

#[CoversClass(CredentialHealthReport::class)]
#[CoversClass(Guard::class)]
#[CoversClass(InvalidCredentialHealthReport::class)]
final class CredentialHealthReportTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     */
    private static function report(array $overrides = []): CredentialHealthReport
    {
        /** @var array{key?: string, kit?: string, provider?: string, kind?: CredentialKind, tenantKey?: string|null, source?: CredentialSource, status?: CredentialStatus, label?: string, expiresAt?: DateTimeImmutable|null, expirySource?: ExpirySource|null, lastSuccessAt?: DateTimeImmutable|null, lastFailureAt?: DateTimeImmutable|null, lastFailureCategory?: FailureCategory|null, lastFailureStatusClass?: string|null, lastFailureCode?: string|null, revokedAt?: DateTimeImmutable|null, manageRoute?: string|null, manageRouteParameters?: array<string, int|string>} $args */
        $args = $overrides + [
            'key'       => 'app.client_secret',
            'kit'       => 'slack-kit',
            'provider'  => 'slack',
            'kind'      => CredentialKind::ClientSecret,
            'tenantKey' => null,
            'source'    => CredentialSource::Db,
            'status'    => CredentialStatus::Ok,
            'label'     => 'Slack app A0123 · client secret',
        ];

        return new CredentialHealthReport(...$args);
    }

    public function testMinimalReport(): void
    {
        $report = self::report();

        self::assertSame('app.client_secret', $report->key);
        self::assertSame('slack-kit', $report->kit);
        self::assertSame('slack', $report->provider);
        self::assertSame(CredentialKind::ClientSecret, $report->kind);
        self::assertNull($report->tenantKey);
        self::assertSame(CredentialSource::Db, $report->source);
        self::assertSame(CredentialStatus::Ok, $report->status);
        self::assertSame('Slack app A0123 · client secret', $report->label);
        self::assertNull($report->expiresAt);
        self::assertNull($report->expirySource);
        self::assertNull($report->lastSuccessAt);
        self::assertNull($report->lastFailureAt);
        self::assertNull($report->lastFailureCategory);
        self::assertNull($report->lastFailureStatusClass);
        self::assertNull($report->lastFailureCode);
        self::assertNull($report->revokedAt);
        self::assertNull($report->manageRoute);
        self::assertSame([], $report->manageRouteParameters);
        self::assertSame('slack-kit|app.client_secret|', $report->identity());
        self::assertFalse($report->lastOutcomeFailed());
    }

    public function testFullReportNormalisesDatesToUtcSeconds(): void
    {
        $madrid = new DateTimeZone('Europe/Madrid');
        $report = self::report([
            'key'                    => 'workspace.bot_token',
            'kind'                   => CredentialKind::OAuthToken,
            'tenantKey'              => 'org-42',
            'status'                 => CredentialStatus::Revoked,
            'label'                  => 'Microsoft sign-in · client …1a2b',
            'expiresAt'              => new DateTimeImmutable('2027-01-31 10:00:00.654321', $madrid),
            'expirySource'           => ExpirySource::Provider,
            'lastSuccessAt'          => new DateTimeImmutable('2026-12-20 08:00:00', $madrid),
            'lastFailureAt'          => new DateTimeImmutable('2026-12-27 09:30:15.5', $madrid),
            'lastFailureCategory'    => FailureCategory::Revoked,
            'lastFailureStatusClass' => '4xx',
            'lastFailureCode'        => 'AADSTS7000222',
            'revokedAt'              => new DateTimeImmutable('2026-12-27 09:30:15', $madrid),
            'manageRoute'            => 'nowo_slack_kit.admin.installations',
            'manageRouteParameters'  => ['installation' => 12, 'tab' => 'apps'],
        ]);

        self::assertSame('org-42', $report->tenantKey);
        self::assertNotNull($report->expiresAt);
        self::assertSame('2027-01-31T09:00:00.000000+00:00', $report->expiresAt->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('UTC', $report->expiresAt->getTimezone()->getName());
        self::assertNotNull($report->lastSuccessAt);
        self::assertSame('2026-12-20T07:00:00+00:00', $report->lastSuccessAt->format(DATE_ATOM));
        self::assertNotNull($report->lastFailureAt);
        self::assertSame('2026-12-27T08:30:15.000000', $report->lastFailureAt->format('Y-m-d\TH:i:s.u'));
        self::assertNotNull($report->revokedAt);
        self::assertSame('2026-12-27T08:30:15+00:00', $report->revokedAt->format(DATE_ATOM));
        self::assertSame(ExpirySource::Provider, $report->expirySource);
        self::assertSame(FailureCategory::Revoked, $report->lastFailureCategory);
        self::assertSame('4xx', $report->lastFailureStatusClass);
        self::assertSame('AADSTS7000222', $report->lastFailureCode);
        self::assertSame('nowo_slack_kit.admin.installations', $report->manageRoute);
        self::assertSame(['installation' => 12, 'tab' => 'apps'], $report->manageRouteParameters);
        self::assertSame('slack-kit|workspace.bot_token|org-42', $report->identity());
        self::assertTrue($report->lastOutcomeFailed());
    }

    public function testNotConfiguredReport(): void
    {
        $report = self::report(['source' => CredentialSource::None, 'status' => CredentialStatus::Unknown]);

        self::assertSame(CredentialSource::None, $report->source);
        self::assertFalse($report->lastOutcomeFailed());
    }

    public function testLastOutcome(): void
    {
        $earlier = new DateTimeImmutable('2026-12-27 10:00:00 UTC');
        $later   = new DateTimeImmutable('2026-12-27 10:05:00 UTC');

        self::assertFalse(self::report(['lastSuccessAt' => $later])->lastOutcomeFailed());
        self::assertTrue(self::report([
            'lastFailureAt' => $earlier, 'lastFailureCategory' => FailureCategory::Auth,
        ])->lastOutcomeFailed());
        self::assertTrue(self::report([
            'lastSuccessAt' => $earlier, 'lastFailureAt' => $later, 'lastFailureCategory' => FailureCategory::Auth,
        ])->lastOutcomeFailed());
        self::assertFalse(self::report([
            'lastSuccessAt' => $later, 'lastFailureAt' => $earlier, 'lastFailureCategory' => FailureCategory::Auth,
        ])->lastOutcomeFailed());
    }

    public function testFailureWinsATieAtSecondPrecision(): void
    {
        // Same second, different microseconds and time zones: normalised to the same instant, failure wins.
        $report = self::report([
            'lastSuccessAt'       => new DateTimeImmutable('2026-12-27 10:00:00.900000 UTC'),
            'lastFailureAt'       => new DateTimeImmutable('2026-12-27 11:00:00.100000', new DateTimeZone('Europe/Madrid')),
            'lastFailureCategory' => FailureCategory::Transport,
        ]);

        self::assertEquals($report->lastSuccessAt, $report->lastFailureAt);
        self::assertTrue($report->lastOutcomeFailed());
    }

    public function testIdentityOf(): void
    {
        self::assertSame('auth-kit|social.microsoft|', CredentialHealthReport::identityOf('auth-kit', 'social.microsoft', null));
        self::assertSame('auth-kit|social.microsoft|t|1', CredentialHealthReport::identityOf('auth-kit', 'social.microsoft', 't|1'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedLabels(): iterable
    {
        yield 'plain' => ['Slack app A0123 · client secret'];
        yield 'client id last 4' => ['Microsoft sign-in · client …1a2b'];
        yield 'max length multibyte' => [str_repeat('é', 120)];
        yield 'long word without digit' => ['Microsoft-Entra-application-registration secret'];
        yield 'emoji' => ['🔑 Twilio account · auth token'];
        yield 'twenty-three token chars' => ['key ' . str_repeat('a1', 11) . 'b'];
        yield 'domain (not detected, documented)' => ['Slack app on example.com'];
        yield 'single slash' => ['Google / Gmail · client secret'];
    }

    #[DataProvider('acceptedLabels')]
    public function testAcceptedLabels(string $label): void
    {
        self::assertSame($label, self::report(['label' => $label])->label);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedLabels(): iterable
    {
        yield 'empty' => ['', 'without control characters'];
        yield 'too long' => [str_repeat('a', 121), 'without control characters'];
        yield 'invalid utf-8' => ["Slack \xC3\x28 app", 'valid UTF-8'];
        yield 'newline' => ["Slack app\nsecret", 'control'];
        yield 'nul' => ["Slack\0app", 'control'];
        yield 'bidi override' => ["Slack \u{202E}ppa", 'control'];
        yield 'line separator' => ["Slack \u{2028}app", 'control'];
        yield 'e-mail' => ['Gmail · ops@example.com', '"@"'];
        yield 'handle' => ['Slack bot @deploy', '"@"'];
        yield 'url' => ['Webhook https://hooks.example.com/x', '"//"'];
        yield 'scheme only' => ['smtp://relay', '"//"'];
        yield 'protocol-relative url' => ['Assets //cdn.example.com', '"//"'];
        yield 'fullwidth at' => ["Mailbox ops\u{FF20}example.com", '"@"'];
        yield 'small at' => ["Mailbox ops\u{FE6B}example.com", '"@"'];
        yield 'slack bot token' => ['Slack token xoxb-123', 'secret'];
        yield 'slack app token' => ['xoxa-2-abc', 'secret'];
        yield 'pem block' => ['-----BEGIN PRIVATE KEY', 'secret'];
        yield 'aws access key id' => ['S3 key AKIAIOSFODNN7EXAMPLE', 'secret'];
        yield 'stripe key' => ['Stripe sk_live_abc', 'secret'];
        yield 'github token' => ['GitHub ghp_abcdef', 'secret'];
        yield 'jwt' => ['Token eyJhbGciOiJIUzI1NiJ9.e30.x', 'secret'];
        yield 'full guid' => ['Entra app 3f2504e0-4f89-41d3-9a0c-0305e82c3301', 'secret'];
        yield 'hex secret' => ['secret 9f86d081884c7d659a2feaa0c55ad015', 'secret'];
        yield 'base64 secret' => ['value dGhpcyBpcyBhIHNlY3JldA0K+/==', 'secret'];
    }

    #[DataProvider('refusedLabels')]
    public function testRefusedLabels(string $label, string $messagePart): void
    {
        try {
            self::report(['label' => $label]);
            self::fail('The label should be refused.');
        } catch (InvalidCredentialHealthReport $e) {
            self::assertStringContainsString($messagePart, $e->getMessage());
            self::assertFalse($label !== '' && str_contains($e->getMessage(), $label), 'The message must not echo the value.');
        }
    }

    public function testLabelWithAtIsRefusedWithAFixedMessage(): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage('The label must not contain "@" (no e-mail address or account handle).');

        self::report(['label' => 'Mailbox jane.doe@example.com']);
    }

    public function testLabelWithSchemeSeparatorIsRefusedWithAFixedMessage(): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage('The label must not contain "//" (no URL).');

        self::report(['label' => 'Endpoint https://api.example.com']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function refusedReports(): iterable
    {
        $at = new DateTimeImmutable('2026-12-27 10:00:00 UTC');

        yield 'key uppercase' => [['key' => 'App.Secret'], 'The key must match'];
        yield 'key empty' => [['key' => ''], 'The key must match'];
        yield 'key too long' => [['key' => 'a' . str_repeat('b', 64)], 'The key must match'];
        yield 'key with pipe' => [['key' => 'a|b'], 'The key must match'];
        yield 'key leading dash' => [['key' => '-a'], 'The key must match'];
        yield 'key secret-shaped run' => [['key' => 'app_secret_2f9a8b7c6d5e4f3a2b1c0d'], 'must not look like a secret'];
        yield 'key slack token' => [['key' => 'xoxb-123'], 'must not look like a secret'];
        yield 'kit with space' => [['kit' => 'slack kit'], 'The kit must match'];
        yield 'provider url' => [['provider' => 'https://slack.com'], 'The provider must match'];
        yield 'tenant empty' => [['tenantKey' => ''], 'tenant key'];
        yield 'tenant too long' => [['tenantKey' => str_repeat('t', 65)], 'tenant key'];
        yield 'tenant non ascii' => [['tenantKey' => 'organización'], 'tenant key'];
        yield 'tenant control' => [['tenantKey' => "a\tb"], 'tenant key'];
        yield 'tenant e-mail' => [['tenantKey' => 'ops@example.com'], 'tenant key'];
        yield 'tenant url' => [['tenantKey' => 'https://acme.example'], 'tenant key'];
        yield 'tenant path' => [['tenantKey' => 'a//b'], 'tenant key'];
        yield 'tenant leading space' => [['tenantKey' => ' org-1'], 'tenant key'];
        yield 'tenant trailing space' => [['tenantKey' => 'org-1 '], 'tenant key'];
        yield 'tenant slack token' => [['tenantKey' => 'xoxb-1-2'], 'tenant key'];
        yield 'tenant stripe key' => [['tenantKey' => 'sk_live_abc'], 'tenant key'];
        yield 'expiresAt without source' => [['expiresAt' => $at], 'expiresAt and expirySource'];
        yield 'source without expiresAt' => [['expirySource' => ExpirySource::Typed], 'expiresAt and expirySource'];
        yield 'failure without category' => [['lastFailureAt' => $at], 'lastFailureAt and lastFailureCategory'];
        yield 'category without failure' => [['lastFailureCategory' => FailureCategory::Auth], 'lastFailureAt and lastFailureCategory'];
        yield 'status class without failure' => [['lastFailureStatusClass' => '4xx'], 'lastFailureStatusClass requires lastFailureAt'];
        yield 'status class int-like' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureStatusClass' => '401'], 'lastFailureStatusClass must be'];
        yield 'status class 6xx' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureStatusClass' => '6xx'], 'lastFailureStatusClass must be'];
        yield 'code without failure' => [['lastFailureCode' => 'invalid_auth'], 'lastFailureCode requires lastFailureAt'];
        yield 'code is a message' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureCode' => 'Invalid client secret provided'], 'machine code'];
        yield 'code secret-shaped run' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureCode' => 'AbCdEfGh1234567890AbCdEfGh'], 'machine code'];
        yield 'code slack token' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureCode' => 'xoxp-123'], 'machine code'];
        yield 'code too long' => [['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureCode' => str_repeat('A', 65)], 'machine code'];
        yield 'revokedAt not revoked' => [['revokedAt' => $at], 'revokedAt must have status revoked'];
        yield 'none not unknown' => [['source' => CredentialSource::None], 'source none must have status unknown'];
        yield 'none with expiry' => [['source' => CredentialSource::None, 'status' => CredentialStatus::Unknown, 'expiresAt' => $at, 'expirySource' => ExpirySource::Typed], 'source none carries no'];
        yield 'none with success' => [['source' => CredentialSource::None, 'status' => CredentialStatus::Unknown, 'lastSuccessAt' => $at], 'source none carries no'];
        yield 'none with failure' => [['source' => CredentialSource::None, 'status' => CredentialStatus::Unknown, 'lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth], 'source none carries no'];
        yield 'none with revokedAt' => [['source' => CredentialSource::None, 'status' => CredentialStatus::Unknown, 'revokedAt' => $at], 'revokedAt must have status revoked'];
        yield 'route is a url' => [['manageRoute' => 'https://beacon.example.com/admin'], 'route name'];
        yield 'route is a path' => [['manageRoute' => '/admin/slack'], 'route name'];
        yield 'params without route' => [['manageRouteParameters' => ['id' => 1]], 'require manageRoute'];
        yield 'param name invalid' => [['manageRoute' => 'r', 'manageRouteParameters' => ['Id' => 1]], 'parameter name'];
        yield 'param name integer' => [['manageRoute' => 'r', 'manageRouteParameters' => ['7' => 'x']], 'not be an integer'];
        yield 'param value float' => [['manageRoute' => 'r', 'manageRouteParameters' => ['id' => 1.5]], 'string or an int'];
        yield 'param value bool' => [['manageRoute' => 'r', 'manageRouteParameters' => ['id' => true]], 'string or an int'];
        yield 'param value array' => [['manageRoute' => 'r', 'manageRouteParameters' => ['id' => []]], 'string or an int'];
        yield 'param value email' => [['manageRoute' => 'r', 'manageRouteParameters' => ['who' => 'a@b.c']], 'parameter value is not allowed'];
        yield 'param value url' => [['manageRoute' => 'r', 'manageRouteParameters' => ['next' => 'https://x']], 'parameter value is not allowed'];
        yield 'param value token' => [['manageRoute' => 'r', 'manageRouteParameters' => ['t' => 'xoxb-1-2']], 'parameter value is not allowed'];
        yield 'param value control' => [['manageRoute' => 'r', 'manageRouteParameters' => ['t' => "a\nb"]], 'parameter value is not allowed'];
        yield 'param value empty' => [['manageRoute' => 'r', 'manageRouteParameters' => ['tab' => '']], 'parameter value is not allowed'];
        yield 'param value protocol-relative' => [['manageRoute' => 'r', 'manageRouteParameters' => ['next' => '//evil.example']], 'parameter value is not allowed'];
        yield 'too many params' => [['manageRoute' => 'r', 'manageRouteParameters' => self::params(17)], 'At most 16'];
        yield 'param value too long' => [['manageRoute' => 'r', 'manageRouteParameters' => ['t' => str_repeat('a', 129)]], 'parameter value is not allowed'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('refusedReports')]
    public function testRefusedReports(array $overrides, string $messagePart): void
    {
        $this->expectException(InvalidCredentialHealthReport::class);
        $this->expectExceptionMessage($messagePart);

        self::report($overrides);
    }

    public function testAcceptedEdgeValues(): void
    {
        $at     = new DateTimeImmutable('2026-12-27 10:00:00 UTC');
        $report = self::report([
            'key'                    => '0' . str_repeat('ab.', 21),
            'tenantKey'              => str_repeat('~', 64),
            'lastFailureAt'          => $at,
            'lastFailureCategory'    => FailureCategory::Transport,
            'lastFailureStatusClass' => 'none',
            'lastFailureCode'        => str_repeat('Z', 64),
            'manageRoute'            => 'app_admin:credentials',
            'manageRouteParameters'  => ['tab' => 'a', 'page' => -1, 'slug' => str_repeat('b', 128)],
        ]);

        self::assertSame('none', $report->lastFailureStatusClass);
        self::assertSame(['tab' => 'a', 'page' => -1, 'slug' => str_repeat('b', 128)], $report->manageRouteParameters);
    }

    public function testAcceptedIdsAndCodes(): void
    {
        $at = new DateTimeImmutable('2026-12-27 10:00:00 UTC');
        foreach (['AADSTS7000222', 'invalid_grant', 'AADSTS700016', 'token_revoked'] as $code) {
            self::assertSame($code, self::report(['lastFailureAt' => $at, 'lastFailureCategory' => FailureCategory::Auth, 'lastFailureCode' => $code])->lastFailureCode);
        }
        self::assertSame('slack.bot_token.default', self::report(['key' => 'slack.bot_token.default'])->key);
        self::assertSame('social.microsoft.entra_common', self::report(['key' => 'social.microsoft.entra_common'])->key);
        // UUID tenant keys are legitimate (no long-run rule on tenant keys).
        self::assertSame('3f2504e0-4f89-41d3-9a0c-0305e82c3301', self::report(['tenantKey' => '3f2504e0-4f89-41d3-9a0c-0305e82c3301'])->tenantKey);
        self::assertCount(16, self::report(['manageRoute' => 'r', 'manageRouteParameters' => self::params(16)])->manageRouteParameters);
    }

    /**
     * @return array<string, int>
     */
    private static function params(int $count): array
    {
        $params = [];
        for ($i = 1; $i <= $count; ++$i) {
            $params['p' . $i] = $i;
        }

        return $params;
    }

    public function testExceptionIsAnInvalidArgumentException(): void
    {
        self::assertInstanceOf(InvalidArgumentException::class, new InvalidCredentialHealthReport('x'));
    }
}
