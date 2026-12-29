<?php

declare(strict_types=1);

use Contao\DC_Table;

/*
 * Identities at OpenID Providers (issuer and subject) linked to members (context "frontend", tl_member) or backend
 * users (context "backend", tl_user). The table is created by "contao:migrate".
 */
$GLOBALS['TL_DCA']['tl_oidcauthentication_identity'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'context,issuer,subject' => 'unique',
                'context,user_id' => 'index',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'tstamp' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'context' => ['sql' => "varchar(16) NOT NULL default ''"],
        'provider' => ['sql' => "varchar(64) NOT NULL default ''"],
        'issuer' => ['sql' => "varchar(255) NOT NULL default ''"],
        'subject' => ['sql' => "varchar(255) NOT NULL default ''"],
        'user_id' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'last_login' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
    ],
];
