<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\EventListener;

use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;

#[AsHook('generatePage')]
final class FrontendStyles
{
    public function __invoke(): void
    {
        $GLOBALS['TL_CSS']['besslichschmuck-ki'] = 'bundles/contaobesslichschmuckki/css/fe/ki.css';
    }
}
