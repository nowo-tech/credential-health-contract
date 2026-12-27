<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Unit;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialRevokedEvent;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\Internal\Guard;
use Nowo\CredentialHealthContract\InvalidCredentialHealthReport;
use Nowo\CredentialHealthContract\Tests\Fixtures\ExampleKitReporter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use SensitiveParameter;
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
        self::assertSame('nowo.connection_health_reporter', ConnectionHealthReporterInterface::CONNECTION_TAG);
        self::assertInstanceOf(ConnectionHealthReporterInterface::class, new ExampleKitReporter(true, []));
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

    public function testSensitiveParametersAreMarked(): void
    {
        $expected = [
            CredentialHealthReport::class => ['key', 'tenantKey', 'label', 'lastFailureCode', 'manageRouteParameters'],
            CredentialRevokedEvent::class => ['key', 'tenantKey', 'code'],
        ];
        foreach ($expected as $class => $names) {
            $constructor = (new ReflectionClass($class))->getConstructor();
            self::assertNotNull($constructor);
            $marked = [];
            foreach ($constructor->getParameters() as $parameter) {
                if ($parameter->getAttributes(SensitiveParameter::class) !== []) {
                    $marked[] = $parameter->getName();
                }
            }
            self::assertSame($names, $marked, $class);
        }
        foreach (['id', 'key', 'tenantKey', 'code', 'label', 'routeParameterValue'] as $method) {
            $parameter = (new ReflectionMethod(Guard::class, $method))->getParameters()[0];
            self::assertNotSame([], $parameter->getAttributes(SensitiveParameter::class), $method);
        }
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
        foreach ($reporter->connectionCounts() as $counts) {
            self::assertSame(1, $counts->count(CredentialStatus::Revoked));
        }
    }

    /**
     * The host-side aggregator of docs/USAGE.md: a reporter that fails mid-stream is dropped whole (no half output),
     * reports of another kit are refused, and the first identity wins.
     */
    public function testHostAggregatorIsolatesBrokenReporters(): void
    {
        $partial = new class implements CredentialHealthReporterInterface {
            public function kit(): string
            {
                return 'partial-kit';
            }

            public function report(): iterable
            {
                yield new CredentialHealthReport('a', 'partial-kit', 'p', CredentialKind::ApiKey, null, CredentialSource::Db, CredentialStatus::Ok, 'Partial A');

                throw new RuntimeException('storage down');
            }
        };
        $impostor = new class implements CredentialHealthReporterInterface {
            public function kit(): string
            {
                return 'impostor-kit';
            }

            public function report(): iterable
            {
                yield new CredentialHealthReport('app.client_secret', 'example-kit', 'slack', CredentialKind::ClientSecret, null, CredentialSource::Db, CredentialStatus::Revoked, 'Forged');
            }
        };
        $good = new ExampleKitReporter(true, []);

        $reports     = [];
        $unavailable = [];
        foreach ([$partial, $impostor, $good, $good] as $reporter) {
            $kitReports = [];
            try {
                foreach ($reporter->report() as $report) {
                    if ($report->kit !== $reporter->kit()) {
                        throw new RuntimeException('Report of another kit.');
                    }
                    $kitReports[$report->identity()] ??= $report;
                }
            } catch (Throwable) {
                $unavailable[] = $reporter->kit();

                continue;
            }
            $reports += $kitReports;
        }

        self::assertSame(['partial-kit', 'impostor-kit'], $unavailable);
        self::assertSame(['example-kit|app.client_secret|'], array_keys($reports));
        self::assertSame(CredentialStatus::Ok, $reports['example-kit|app.client_secret|']->status);
    }
}
