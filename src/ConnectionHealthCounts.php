<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

use Nowo\CredentialHealthContract\Internal\Guard;

use function array_key_exists;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function preg_match;

/**
 * Counts of one kind of per-person or per-organisation connection a kit owns (`delegated_mailboxes`), grouped by
 * status, in total and per tenant. Counts only: no person, mailbox or account appears.
 *
 * Shape of a tally ($totals and every $perTenant entry): every {@see CredentialStatus} value is a key, each an int
 * >= 0, no other key; the keys are stored in the enum's case order. Kits fold Warning into Ok (warning is normally
 * 0); hosts count ok + warning as healthy.
 *
 * credentialKeys is a list of distinct keys. perTenant may be any array keyed by tenant key (a list would mean tenant
 * keys "0", "1", ...); each key follows the tenant key rules of {@see CredentialHealthReport}.
 *
 * Note: PHP turns a numeric-string array key into an int, so a numeric tenant key comes back as an int key of
 * $perTenant; cast it with (string).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class ConnectionHealthCounts
{
    /** kind: stable snake_case. */
    public const KIND_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    public string $kit;
    public string $kind;
    public string $provider;

    /** @var list<string> */
    public array $credentialKeys;

    /** @var array<string, int> */
    public array $totals;

    /** @var array<array-key, array<string, int>> tenantKey (int when numeric, PHP array semantics) => tally */
    public array $perTenant;

    /**
     * @param string $kit kit id ({@see CredentialHealthReporterInterface::kit()})
     * @param string $kind stable snake_case kind (`delegated_mailboxes`)
     * @param string $provider vendor id
     * @param list<string> $credentialKeys keys of the kit's reports these connections depend on (the app)
     * @param array<string, int> $totals CredentialStatus value => count (every case present)
     * @param array<array-key, array<string, int>> $perTenant tenantKey => same shape; empty when not tenant-scoped
     *
     * @throws InvalidCredentialHealthReport when a rule is broken
     */
    public function __construct(
        string $kit,
        string $kind,
        string $provider,
        array $credentialKeys,
        array $totals,
        array $perTenant = [],
    ) {
        $this->kit = Guard::id($kit, 'The kit must match CredentialHealthReport::KEY_PATTERN.');
        if (preg_match(self::KIND_PATTERN, $kind) !== 1) {
            throw new InvalidCredentialHealthReport('The connection kind must match ConnectionHealthCounts::KIND_PATTERN.');
        }
        $this->kind     = $kind;
        $this->provider = Guard::id($provider, 'The provider must match CredentialHealthReport::KEY_PATTERN.');

        $this->credentialKeys = self::keyList($credentialKeys);

        $this->totals = self::tally($totals);

        $tenants = [];
        foreach ($perTenant as $tenantKey => $tally) {
            /* @var mixed $tally */
            Guard::tenantKey((string) $tenantKey);
            $tenants[(string) $tenantKey] = self::tally($tally);
        }
        $this->perTenant = $tenants;
    }

    /**
     * The total count for one status.
     */
    public function count(CredentialStatus $status): int
    {
        return $this->totals[$status->value];
    }

    /**
     * @param array<mixed> $keys
     *
     * @throws InvalidCredentialHealthReport
     *
     * @return list<string>
     */
    private static function keyList(array $keys): array
    {
        if (!array_is_list($keys)) {
            throw new InvalidCredentialHealthReport('credentialKeys must be a list.');
        }
        $list = [];
        foreach ($keys as $key) {
            if (!is_string($key)) {
                throw new InvalidCredentialHealthReport('A credential key must match CredentialHealthReport::KEY_PATTERN.');
            }
            if (in_array($key, $list, true)) {
                throw new InvalidCredentialHealthReport('credentialKeys must not contain duplicates.');
            }
            $list[] = Guard::key($key, 'A credential key must match CredentialHealthReport::KEY_PATTERN.');
        }

        return $list;
    }

    /**
     * @throws InvalidCredentialHealthReport
     *
     * @return array<string, int>
     */
    private static function tally(mixed $tally): array
    {
        $cases = CredentialStatus::cases();
        if (!is_array($tally) || count($tally) !== count($cases)) {
            throw new InvalidCredentialHealthReport('A tally must have exactly one int >= 0 per CredentialStatus value.');
        }
        $normalised = [];
        foreach ($cases as $case) {
            if (!array_key_exists($case->value, $tally) || !is_int($tally[$case->value]) || $tally[$case->value] < 0) {
                throw new InvalidCredentialHealthReport('A tally must have exactly one int >= 0 per CredentialStatus value.');
            }
            $normalised[$case->value] = $tally[$case->value];
        }

        return $normalised;
    }
}
