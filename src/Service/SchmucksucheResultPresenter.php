<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Service;

use Contao\PageModel;
use Contao\CoreBundle\Routing\ContentUrlGenerator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SchmucksucheResultPresenter
{
    public function __construct(private readonly ContentUrlGenerator $urlGenerator)
    {
    }

    public function prepare(array $result, Request $request): array
    {
        $page = PageModel::findOneBy('alias', 'detail-schmuckartikel');
        $detailUrl = $page && $page->published
            ? $this->urlGenerator->generate($page, [], UrlGeneratorInterface::ABSOLUTE_URL)
            : null;

        foreach ($result['results'] as &$article) {
            $article['openInNewTab'] = $request->attributes->get('_scope') === 'backend';
            $article['imageUrl'] = $article['path'] ? rtrim($request->getBasePath(), '/').'/'.implode('/', array_map('rawurlencode', explode('/', $article['path']))) : null;
            $article['detailUrl'] = $detailUrl && ($article['hasArticleName'] ?? true)
                ? $detailUrl.(str_contains($detailUrl, '?') ? '&' : '?').http_build_query(['name' => $article['name'], 'page' => 'full'], '', '&', PHP_QUERY_RFC3986)
                : null;
        }
        unset($article);

        return $result;
    }
}
