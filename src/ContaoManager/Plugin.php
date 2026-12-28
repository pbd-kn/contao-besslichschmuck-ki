<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\ContaoManager;

use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Pbdkn\ContaoBesslichschmuck\ContaoBesslichschmuckBundle;
use Pbdkn\ContaoBesslichschmuckKi\ContaoBesslichschmuckKiBundle;

class Plugin implements BundlePluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(ContaoBesslichschmuckKiBundle::class)
                ->setLoadAfter([ContaoCoreBundle::class, ContaoBesslichschmuckBundle::class]),
        ];
    }
}
