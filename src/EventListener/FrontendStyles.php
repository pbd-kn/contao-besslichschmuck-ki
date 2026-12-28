<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\EventListener;

final class FrontendStyles
{
    public function onGeneratePage(): void
    {
        $GLOBALS['TL_CSS']['besslichschmuck-ki'] = 'bundles/contaobesslichschmuckki/css/fe/ki.css';
    }
}
