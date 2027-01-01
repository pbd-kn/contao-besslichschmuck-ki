<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Backend;

use Contao\BackendModule;
use Contao\BackendUser;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\System;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmuckanalyseService;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmuckartikelException;
use Pbdkn\ContaoBesslichschmuckKi\Service\SchmuckindexTransferService;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;

final class SchmuckanalyseBackend extends BackendModule
{
    protected $strTemplate = 'be_schmuckanalyse_ki';

    private const MODES = [
        'pending_stale' => ['pending', 'stale', 'failed'],
        'pending' => ['pending'],
        'stale' => ['stale'],
        'failed' => ['failed'],
    ];

    protected function compile(): void
    {
        if (!BackendUser::getInstance()->isAdmin) {
            throw new AccessDeniedException('KI-Schmuckanalyse is available to administrators only.');
        }

        $container = System::getContainer();
        $analysis = $container->get(SchmuckanalyseService::class);
        $request = $container->get('request_stack')->getCurrentRequest();
        $csrf = $container->get('contao.csrf.token_manager');
        $this->Template->message = '';
        $this->Template->error = '';
        $this->Template->transferReport = null;

        if ($request->isMethod('POST') && $request->request->get('FORM_SUBMIT') === 'schmuckanalyse_ki') {
            $token = $request->request->get('REQUEST_TOKEN');
            if (!is_string($token) || !$csrf->isTokenValid(new CsrfToken($container->getParameter('contao.csrf_token_name'), $token))) {
                throw new AccessDeniedException('Invalid request token.');
            }

            if ($request->request->has('transferAction')) {
                $this->processTransfer($request, $container->get(SchmuckindexTransferService::class));
            } elseif ($request->request->has('batchAction')) {
                $this->processBatch($request, $analysis);
            } else {
                $contentId = filter_var($request->request->get('contentId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($contentId !== false) {
                    try {
                        $analysis->analyze($contentId);
                        $this->Template->message = 'Analyse für Artikel '.$contentId.' gespeichert.';
                    } catch (\RuntimeException $exception) {
                        $this->Template->error = $exception->getMessage();
                    }
                }
            }
        }

        $rows = $analysis->visibleArticles();
        $counts = array_fill_keys(['pending', 'stale', 'complete', 'failed'], 0);
        foreach ($rows as &$row) {
            $row['status'] = $analysis->statusForRow($row);
            if (isset($counts[$row['status']])) {
                ++$counts[$row['status']];
            }
        }
        unset($row);
        $listStatus = $request->query->get('listStatus', 'all');
        if ($listStatus !== 'all' && !array_key_exists($listStatus, $counts)) {
            $listStatus = 'all';
        }
        $search = trim((string) $request->query->get('articleSearch', ''));
        $router = $container->get('router');
        $token = $csrf->getDefaultTokenValue();
        $filteredRows = [];
        foreach ($rows as $row) {
            if ($listStatus !== 'all' && $row['status'] !== $listStatus) {
                continue;
            }
            $searchable = implode(' ', [$row['id'], $row['articleId'], $row['schmuckartikelname'], $row['articleAlias']]);
            if ($search !== '' && mb_stripos($searchable, $search) === false) {
                continue;
            }
            $row['editUrl'] = $router->generate('contao_backend', [
                'do' => 'article',
                'table' => 'tl_content',
                'act' => 'edit',
                'id' => $row['id'],
                'rt' => $token,
            ]);
            $filteredRows[] = $row;
        }

        $this->Template->rows = $filteredRows;
        $this->Template->totalRows = count($rows);
        $this->Template->counts = $counts;
        $this->Template->listStatus = $listStatus;
        $this->Template->articleSearch = $search;
        $this->Template->listUrl = $router->generate('contao_backend', ['do' => 'schmuckanalyse_ki']);
        $this->Template->errorUrl = $router->generate('contao_backend', ['do' => 'schmuckanalyse_ki', 'listStatus' => 'failed']);
        $this->Template->token = $token;
    }

    private function processTransfer(Request $request, SchmuckindexTransferService $transfer): void
    {
        $download = null;
        try {
            $action = $request->request->get('transferAction');
            if ($action === 'export') {
                $download = new Response($transfer->export(), 200, [
                    'Content-Type' => 'application/json; charset=utf-8',
                    'Content-Disposition' => 'attachment; filename="schmuckindex-'.date('Y-m-d').'.json"',
                    'Cache-Control' => 'private, no-store',
                ]);
            } elseif ($action === 'import') {
                $file = $request->files->get('kiIndexFile');
                if (!$file instanceof UploadedFile || !$file->isValid()) {
                    throw new \RuntimeException('Bitte eine gültige KI-Indexdatei auswählen.');
                }
                if ($file->getSize() > SchmuckindexTransferService::MAX_FILE_SIZE) {
                    throw new \RuntimeException('Die Indexdatei ist größer als 10 MB.');
                }
                $json = file_get_contents($file->getPathname());
                if ($json === false) {
                    throw new \RuntimeException('Die Indexdatei kann nicht gelesen werden.');
                }
                $this->Template->transferReport = $transfer->import($json);
            } else {
                throw new \RuntimeException('Ungültige Transferaktion.');
            }
        } catch (\RuntimeException $exception) {
            $this->Template->error = $exception->getMessage();
        } catch (\Throwable) {
            $this->Template->error = 'Der KI-Index konnte nicht übertragen werden.';
        }

        if ($download !== null) {
            throw new ResponseException($download);
        }
    }

    private function processBatch(Request $request, SchmuckanalyseService $analysis): never
    {
        $mode = $request->request->get('mode');
        $statuses = self::MODES[$mode] ?? null;
        if ($statuses === null) {
            $this->json(['error' => 'Ungültige Auswahl.'], 400);
        }

        if ($request->request->get('batchAction') === 'prepare') {
            $limit = filter_var($request->request->get('limit'), FILTER_VALIDATE_INT);
            if (!in_array($limit, [5, 10, 20, 50], true)) {
                $this->json(['error' => 'Ungültige Blockgröße.'], 400);
            }

            $automatic = $request->request->get('automatic') === '1';
            $items = [];
            foreach ($analysis->visibleArticles() as $row) {
                if (in_array($analysis->statusForRow($row), $statuses, true)) {
                    $items[] = ['id' => (int) $row['id'], 'name' => $row['schmuckartikelname']];
                }
                if (!$automatic && count($items) >= $limit) {
                    break;
                }
            }
            $this->json(['items' => $items]);
        }

        if ($request->request->get('batchAction') !== 'analyze') {
            $this->json(['error' => 'Ungültige Aktion.'], 400);
        }

        $contentId = filter_var($request->request->get('contentId'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($contentId === false) {
            $this->json(['error' => 'Ungültige Artikel-ID.'], 400);
        }

        $row = $analysis->visibleArticles($contentId)[0] ?? null;
        if (!$row || !in_array($analysis->statusForRow($row), $statuses, true)) {
            $this->json(['status' => 'skipped']);
        }

        try {
            $analysis->analyze($contentId);
        } catch (SchmuckartikelException $exception) {
            $this->json(['status' => 'failed', 'error' => $exception->getMessage(), 'continue' => true]);
        } catch (\RuntimeException $exception) {
            $this->json(['status' => 'failed', 'error' => $exception->getMessage(), 'continue' => false]);
        }

        $this->json(['status' => 'complete']);
    }

    private function json(array $data, int $status = 200): never
    {
        throw new ResponseException(new JsonResponse($data, $status));
    }
}
