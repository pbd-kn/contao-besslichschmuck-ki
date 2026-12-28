<?php

declare(strict_types=1);

use Pbdkn\ContaoBesslichschmuckKi\Backend\SchmuckanalyseBackend;
use Pbdkn\ContaoBesslichschmuckKi\EventListener\FrontendStyles;

$GLOBALS['BE_MOD']['table_management']['schmuckanalyse_ki'] = [
    'callback' => SchmuckanalyseBackend::class,
    'stylesheet' => 'bundles/contaobesslichschmuckki/css/be/ki.css',
];

$GLOBALS['BE_MOD']['table_management']['schmucksuche_ki'] = [
    'callback' => \Pbdkn\ContaoBesslichschmuckKi\Backend\SchmucksucheBackend::class,
    'stylesheet' => 'bundles/contaobesslichschmuckki/css/be/ki.css',
];

$GLOBALS['TL_HOOKS']['generatePage'][] = [FrontendStyles::class, 'onGeneratePage'];
