<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialRevokedEvent;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\Internal\Guard;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use Nowo\CredentialHealthContract\Tests\Fixtures\ExampleConnectionReporter;
use Nowo\CredentialHealthContract\Tests\Fixtures\ExampleKitReporter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Throwable;

use function array_keys;
use function file_get_contents;
use function json_decode;

#[CoversNothing]
final class ContractTest extends TestCase
{
    public function testTags(): void
    {
        self::assertSame('nowo.credential_health_reporter', CredentialHealthReporterInterface::TAG);
        self::assertSame('nowo.connection_health_reporter', ConnectionHealthReporterInterface::TAG);
    }

    public function testNoRuntimeDependencyBeyondPhp(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);
        self::assertIsArray($composer);
        self::assertIsArray($composer['require']);
        self::assertSame(['php'], array_keys($composer['require']));
        self::assertIsArray($composer['suggest']);
        self::assertArrayHasKey('psr/event-dispatcher', $composer['suggest']);
    }

    public function testValueObjectsAreFinalReadonlyWithoutStaticState(): void
    {
        foreach ([CredentialHealthReport::class, CredentialRevokedEvent::class, ConnectionHealthCounts::class, Guard::class] as $class) {
            $reflection = new ReflectionClass($class);
            self::assertTrue($reflection->isFinal(), $class);
            self::assertSame([], $reflection->getStaticProperties(), $class);
            if ($class !== Guard::class) {
                self::assertTrue($reflection->isReadOnly(), $class);
            }
        }
        self::assertTrue((new ReflectionClass(InvalidCredentialHealthReport::class))->isFinal());
    }

    public function testExampleKitReporter(): void
    {
        $at       = new DateTimeImmutable('2026-12-27 10:00:00 UTC');
        $reporter = new ExampleKitReporter(true, [
            ['tenant' => null, 'revoked_at' => null, 'last_success_at' => $at, 'last_failure_at' => null, 'last_failure' => null],
            ['tenant' => 'org-1', 'revoked_at' => $at, 'last_success_at' => null, 'last_failure_at' => $at, 'last_failure' => 'revoked'],
            ['tenant' => 'org-2', 'revoked_at' => null, 'last_success_at' => $at, 'last_failure_at' => $at, 'last_failure' => 'auth'],
        ]);

        $statuses = [];
        foreach ($reporter->report() as $report) {
            self::assertSame($reporter->kit(), $report->kit);
            $statuses[$report->identity()] = $report->status;
        }

        self::assertSame([
            'example-kit|app.client_secret|'        => CredentialStatus::Ok,
            'example-kit|workspace.bot_token|'      => CredentialStatus::Ok,
            'example-kit|workspace.bot_token|org-1' => CredentialStatus::Revoked,
            'example-kit|workspace.bot_token|org-2' => CredentialStatus::Failing, // tie: failure wins
        ], $statuses);

        $notConfigured = new ExampleKitReporter(false, []);
        foreach ($notConfigured->report() as $report) {
            self::assertSame(CredentialStatus::Unknown, $report->status);
        }
        foreach ((new ExampleConnectionReporter())->connectionCounts() as $counts) {
            self::assertSame(1, $counts->count(CredentialStatus::Revoked));
        }
    }

    /**
     * The host-side aggregator of docs/USAGE.md: one broken reporter never blanks the page; first identity wins.
     */
    public function testHostAggregatorIsolatesBrokenReporters(): void
    {
        $broken = new class implements CredentialHealthReporterInterface {
            public function kit(): string
            {
                return 'broken-kit';
            }

            public function report(): iterable
            {
                throw new RuntimeException('storage down');
            }
        };
        $good = new ExampleKitReporter(true, []);

        $reports     = [];
        $unavailable = [];
        foreach ([$broken, $good, $good] as $reporter) {
            try {
                foreach ($reporter->report() as $report) {
                    $reports[$report->identity()] ??= $report;
                }
            } catch (Throwable) {
                $unavailable[] = $reporter->kit();
            }
        }

        self::assertSame(['broken-kit'], $unavailable);
        self::assertSame(['example-kit|app.client_secret|'], array_keys($reports));
    }
}
