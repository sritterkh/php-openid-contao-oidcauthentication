<?php

declare(strict_types=1);

namespace Sritterkh\ContaoOidcAuthentication\Configuration;

/**
 * Members sign in to the website (frontend), users to the administration (backend).
 */
enum Context: string
{
    case Frontend = 'frontend';
    case Backend = 'backend';

    /** The table of the accounts. */
    public function table(): string
    {
        return $this === self::Frontend ? 'tl_member' : 'tl_user';
    }

    /** The prefix of the set of routes of the context (see config/routes.php). */
    public function routes(): string
    {
        return 'contao_oidcauthentication_' . $this->value;
    }
}
