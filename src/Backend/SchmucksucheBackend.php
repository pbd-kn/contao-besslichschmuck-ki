<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Backend;

use Contao\BackendModule;
use Contao\BackendTemplate;
use Contao\BackendUser;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\System;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmucksucheConversation;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmucksucheResultPresenter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Csrf\CsrfToken;

final class SchmucksucheBackend extends BackendModule
{
    protected $strTemplate = 'be_schmucksuche_ki';

    protected function compile(): void
    {
        if (!BackendUser::getInstance()->isAdmin) {
            throw new AccessDeniedException('KI-Schmuckartikelsuche is available to administrators only.');
        }

        $container = System::getContainer();
        $request = $container->get('request_stack')->getCurrentRequest();
        $csrf = $container->get('contao.csrf.token_manager');
        $this->Template->token = $csrf->getDefaultTokenValue();
        $this->Template->query = '';
        $this->Template->error = '';
        $this->Template->resultHtml = '';

        $conversation = $container->get(SchmucksucheConversation::class);
        $context = new BackendTemplate('schmucksuche_ki_context');
        $context->conversation = $conversation->state($request, 'backend');
        $this->Template->contextHtml = $context->parse();
        $this->Template->remaining = $context->conversation['remaining'];

        if (!$request->isMethod('POST') || $request->request->get('FORM_SUBMIT') !== 'schmucksuche_ki') {
            return;
        }

        $token = $request->request->get('REQUEST_TOKEN');
        if (!is_string($token) || !$csrf->isTokenValid(new CsrfToken($container->getParameter('contao.csrf_token_name'), $token))) {
            throw new AccessDeniedException('Invalid request token.');
        }
        $query = $request->request->getString('query');
        $this->Template->query = $query;

        try {
            $result = $conversation->ask($request, 'backend', $query);
            $result = $container->get(SchmucksucheResultPresenter::class)->prepare($result, $request);
            $resultsTemplate = new BackendTemplate('be_schmucksuche_ki_results');
            $resultsTemplate->searchResult = $result;
            $this->Template->resultHtml = $resultsTemplate->parse();
        } catch (\RuntimeException $exception) {
            $this->Template->error = $exception->getMessage();
        } catch (\Throwable) {
            $this->Template->error = 'Die Schmuckartikelsuche konnte nicht abgeschlossen werden.';
        }

        $context->conversation = $conversation->state($request, 'backend');
        $this->Template->contextHtml = $context->parse();
        $this->Template->remaining = $context->conversation['remaining'];

        if ($request->request->get('searchAction') === 'ajax') {
            throw new ResponseException(new JsonResponse([
                'html' => $this->Template->resultHtml,
                'contextHtml' => $this->Template->contextHtml,
                'error' => $this->Template->error,
            ]));
        }
    }
}
