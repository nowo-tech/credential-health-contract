<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Fixtures;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialHealthReport;
use Nowo\CredentialHealthContract\CredentialHealthReporterInterface;
use Nowo\CredentialHealthContract\CredentialKind;
use Nowo\CredentialHealthContract\CredentialSource;
use Nowo\CredentialHealthContract\CredentialStatus;
use Nowo\CredentialHealthContract\FailureCategory;

/**
 * A kit-side reporter as docs/USAGE.md shows it: stateless, reads rows the kit already stores, streams reports.
 * One class implements both reporter interfaces (their tag constants differ: TAG / CONNECTION_TAG).
 */
final readonly class ExampleKitReporter implements CredentialHealthReporterInterface, ConnectionHealthReporterInterface
{
    /**
     * @param list<array{tenant: string|null, revoked_at: DateTimeImmutable|null, last_success_at: DateTimeImmutable|null, last_failure_at: DateTimeImmutable|null, last_failure: string|null}> $installations
     */
    public function __construct(private bool $appConfigured, private array $installations)
    {
    }

    public function kit(): string
    {
        return 'example-kit';
    }

    public function report(): iterable
    {
        yield new CredentialHealthReport(
            key: 'app.client_secret',
            kit: $this->kit(),
            provider: 'slack',
            kind: CredentialKind::ClientSecret,
            tenantKey: null,
            source: $this->appConfigured ? CredentialSource::Db : CredentialSource::None,
            status: $this->appConfigured ? CredentialStatus::Ok : CredentialStatus::Unknown,
            label: 'Slack app A0123 · client secret',
            manageRoute: 'example_kit_admin_app',
        );

        foreach ($this->installations as $row) {
            $category = $row['last_failure'] !== null ? FailureCategory::tryFrom($row['last_failure']) ?? FailureCategory::Other : null;
            $status   = match (true) {
                $row['revoked_at'] !== null                                                                                                    => CredentialStatus::Revoked,
                $category?->needsAction() === true && ($row['last_success_at'] === null || $row['last_failure_at'] >= $row['last_success_at']) => CredentialStatus::Failing,
                $row['last_success_at'] !== null                                                                                               => CredentialStatus::Ok,
                default                                                                                                                        => CredentialStatus::Unknown,
            };

            yield new CredentialHealthReport(
                key: 'workspace.bot_token',
                kit: $this->kit(),
                provider: 'slack',
                kind: CredentialKind::OAuthToken,
                tenantKey: $row['tenant'],
                source: CredentialSource::Db,
                status: $status,
                label: 'Slack workspace · bot token',
                lastSuccessAt: $row['last_success_at'],
                lastFailureAt: $category !== null ? $row['last_failure_at'] : null,
                lastFailureCategory: $row['last_failure_at'] !== null ? $category : null,
                revokedAt: $row['revoked_at'],
            );
        }
    }

    public function connectionCounts(): iterable
    {
        yield new ConnectionHealthCounts(
            $this->kit(),
            'personal_links',
            'slack',
            ['app.client_secret'],
            ['ok' => 3, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 1, 'unknown' => 0],
        );
    }
}
