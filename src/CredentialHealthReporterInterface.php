<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * A kit tells its host what it knows about the third-party credentials it uses: one report per credential (an app's
 * client secret, a bot token, a signing secret, an API key), never per person.
 *
 * Contract (every implementation):
 * - stateless: every call reads the kit's own stores; nothing memoised in properties (FrankenPHP worker mode, kernel
 *   reset off);
 * - NO outbound call: the data come from the kit's own last calls and stored state (a probe is the host's business,
 *   through the kit's normal services);
 * - bounded cost: a small constant number of queries per call (target one), never one query per tenant or row;
 *   stream with a generator when there can be many tenant rows;
 * - never a secret, a fragment of one, a host, a URL, a person's identifier or a provider message in any field;
 * - never filters by the current user or request: the host filters by permission and tenant;
 * - must not throw for a broken credential (that is a report); may throw only when its own storage is down.
 *
 * Kits persisting the outcome of their calls throttle only same-outcome writes (at most once a minute per
 * credential); an outcome change (success to failure, failure to success) is written immediately, so a fresh failure
 * or a recovery is never hidden.
 *
 * Hosts collect every service tagged {@see self::TAG}.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
interface CredentialHealthReporterInterface
{
    /** Container tag (kits register it for autoconfiguration in their extension; this package has no DI code). */
    public const TAG = 'nowo.credential_health_reporter';

    /**
     * Stable kit id, kebab-case, e.g. `slack-kit`, `auth-kit`; equals every report's {@see CredentialHealthReport::$kit}.
     */
    public function kit(): string;

    /**
     * Every credential the kit holds, configured or not (a known-but-missing credential is reported with source
     * `none` and status `unknown`, so the host can show "not set up").
     *
     * @return iterable<CredentialHealthReport> a generator is fine; (kit, key, tenantKey) is unique per call
     */
    public function report(): iterable;
}
