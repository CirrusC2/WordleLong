<?php

declare(strict_types=1);

final class GameService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array{id:int, name:string}>
     */
    public function getCategories(): array
    {
        $stmt = $this->pdo->query('SELECT id, name FROM categories ORDER BY name');
        return $stmt->fetchAll();
    }

    /**
     * @return array{
     *     id:int,
     *     session_token:string,
     *     category_id:int,
     *     category_name:string,
     *     target_word:string,
     *     word_length:int,
     *     max_attempts:int,
     *     status:string
     * }|null
     */
    public function getGameByToken(string $token): ?array
    {
        $sql = <<<SQL
            SELECT
                g.id,
                g.session_token,
                g.category_id,
                c.name AS category_name,
                w.word AS target_word,
                g.word_length,
                g.max_attempts,
                g.status
            FROM game_sessions g
            JOIN categories c ON c.id = g.category_id
            JOIN words w ON w.id = g.target_word_id
            WHERE g.session_token = :token
            LIMIT 1
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['token' => $token]);
        $game = $stmt->fetch();

        if ($game === false) {
            return null;
        }

        return [
            'id' => (int) $game['id'],
            'session_token' => (string) $game['session_token'],
            'category_id' => (int) $game['category_id'],
            'category_name' => (string) $game['category_name'],
            'target_word' => (string) $game['target_word'],
            'word_length' => (int) $game['word_length'],
            'max_attempts' => (int) $game['max_attempts'],
            'status' => (string) $game['status'],
        ];
    }

    /**
     * @return array<int, array{
     *     id:int,
     *     guess_word:string,
     *     feedback:array<int, array{letter:string, status:string}>
     * }>
     */
    public function getGuesses(int $gameId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, guess_word, feedback_json FROM guesses WHERE game_session_id = :id ORDER BY id'
        );
        $stmt->execute(['id' => $gameId]);
        $rows = $stmt->fetchAll();

        $guesses = [];
        foreach ($rows as $row) {
            /** @var mixed $decoded */
            $decoded = json_decode((string) $row['feedback_json'], true);
            $feedback = is_array($decoded) ? $decoded : [];
            $guesses[] = [
                'id' => (int) $row['id'],
                'guess_word' => (string) $row['guess_word'],
                'feedback' => $feedback,
            ];
        }

        return $guesses;
    }

    /**
     * @throws RuntimeException
     */
    public function createGame(int $categoryId, ?int $forcedLength = null): string
    {
        $sql = 'SELECT id, word FROM words WHERE category_id = :category';
        $params = ['category' => $categoryId];

        if ($forcedLength !== null) {
            $sql .= ' AND CHAR_LENGTH(word) = :length';
            $params['length'] = $forcedLength;
        }

        $sql .= ' ORDER BY RAND() LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $wordRow = $stmt->fetch();

        if ($wordRow === false) {
            throw new RuntimeException(
                $forcedLength === null
                    ? 'No words found for that category.'
                    : 'No words found for that category and length.'
            );
        }

        $word = (string) $wordRow['word'];
        $wordLength = strlen($word);
        $maxAttempts = $this->calculateMaxAttempts($wordLength);
        $token = bin2hex(random_bytes(16));

        $insert = $this->pdo->prepare(
            'INSERT INTO game_sessions (session_token, category_id, target_word_id, word_length, max_attempts)
             VALUES (:token, :category, :word, :length, :attempts)'
        );
        $insert->execute([
            'token' => $token,
            'category' => $categoryId,
            'word' => (int) $wordRow['id'],
            'length' => $wordLength,
            'attempts' => $maxAttempts,
        ]);

        return $token;
    }

    /**
     * @return array{feedback:array<int, array{letter:string, status:string}>, status:string}
     * @throws RuntimeException
     */
    public function submitGuess(int $gameId, int $categoryId, string $targetWord, string $guess): array
    {
        $guess = strtolower(trim($guess));

        if (!preg_match('/^[a-z]+$/', $guess)) {
            throw new RuntimeException('Use letters only (a-z).');
        }

        if (strlen($guess) !== strlen($targetWord)) {
            throw new RuntimeException('Guess length must match the puzzle length.');
        }

        if (!$this->guessExistsInCategory($categoryId, $guess)) {
            throw new RuntimeException('Guess must be a valid word from this category.');
        }

        $feedback = $this->buildFeedback($targetWord, $guess);
        $status = $this->isSolved($feedback) ? 'won' : 'active';

        $insert = $this->pdo->prepare(
            'INSERT INTO guesses (game_session_id, guess_word, feedback_json)
             VALUES (:game, :guess, :feedback)'
        );
        $insert->execute([
            'game' => $gameId,
            'guess' => $guess,
            'feedback' => json_encode($feedback, JSON_THROW_ON_ERROR),
        ]);

        return [
            'feedback' => $feedback,
            'status' => $status,
        ];
    }

    public function updateGameStatus(int $gameId, string $status): void
    {
        $stmt = $this->pdo->prepare('UPDATE game_sessions SET status = :status WHERE id = :id');
        $stmt->execute([
            'status' => $status,
            'id' => $gameId,
        ]);
    }

    private function calculateMaxAttempts(int $length): int
    {
        return max(6, min(12, $length + 1));
    }

    /**
     * @return array<int, array{letter:string, status:string}>
     */
    private function buildFeedback(string $target, string $guess): array
    {
        $targetLetters = str_split($target);
        $guessLetters = str_split($guess);
        $length = count($targetLetters);

        $feedback = [];
        $remainingCounts = [];

        for ($i = 0; $i < $length; $i++) {
            $feedback[$i] = ['letter' => $guessLetters[$i], 'status' => 'absent'];

            if ($guessLetters[$i] === $targetLetters[$i]) {
                $feedback[$i]['status'] = 'correct';
            } else {
                $remainingCounts[$targetLetters[$i]] = ($remainingCounts[$targetLetters[$i]] ?? 0) + 1;
            }
        }

        for ($i = 0; $i < $length; $i++) {
            if ($feedback[$i]['status'] === 'correct') {
                continue;
            }

            $letter = $guessLetters[$i];
            if (($remainingCounts[$letter] ?? 0) > 0) {
                $feedback[$i]['status'] = 'present';
                $remainingCounts[$letter]--;
            }
        }

        return $feedback;
    }

    /**
     * @param array<int, array{letter:string, status:string}> $feedback
     */
    private function isSolved(array $feedback): bool
    {
        foreach ($feedback as $cell) {
            if (($cell['status'] ?? 'absent') !== 'correct') {
                return false;
            }
        }

        return true;
    }

    private function guessExistsInCategory(int $categoryId, string $guess): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM words WHERE category_id = :category AND word = :word LIMIT 1'
        );
        $stmt->execute([
            'category' => $categoryId,
            'word' => $guess,
        ]);

        return $stmt->fetchColumn() !== false;
    }
}
