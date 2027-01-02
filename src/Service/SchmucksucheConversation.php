<?php

declare(strict_types=1);

namespace Pbdkn\ContaoBesslichschmuckKi\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\Request;

final class SchmucksucheConversation
{
    public const MAX_QUESTIONS = 8;
    public const COOLDOWN_SECONDS = 900;

    public function __construct(
        private readonly Connection $connection,
        private readonly SchmucksucheService $search,
        private readonly string $secret,
    ) {
    }

    public function state(Request $request, string $scope): array
    {
        $now = time();
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM tl_schmucksuche_ki_limit WHERE visitorKey = ?',
            [$this->visitorKey($request, $scope)]
        );
        $state = $this->normalize($row ?: null, $now);
        $history = $this->history($request, $scope, $state['cycle']);

        return [
            'used' => $state['usedQuestions'],
            'remaining' => self::MAX_QUESTIONS - $state['usedQuestions'],
            'maximum' => self::MAX_QUESTIONS,
            'waitSeconds' => max(0, $state['blockedUntil'] - $now),
            'history' => array_map(static fn (array $turn): array => [
                'question' => $turn['question'],
                'count' => count($turn['results']),
            ], $history),
        ];
    }

    public function ask(Request $request, string $scope, string $query, ?string $model = null): array
    {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) > 500) {
            throw new \RuntimeException('Bitte eine Suchanfrage mit maximal 500 Zeichen eingeben.');
        }
        if (!$request->hasSession()) {
            throw new \RuntimeException('Die Suche benötigt eine Browsersitzung. Bitte lade die Seite neu.');
        }

        // Reserve a question before any paid request; concurrent requests share the same limit.
        $state = $this->reserve($request, $scope);
        $history = $this->history($request, $scope, $state['cycle']);
        $result = $this->search->search($query, $history, $model);

        $history[] = [
            'question' => $query,
            'resolvedQuery' => $result['resolvedQuery'],
            'results' => array_map(static fn (array $article): array => [
                'id' => $article['id'],
                'name' => $article['name'],
                'category' => $article['category'],
                'singlePrice' => $article['singlePrice'],
                'pairPrice' => $article['pairPrice'],
            ], $result['results']),
        ];
        $request->getSession()->set($this->sessionKey($scope), [
            'cycle' => $state['cycle'],
            'history' => array_slice($history, -self::MAX_QUESTIONS),
        ]);

        return $result;
    }

    private function reserve(Request $request, string $scope): array
    {
        $key = $this->visitorKey($request, $scope);
        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $stored = $this->connection->fetchAssociative(
                'SELECT * FROM tl_schmucksuche_ki_limit WHERE visitorKey = ?',
                [$key]
            );
            $now = time();
            $state = $this->normalize($stored ?: null, $now);
            if ($state['blockedUntil'] > $now) {
                $minutes = (int) ceil(($state['blockedUntil'] - $now) / 60);
                throw new \RuntimeException(sprintf('Fragenlimit erreicht. Bitte warte noch %d Minuten.', $minutes));
            }

            $count = $state['usedQuestions'] + 1;
            $next = [
                'cycle' => $state['cycle'] ?: bin2hex(random_bytes(16)),
                'usedQuestions' => $count,
                'lastAskedAt' => $now,
                'blockedUntil' => $count >= self::MAX_QUESTIONS ? $now + self::COOLDOWN_SECONDS : 0,
            ];

            if (!$stored) {
                try {
                    $this->connection->insert('tl_schmucksuche_ki_limit', ['visitorKey' => $key] + $next);
                    return $next;
                } catch (UniqueConstraintViolationException) {
                    continue;
                }
            }

            // Compare-and-swap prevents two simultaneous submissions from consuming the same remaining question.
            $updated = $this->connection->update('tl_schmucksuche_ki_limit', $next, [
                'visitorKey' => $key,
                'cycle' => $stored['cycle'],
                'usedQuestions' => $stored['usedQuestions'],
                'lastAskedAt' => $stored['lastAskedAt'],
                'blockedUntil' => $stored['blockedUntil'],
            ]);
            if ($updated === 1) {
                return $next;
            }
        }

        throw new \RuntimeException('Die Suche wird gerade verwendet. Bitte versuche es erneut.');
    }

    private function normalize(?array $row, int $now): array
    {
        if (!$row || (int) $row['lastAskedAt'] + self::COOLDOWN_SECONDS <= $now) {
            return ['cycle' => '', 'usedQuestions' => 0, 'lastAskedAt' => 0, 'blockedUntil' => 0];
        }

        $count = min((int) $row['usedQuestions'], self::MAX_QUESTIONS);
        $lastAskedAt = (int) $row['lastAskedAt'];

        return [
            'cycle' => (string) $row['cycle'],
            'usedQuestions' => $count,
            'lastAskedAt' => $lastAskedAt,
            'blockedUntil' => $count >= self::MAX_QUESTIONS ? $lastAskedAt + self::COOLDOWN_SECONDS : 0,
        ];
    }

    private function visitorKey(Request $request, string $scope): string
    {
        // Count per IP address across browser sessions, without storing the address itself.
        return hash_hmac('sha256', $scope.'|'.($request->getClientIp() ?? 'unknown'), $this->secret);
    }

    private function sessionKey(string $scope): string
    {
        return 'besslich_ki_conversation_'.$scope;
    }

    private function history(Request $request, string $scope, string $cycle): array
    {
        if ($cycle === '' || !$request->hasSession()) {
            return [];
        }

        $saved = $request->getSession()->get($this->sessionKey($scope), []);
        if (($saved['cycle'] ?? null) !== $cycle || !is_array($saved['history'] ?? null)) {
            return [];
        }

        return array_slice($saved['history'], -self::MAX_QUESTIONS);
    }
}
