<?php

declare(strict_types=1);

namespace Nowo\CredentialHealthContract;

/**
 * What sort of credential a report describes.
 *
 * New cases are minor releases: consumers read stored values with tryFrom() and treat an unknown value as Other,
 * and never use an exhaustive match without a default arm.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
enum CredentialKind: string
{
    /** OAuth / OIDC application secret (Entra, Google, Slack app). */
    case ClientSecret = 'client_secret';

    /** Instance-held access, refresh or bot token. */
    case OAuthToken = 'oauth_token';

    /** Static API key, or an account SID + auth token. */
    case ApiKey = 'api_key';

    /** Inbound signing secret (Slack signing secret, HubSpot app secret). */
    case WebhookSecret = 'webhook_secret';

    /** VAPID private key, Apple .p8 key, JWT signing key. */
    case PrivateKey = 'private_key';

    /** Client certificate (Entra certificate credential, SAML SP). */
    case Certificate = 'certificate';

    /** Key id + secret pair (S3). */
    case AccessKeyPair = 'access_key_pair';

    /** SMTP / IMAP application password. */
    case Password = 'password';

    /** Anything else. */
    case Other = 'other';
}
