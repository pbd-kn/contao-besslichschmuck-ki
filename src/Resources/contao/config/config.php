<?php

declare(strict_types=1);

use Pbdkn\ContaoBesslichschmuckKi\Backend\SchmuckanalyseBackend;

$GLOBALS['BE_MOD']['table_management']['schmuckanalyse_ki'] = [
    'callback' => SchmuckanalyseBackend::class,
];

$GLOBALS['BE_MOD']['table_management']['schmucksuche_ki'] = [
    'callback' => \Pbdkn\ContaoBesslichschmuckKi\Backend\SchmucksucheBackend::class,
];
