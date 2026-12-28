<?php

declare(strict_types=1);

use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_schmucksuche_ki_limit'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notDeletable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'visitorKey' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'visitorKey' => ['sql' => "varchar(64) NOT NULL default ''"],
        'cycle' => ['sql' => "varchar(32) NOT NULL default ''"],
        'usedQuestions' => ['sql' => "int(10) unsigned NOT NULL default 0"],
        'lastAskedAt' => ['sql' => "int(10) unsigned NOT NULL default 0"],
        'blockedUntil' => ['sql' => "int(10) unsigned NOT NULL default 0"],
    ],
];
