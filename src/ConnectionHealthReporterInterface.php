<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * Optional: a kit that owns per-person or per-organisation connection rows (MailKit delegated mailboxes, CrmKit
 * connections, personal ClickUp tokens) reports them as counts only, never one by one.
 *
 * Same rules as {@see CredentialHealthReporterInterface}: stateless, no outbound call, one grouped query per kind,
 * no personal data, no filtering by the current user. Hosts collect every service tagged {@see self::TAG}.
 *
 * Implement it in a separate class from the kit's {@see CredentialHealthReporterInterface}: both interfaces declare a
 * TAG constant, so PHP refuses a class that implements both.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface ConnectionHealthReporterInterface
{
    /** Container tag (kits register it for autoconfiguration in their extension). */
    public const TAG = 'nowo.connection_health_reporter';

    /**
     * @return iterable<ConnectionHealthCounts> one entry per connection kind; counts only
     */
    public function connectionCounts(): iterable;
}
