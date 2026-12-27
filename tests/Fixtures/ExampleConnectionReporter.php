<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract\Tests\Fixtures;

use Nowo\CredentialHealthContract\ConnectionHealthCounts;
use Nowo\CredentialHealthContract\ConnectionHealthReporterInterface;

/**
 * A kit-side connection reporter. It is a separate class from the credential reporter: both interfaces declare TAG,
 * so one class cannot implement both.
 */
final readonly class ExampleConnectionReporter implements ConnectionHealthReporterInterface
{
    public function connectionCounts(): iterable
    {
        yield new ConnectionHealthCounts(
            'example-kit',
            'personal_links',
            'slack',
            ['app.client_secret'],
            ['ok' => 3, 'warning' => 0, 'expired' => 0, 'failing' => 0, 'revoked' => 1, 'unknown' => 0],
        );
    }
}
