<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class SchmuckindexTransferService
{
    public const MAX_FILE_SIZE = 10 * 1024 * 1024;

    private const FORMAT = 'contao-besslichschmuck-ki-index';
    private const VERSION = 2;

    public function __construct(
        private readonly Connection $connection,
        private readonly SchmuckanalyseService $analysis,
    ) {
    }

    public function export(): string
    {
        $articles = [];
        foreach ($this->analysis->visibleArticles() as $row) {
            if ($this->analysis->statusForRow($row) !== 'complete') {
                continue;
            }

            $articles[] = $this->validateArticle([
                'name' => (string) $row['schmuckartikelname'],
                'descriptionHash' => $row['descriptionHash'],
                'imageHash' => $row['imageHash'],
                'model' => $row['model'],
                'analyzedAt' => (int) $row['analyzedAt'],
                'properties' => json_decode((string) $row['properties'], true),
            ]);
        }

        return json_encode([
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exportedAt' => gmdate(DATE_ATOM),
            'articles' => $articles,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function import(string $json): array
    {
        if (strlen($json) > self::MAX_FILE_SIZE) {
            throw new \RuntimeException('Die Indexdatei ist größer als 10 MB.');
        }

        try {
            $document = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('Ungültige JSON-Datei.');
        }
        if (!is_array($document)
            || ($document['format'] ?? null) !== self::FORMAT
            || ($document['version'] ?? null) !== self::VERSION
            || !is_array($document['articles'] ?? null)
            || !array_is_list($document['articles'])) {
            throw new \RuntimeException('Die Datei ist kein unterstützter KI-Index.');
        }

        // Validate the entire document before any database writes.
        $articles = [];
        $sourceCounts = [];
        foreach ($document['articles'] as $entry) {
            $article = $this->validateArticle($entry);
            $articles[] = $article;
            $key = self::fingerprintKey($article);
            $sourceCounts[$key] = ($sourceCounts[$key] ?? 0) + 1;
        }

        $targets = [];
        foreach ($this->analysis->visibleArticles() as $row) {
            $targets[self::articleKey((string) $row['schmuckartikelname'])][] = (int) $row['id'];
        }

        return $this->connection->transactional(function () use ($articles, $sourceCounts, $targets): array {
            $counts = array_fill_keys(['imported', 'existing', 'missing', 'ambiguous', 'changed', 'conflict'], 0);
            $details = [];
            foreach ($articles as $article) {
                $key = self::articleKey($article['name']);
                $ids = $targets[$key] ?? [];
                if ($sourceCounts[self::fingerprintKey($article)] > 1) {
                    $status = 'ambiguous';
                } elseif (!$ids) {
                    $status = 'missing';
                } elseif (count($ids) === 1) {
                    $status = $this->importArticle($ids[0], $article);
                } else {
                    // Duplicate article names can still be resolved by both content fingerprints.
                    $matches = [];
                    foreach ($ids as $id) {
                        $candidate = $this->analysis->visibleArticles($id)[0] ?? null;
                        if ($candidate && $this->matchesArticle($candidate, $article)) {
                            $matches[] = $id;
                        }
                    }
                    $status = match (count($matches)) {
                        0 => 'changed',
                        1 => $this->importArticle($matches[0], $article),
                        default => 'ambiguous',
                    };
                }

                ++$counts[$status];
                if ($status !== 'imported' && $status !== 'existing') {
                    $details[] = ['name' => $article['name'], 'status' => $status];
                }
            }

            return ['total' => count($articles), 'counts' => $counts, 'details' => $details];
        });
    }

    private function importArticle(int $id, array $article): string
    {
        $row = $this->analysis->visibleArticles($id)[0] ?? null;
        if (!$row || self::articleKey($row['schmuckartikelname']) !== self::articleKey($article['name'])) {
            return 'missing';
        }

        if (!$this->matchesArticle($row, $article)) {
            return 'changed';
        }

        if ($row['status'] === 'complete'
            && $row['descriptionHash'] === $article['descriptionHash']
            && $row['imageHash'] === $article['imageHash']) {
            return 'existing';
        }

        $data = [
            'tstamp' => time(),
            'descriptionHash' => $article['descriptionHash'],
            'imageHash' => $article['imageHash'],
            'status' => 'complete',
            'model' => $article['model'],
            'analyzedAt' => $article['analyzedAt'],
            'properties' => json_encode($article['properties'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'imageDescription' => $article['properties']['bildbeschreibung'],
            'errorMessage' => null,
        ];

        if ($row['status'] === null) {
            try {
                $this->connection->insert('tl_schmuckartikel_ki', ['contentId' => $id] + $data);
            } catch (UniqueConstraintViolationException) {
                // A concurrent analysis or import created the record in the meantime.
                return 'conflict';
            }

            return 'imported';
        }

        // Guard against overwriting a result updated by another request.
        $updated = $this->connection->update('tl_schmuckartikel_ki', $data, [
            'contentId' => $id,
            'status' => $row['status'],
            'descriptionHash' => $row['descriptionHash'],
            'imageHash' => $row['imageHash'],
            'analyzedAt' => $row['analyzedAt'],
            'tstamp' => $row['indexTimestamp'],
        ]);

        return $updated === 1 ? 'imported' : 'conflict';
    }

    private function matchesArticle(array $row, array $article): bool
    {
        if (self::articleKey($row['schmuckartikelname']) !== self::articleKey($article['name'])) {
            return false;
        }

        // The source content ID is deliberately not used. Verify current text and image bytes.
        return $this->analysis->statusForRow(array_replace($row, [
            'status' => 'complete',
            'descriptionHash' => $article['descriptionHash'],
            'imageHash' => $article['imageHash'],
        ])) === 'complete';
    }

    private function validateArticle(mixed $entry): array
    {
        if (!is_array($entry)
            || !is_string($entry['name'] ?? null)
            || trim($entry['name']) === ''
            || mb_strlen($entry['name']) > 255
            || !is_string($entry['model'] ?? null)
            || trim($entry['model']) === ''
            || mb_strlen($entry['model']) > 128
            || !is_int($entry['analyzedAt'] ?? null)
            || $entry['analyzedAt'] <= 0
            || $entry['analyzedAt'] > 4294967295) {
            throw new \RuntimeException('Der KI-Index enthält einen ungültigen Artikeldatensatz.');
        }

        foreach (['descriptionHash', 'imageHash'] as $field) {
            if (!is_string($entry[$field] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry[$field])) {
                throw new \RuntimeException('Ungültige Prüfsumme im KI-Index.');
            }
        }

        $properties = $entry['properties'] ?? null;
        if (!is_array($properties)) {
            throw new \RuntimeException('Ungültige Schmuckeigenschaften im KI-Index.');
        }
        $validated = [];
        foreach (['schmuckart', 'form', 'stil', 'material', 'hauptmetall', 'abmessungen', 'bildbeschreibung'] as $field) {
            if (!is_string($properties[$field] ?? null)) {
                throw new \RuntimeException('Ungültige Schmuckeigenschaften im KI-Index.');
            }
            $validated[$field] = $properties[$field];
        }
        foreach (['farben', 'edelsteine', 'weitere_metalle', 'metallfarben'] as $field) {
            if (!is_array($properties[$field] ?? null)
                || !array_is_list($properties[$field])
                || array_filter($properties[$field], static fn ($value) => !is_string($value))) {
                throw new \RuntimeException('Ungültige Schmuckeigenschaften im KI-Index.');
            }
            $validated[$field] = $properties[$field];
        }
        if (!is_array($properties['besatz'] ?? null) || !array_is_list($properties['besatz'])) {
            throw new \RuntimeException('Ungültige Besatzdaten im KI-Index.');
        }
        $validated['besatz'] = [];
        foreach ($properties['besatz'] as $element) {
            $validatedElement = [];
            foreach (['art', 'bezeichnung', 'farbe', 'form_position', 'beleg'] as $field) {
                if (!is_string($element[$field] ?? null)) {
                    throw new \RuntimeException('Ungültige Besatzdaten im KI-Index.');
                }
                $validatedElement[$field] = $element[$field];
            }
            $validated['besatz'][] = $validatedElement;
        }

        return [
            'name' => $entry['name'],
            'descriptionHash' => $entry['descriptionHash'],
            'imageHash' => $entry['imageHash'],
            'model' => $entry['model'],
            'analyzedAt' => $entry['analyzedAt'],
            'properties' => $validated,
        ];
    }

    private static function fingerprintKey(array $article): string
    {
        return self::articleKey($article['name']).':'.$article['descriptionHash'].':'.$article['imageHash'];
    }

    private static function articleKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
