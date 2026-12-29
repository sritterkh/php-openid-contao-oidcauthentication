<?php

declare(strict_types=1);

// Backend module "OpenID Connect" below "User accounts": the identities linked to members and backend users.
$GLOBALS['BE_MOD']['accounts']['oidcauthentication'] = [
    'tables' => ['tl_oidcauthentication_identity'],
];
