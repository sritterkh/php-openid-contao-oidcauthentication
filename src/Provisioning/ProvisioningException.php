<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Provisioning;

use RuntimeException;

/**
 * The login was valid, but the account may not be used. The message is meant for logs; {@see userMessage()} for the
 * user.
 */
final class ProvisioningException extends RuntimeException
{
    public const string ACCESS_DENIED = 'access_denied';
    public const string NOT_ENABLED = 'not_enabled';
    public const string NOT_LINKED = 'not_linked';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            self::ACCESS_DENIED => 'Your account at the login provider does not have access.',
            self::NOT_LINKED => 'Your account at the login provider is not linked to an account here.',
            default => 'Signing in with this login provider is not possible here.',
        };
    }
}
