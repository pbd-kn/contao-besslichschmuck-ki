<?php

declare(strict_types=1);

use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_schmuckartikel_ki'] = [
    'config' => [
        'dataContainer' => DC_Table::class,
        'closed' => true,
        'notEditable' => true,
        'notDeletable' => true,
        'notCopyable' => true,
        'sql' => [
            'keys' => [
                'id' => 'primary',
                'contentId' => 'unique',
            ],
        ],
    ],
    'fields' => [
        'id' => ['sql' => 'int(10) unsigned NOT NULL auto_increment'],
        'tstamp' => ['sql' => "int(10) unsigned NOT NULL default 0"],
        'contentId' => ['sql' => "int(10) unsigned NOT NULL default 0"],
        'descriptionHash' => ['sql' => "varchar(64) NOT NULL default ''"],
        'imageHash' => ['sql' => "varchar(64) NOT NULL default ''"],
        'status' => ['sql' => "varchar(16) NOT NULL default 'pending'"],
        'model' => ['sql' => "varchar(128) NOT NULL default ''"],
        'analyzedAt' => ['sql' => "int(10) unsigned NOT NULL default 0"],
        'properties' => ['sql' => 'mediumtext NULL'],
        'imageDescription' => ['sql' => 'mediumtext NULL'],
        'errorMessage' => ['sql' => 'text NULL'],
    ],
];
