<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

use DateTimeImmutable;
use Nowo\CredentialHealthContract\Internal\Guard;
use SensitiveParameter;

use function count;
use function is_int;
use function is_string;
use function preg_match;

/**
 * What one kit knows about one third-party credential at the time of the call.
 *
 * Every date is normalised to UTC with second precision. A report contains no secret value (not even a fragment, a
 * hash or a length), no provider error body or message, no host or URL and no personal data, so it is safe to log at
 * info level and to put in an alert e-mail as it is.
 *
 * The constructor refuses a report that breaks a rule with InvalidCredentialHealthReport (fixed message, the value is
 * never echoed back).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class CredentialHealthReport
{
    /** key, kit and provider; also manage route parameter names. */
    public const KEY_PATTERN = '/^[a-z0-9][a-z0-9_.:-]{0,63}$/';

    /** lastFailureCode: a provider machine code, never a message. */
    public const CODE_PATTERN = '/^[A-Za-z0-9_.:-]{1,64}$/';

    /** lastFailureStatusClass: same format as Beacon's CallBucket and HttpLog (`4xx`, `5xx`, `none` = no answer). */
    public const STATUS_CLASS_PATTERN = '/^([1-5]xx|none)$/';

    /** tenantKey: 1 to 64 printable ASCII characters (= HttpLog tenant_key column). */
    public const TENANT_KEY_PATTERN = '/^[\x20-\x7E]{1,64}$/';

    public const TENANT_KEY_MAX = 64;

    /** Label length in characters (UTF-8 code points). */
    public const LABEL_MAX = 120;

    /** manageRoute: a route name, never a URL or a path. */
    public const ROUTE_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.:-]{0,127}$/';

    /** Maximum number of manage route parameters. */
    public const ROUTE_PARAMETERS_MAX = 16;

    /** Maximum length in bytes of a string manage route parameter value. */
    public const ROUTE_PARAMETER_VALUE_MAX = 128;

    /**
     * Best-effort guard (not a secret scanner) on labels, keys, failure codes, tenant keys and route parameter values:
     * well-known secret prefixes (Slack `xox?-` tokens, PEM blocks, AWS access key ids, `sk_live_`, GitHub `ghp_`
     * tokens, JWTs). Hosts and domain names are not detected.
     */
    public const SECRET_PREFIX_PATTERN = '/xox[a-z]-|-----BEGIN|\b(AKIA|ASIA)[0-9A-Z]{16}\b|\bsk_(live|test)_|\bgh[pousr]_[A-Za-z0-9]|\beyJ[A-Za-z0-9_-]{8,}/';

    /**
     * Best-effort guard on labels, keys, failure codes and route parameter values (not tenant keys, where UUIDs are
     * legitimate): a run of this many or more token characters ([A-Za-z0-9+/=_-]) that contains a digit is refused as
     * secret-shaped. It also refuses a full GUID: only the last 4 characters of an instance-registered
     * client id may appear in a label.
     */
    public const SECRET_RUN_MIN = 24;

    public string $key;
    public string $kit;
    public string $provider;
    public ?string $tenantKey;
    public string $label;
    public ?DateTimeImmutable $expiresAt;
    public ?DateTimeImmutable $lastSuccessAt;
    public ?DateTimeImmutable $lastFailureAt;
    public ?DateTimeImmutable $revokedAt;

    /** @var array<string, int|string> */
    public array $manageRouteParameters;

    /**
     * @param string $key stable, kit-scoped credential id (`app.client_secret`, `workspace.bot_token`); never derived
     *                    from the secret; survives a rotation of the value
     * @param string $kit kit id ({@see CredentialHealthReporterInterface::kit()})
     * @param string $provider vendor id (`slack`, `microsoft`, `google`, `hubspot`, `zoho`, `clickup`, `twilio`, ...)
     * @param CredentialKind $kind what sort of credential it is
     * @param string|null $tenantKey opaque tenant key as the host gave it to the kit (owner scope); null = instance
     *                               credential. Never a name
     * @param CredentialSource $source where the value currently comes from
     * @param CredentialStatus $status the kit's own verdict (the host may recompute it from the raw fields)
     * @param string $label redacted human label (`Slack app A0123 · client secret`): words separated by spaces, built
     *                      from constants and public, non-personal ids, never from keys. No secret, no e-mail (`@`,
     *                      `＠`, `﹫` refused), no URL (`//` refused). The last 4 characters
     *                      of a client id only for an app registered by the instance itself, never a tenant's own app
     * @param DateTimeImmutable|null $expiresAt when the value stops working and a person must renew it; null = unknown
     *                                          or never. Not set for short-lived tokens the kit refreshes itself
     * @param ExpirySource|null $expirySource required if and only if $expiresAt is set
     * @param DateTimeImmutable|null $lastSuccessAt last call that proved the credential works
     * @param DateTimeImmutable|null $lastFailureAt last call that failed because of the credential (or transport)
     * @param FailureCategory|null $lastFailureCategory required if and only if $lastFailureAt is set
     * @param string|null $lastFailureStatusClass `4xx`, `5xx`, `none` (no answer); null when not HTTP. Requires
     *                                            $lastFailureAt
     * @param string|null $lastFailureCode provider machine code (`invalid_auth`, `invalid_grant`, `AADSTS7000222`) from
     *                                     the kit's allow-list, never a message. Requires $lastFailureAt
     * @param DateTimeImmutable|null $revokedAt when the provider or a person withdrew it; requires status Revoked
     * @param string|null $manageRoute host route name of the page where a person fixes it (kit default,
     *                                 host-overridable); never a URL
     * @param array<string, int|string> $manageRouteParameters scalar route parameters (no secret, no person id); names
     *                                                         match KEY_PATTERN and are not integers
     *
     * @throws InvalidCredentialHealthReport when a rule is broken
     */
    public function __construct(
        #[SensitiveParameter]
        string $key,
        string $kit,
        string $provider,
        public CredentialKind $kind,
        #[SensitiveParameter]
        ?string $tenantKey,
        public CredentialSource $source,
        public CredentialStatus $status,
        #[SensitiveParameter]
        string $label,
        ?DateTimeImmutable $expiresAt = null,
        public ?ExpirySource $expirySource = null,
        ?DateTimeImmutable $lastSuccessAt = null,
        ?DateTimeImmutable $lastFailureAt = null,
        public ?FailureCategory $lastFailureCategory = null,
        public ?string $lastFailureStatusClass = null,
        #[SensitiveParameter]
        public ?string $lastFailureCode = null,
        ?DateTimeImmutable $revokedAt = null,
        public ?string $manageRoute = null,
        #[SensitiveParameter]
        array $manageRouteParameters = [],
    ) {
        $this->key       = Guard::key($key, 'The key must match CredentialHealthReport::KEY_PATTERN and must not look like a secret.');
        $this->kit       = Guard::id($kit, 'The kit must match CredentialHealthReport::KEY_PATTERN.');
        $this->provider  = Guard::id($provider, 'The provider must match CredentialHealthReport::KEY_PATTERN.');
        $this->tenantKey = Guard::tenantKey($tenantKey);
        $this->label     = Guard::label($label);

        if ((!$expiresAt instanceof DateTimeImmutable) !== (!$expirySource instanceof ExpirySource)) {
            throw new InvalidCredentialHealthReport('expiresAt and expirySource must be given together.');
        }
        if ((!$lastFailureAt instanceof DateTimeImmutable) !== (!$lastFailureCategory instanceof FailureCategory)) {
            throw new InvalidCredentialHealthReport('lastFailureAt and lastFailureCategory must be given together.');
        }
        if ($lastFailureStatusClass !== null) {
            if (!$lastFailureAt instanceof DateTimeImmutable) {
                throw new InvalidCredentialHealthReport('lastFailureStatusClass requires lastFailureAt.');
            }
            if (preg_match(self::STATUS_CLASS_PATTERN, $lastFailureStatusClass) !== 1) {
                throw new InvalidCredentialHealthReport('lastFailureStatusClass must be 1xx to 5xx or none.');
            }
        }
        if ($lastFailureCode !== null && !$lastFailureAt instanceof DateTimeImmutable) {
            throw new InvalidCredentialHealthReport('lastFailureCode requires lastFailureAt.');
        }
        Guard::code($lastFailureCode);

        if ($revokedAt instanceof DateTimeImmutable && $status !== CredentialStatus::Revoked) {
            throw new InvalidCredentialHealthReport('A report with revokedAt must have status revoked.');
        }
        if ($source === CredentialSource::None) {
            if ($status !== CredentialStatus::Unknown) {
                throw new InvalidCredentialHealthReport('A report with source none must have status unknown.');
            }
            if ($expiresAt instanceof DateTimeImmutable || $lastSuccessAt instanceof DateTimeImmutable || $lastFailureAt instanceof DateTimeImmutable) {
                throw new InvalidCredentialHealthReport('A report with source none carries no expiry or outcome date.');
            }
        }

        if ($manageRoute !== null && preg_match(self::ROUTE_PATTERN, $manageRoute) !== 1) {
            throw new InvalidCredentialHealthReport('manageRoute must be a route name matching CredentialHealthReport::ROUTE_PATTERN.');
        }
        if ($manageRoute === null && $manageRouteParameters !== []) {
            throw new InvalidCredentialHealthReport('manageRouteParameters require manageRoute.');
        }
        if (count($manageRouteParameters) > self::ROUTE_PARAMETERS_MAX) {
            throw new InvalidCredentialHealthReport('At most 16 manage route parameters are allowed.');
        }
        $parameters = [];
        foreach ($manageRouteParameters as $name => $value) {
            $name = (string) $name; // a PHP array turns an integer-like name into an int key
            if (preg_match('/^(0|[1-9][0-9]*)$/', $name) === 1) {
                throw new InvalidCredentialHealthReport('A manage route parameter name must match CredentialHealthReport::KEY_PATTERN and not be an integer.');
            }
            $name = Guard::id($name, 'A manage route parameter name must match CredentialHealthReport::KEY_PATTERN and not be an integer.');
            if (is_string($value)) {
                $parameters[$name] = Guard::routeParameterValue($value);
            } elseif (is_int($value)) {
                $parameters[$name] = $value;
            } else {
                throw new InvalidCredentialHealthReport('A manage route parameter value must be a string or an int.');
            }
        }
        $this->manageRouteParameters = $parameters;

        $this->expiresAt     = Guard::utc($expiresAt);
        $this->lastSuccessAt = Guard::utc($lastSuccessAt);
        $this->lastFailureAt = Guard::utc($lastFailureAt);
        $this->revokedAt     = Guard::utc($revokedAt);
    }

    /**
     * `kit|key|tenantKey` (tenantKey empty for an instance credential): the identity hosts store state under.
     * kit and key never contain `|`, so the identity splits unambiguously on its first two `|`.
     */
    public function identity(): string
    {
        return self::identityOf($this->kit, $this->key, $this->tenantKey);
    }

    /**
     * Whether the last known outcome is a failure: there is a failure and no success, or the failure is at least as
     * recent as the last success. At equal timestamps (second precision) the failure wins, so a flapping credential
     * never reads as healthy.
     */
    public function lastOutcomeFailed(): bool
    {
        if (!$this->lastFailureAt instanceof DateTimeImmutable) {
            return false;
        }

        return !$this->lastSuccessAt instanceof DateTimeImmutable || $this->lastFailureAt >= $this->lastSuccessAt;
    }

    /**
     * The identity of a credential from its parts, as {@see self::identity()} and
     * {@see CredentialRevokedEvent::identity()} build it.
     */
    public static function identityOf(string $kit, string $key, ?string $tenantKey): string
    {
        return $kit . '|' . $key . '|' . ($tenantKey ?? '');
    }
}
