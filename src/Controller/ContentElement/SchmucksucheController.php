<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Controller\ContentElement;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\FrontendTemplate;
use Contao\System;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmucksucheResultPresenter;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmucksucheConversation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;

#[AsContentElement('schmucksuche_ki', category: 'besslichschmuck', template: 'ce_schmucksuche_ki')]
final class SchmucksucheController extends AbstractContentElementController
{
    public function __construct(
        private readonly SchmucksucheConversation $conversation,
        private readonly SchmucksucheResultPresenter $presenter,
        private readonly RequestStack $requestStack,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $request = $this->requestStack->getMainRequest() ?? $request;
        if ($request->attributes->get('_scope') === 'backend') {
            return new Response('### KI-Schmuckartikelsuche ###');
        }

        $container = System::getContainer();
        $csrf = $container->get('contao.csrf.token_manager');
        $template->elementId = (int) $model->id;
        $template->formId = 'schmucksuche_ki_'.$model->id;
        $template->formAction = '/'.ltrim($request->getRequestUri(), '/');
        $template->requestToken = $csrf->getDefaultTokenValue();
        $template->query = '';
        $template->error = '';
        $template->resultHtml = '';

        if ($request->isMethod('POST') && $request->request->get('FORM_SUBMIT') === $template->formId) {
            $query = $request->request->getString('query');
            $template->query = $query;
            $token = $request->request->get('REQUEST_TOKEN');

            if (!is_string($token) || !$csrf->isTokenValid(new CsrfToken($container->getParameter('contao.csrf_token_name'), $token))) {
                $template->error = 'Das Formular ist abgelaufen. Bitte lade die Seite neu.';
            } else {
                try {
                    $result = $this->presenter->prepare($this->conversation->ask($request, 'frontend', $query, (string) $model->besslich_ki_model), $request);
                    $resultTemplate = new FrontendTemplate('be_schmucksuche_ki_results');
                    $resultTemplate->searchResult = $result;
                    $template->resultHtml = $resultTemplate->parse();
                } catch (\RuntimeException $exception) {
                    $template->error = $exception->getMessage();
                } catch (\Throwable) {
                    $template->error = 'Die Schmuckartikelsuche konnte nicht abgeschlossen werden.';
                }
            }
        }

        $context = new FrontendTemplate('schmucksuche_ki_context');
        $context->conversation = $this->conversation->state($request, 'frontend');
        $template->contextHtml = $context->parse();
        $template->remaining = $context->conversation['remaining'];

        $response = $template->getResponse();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
