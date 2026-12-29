<?php

declare(strict_types=1);

use Contao\DataContainer;
use Contao\DC_Table;

/*
 * Identities at OpenID Providers (issuer and subject) linked to members (context "frontend", tl_member) or backend
 * users (context "backend", tl_user). The table is created by "contao:migrate". The backend module "OpenID Connect"
 * (user accounts) lists the links; deleting one unlinks the identity, the account stays.
 */
$GLOBALS['TL_DCA']['tl_oidcauthentication_identity'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notCopyable' => true,
        'backendSearchIgnore' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'context,issuer,subject' => 'unique',
                'context,user_id' => 'index',
            ],
        ],
    ],
    'list' => [
        'sorting' => [
            'mode' => DataContainer::MODE_SORTABLE,
            'fields' => ['last_login DESC'],
            'panelLayout' => 'search,filter,sort,limit',
            'defaultSearchField' => 'subject',
        ],
        'label' => [
            'fields' => ['user_id', 'context', 'provider', 'subject', 'last_login'],
            'showColumns' => true,
        ],
        'operations' => ['delete', 'show'],
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'tstamp' => [
            'flag' => DataContainer::SORT_DAY_DESC,
            'eval' => ['rgxp' => 'datim'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
        'context' => [
            'filter' => true,
            'sorting' => true,
            'reference' => &$GLOBALS['TL_LANG']['tl_oidcauthentication_identity']['contexts'],
            'sql' => "varchar(16) NOT NULL default ''",
        ],
        'provider' => [
            'filter' => true,
            'sorting' => true,
            'sql' => "varchar(64) NOT NULL default ''",
        ],
        'issuer' => [
            'filter' => true,
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'subject' => [
            'search' => true,
            'sql' => "varchar(255) NOT NULL default ''",
        ],
        'user_id' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        'last_login' => [
            'sorting' => true,
            'flag' => DataContainer::SORT_DAY_DESC,
            'eval' => ['rgxp' => 'datim'],
            'sql' => 'int(10) unsigned NOT NULL default 0',
        ],
    ],
];
