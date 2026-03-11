<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/GameService.php';

$error = null;
$notice = null;
$configFile = __DIR__ . '/config.php';

if (!file_exists($configFile)) {
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>WordleLong Setup Required</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body>
    <main class="container">
        <h1>WordleLong</h1>
        <p>Setup required before running the app:</p>
        <ol>
            <li>Copy <code>config.php.example</code> to <code>config.php</code>.</li>
            <li>Update database credentials in <code>config.php</code>.</li>
            <li>Run <code>database/schema.sql</code> in MySQL.</li>
        </ol>
    </main>
    </body>
    </html>
    <?php
    exit;
}

$config = require $configFile;

try {
    $database = new Database($config);
    $gameService = new GameService($database->pdo());
} catch (Throwable $exception) {
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>WordleLong Database Error</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body>
    <main class="container">
        <h1>Database connection failed</h1>
        <p class="message error"><?= htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8') ?></p>
    </main>
    </body>
    </html>
    <?php
    exit;
}

$redirectToSelf = static function (): void {
    $target = $_SERVER['PHP_SELF'] ?? '/index.php';
    header('Location: ' . $target);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'start_game') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $lengthInput = trim((string) ($_POST['word_length'] ?? ''));
        $forcedLength = $lengthInput === '' ? null : (int) $lengthInput;

        if ($categoryId <= 0) {
            $error = 'Choose a category first.';
        } elseif ($forcedLength !== null && ($forcedLength < 3 || $forcedLength > 20)) {
            $error = 'Word length must be between 3 and 20.';
        } else {
            try {
                $token = $gameService->createGame($categoryId, $forcedLength);
                $_SESSION['game_token'] = $token;
                $redirectToSelf();
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }
        }
    } elseif ($action === 'submit_guess') {
        $guess = (string) ($_POST['guess'] ?? '');
        $token = (string) ($_SESSION['game_token'] ?? '');

        if ($token === '') {
            $error = 'Start a game first.';
        } else {
            $game = $gameService->getGameByToken($token);
            if ($game === null) {
                unset($_SESSION['game_token']);
                $error = 'Game session was not found. Start a new one.';
            } elseif ($game['status'] !== 'active') {
                $error = 'This game has ended. Start a new one.';
            } else {
                try {
                    $result = $gameService->submitGuess($game['id'], $game['category_id'], $game['target_word'], $guess);
                    $allGuesses = $gameService->getGuesses($game['id']);

                    if ($result['status'] === 'won') {
                        $gameService->updateGameStatus($game['id'], 'won');
                    } elseif (count($allGuesses) >= $game['max_attempts']) {
                        $gameService->updateGameStatus($game['id'], 'lost');
                    }

                    $redirectToSelf();
                } catch (RuntimeException $exception) {
                    $error = $exception->getMessage();
                } catch (JsonException) {
                    $error = 'Could not save feedback for that guess.';
                }
            }
        }
    } elseif ($action === 'reset_game') {
        unset($_SESSION['game_token']);
        $notice = 'Started fresh. Choose a new category.';
    }
}

$categories = $gameService->getCategories();
$currentGame = null;
$guesses = [];

$token = (string) ($_SESSION['game_token'] ?? '');
if ($token !== '') {
    $currentGame = $gameService->getGameByToken($token);
    if ($currentGame !== null) {
        $guesses = $gameService->getGuesses($currentGame['id']);
    } else {
        unset($_SESSION['game_token']);
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WordleLong</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="container">
    <h1>WordleLong</h1>
    <p class="subtitle">Wordle-style game with variable word lengths and subject categories.</p>

    <?php if ($error !== null): ?>
        <p class="message error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>
    <?php if ($notice !== null): ?>
        <p class="message notice"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <?php if ($currentGame === null): ?>
        <section class="panel">
            <h2>Start a game</h2>
            <form method="post">
                <input type="hidden" name="action" value="start_game">

                <label for="category_id">Subject category</label>
                <select name="category_id" id="category_id" required>
                    <option value="">Choose one...</option>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= (int) $category['id'] ?>">
                            <?= htmlspecialchars((string) $category['name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="word_length">Word length (optional)</label>
                <input type="number" id="word_length" name="word_length" min="3" max="20" placeholder="Any length">
                <button type="submit">Start game</button>
            </form>
        </section>
    <?php else: ?>
        <?php
        $attemptsUsed = count($guesses);
        $remainingAttempts = max(0, $currentGame['max_attempts'] - $attemptsUsed);
        ?>
        <section class="panel">
            <h2>Current game</h2>
            <p><strong>Category:</strong> <?= htmlspecialchars($currentGame['category_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <p><strong>Word length:</strong> <?= (int) $currentGame['word_length'] ?></p>
            <p><strong>Attempts:</strong> <?= $attemptsUsed ?> / <?= (int) $currentGame['max_attempts'] ?></p>
        </section>

        <section class="board">
            <?php foreach ($guesses as $guess): ?>
                <div class="row">
                    <?php foreach ($guess['feedback'] as $cell): ?>
                        <span class="cell <?= htmlspecialchars((string) ($cell['status'] ?? 'absent'), ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars(strtoupper((string) ($cell['letter'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>

            <?php for ($i = 0; $i < $remainingAttempts; $i++): ?>
                <div class="row">
                    <?php for ($j = 0; $j < $currentGame['word_length']; $j++): ?>
                        <span class="cell empty">&nbsp;</span>
                    <?php endfor; ?>
                </div>
            <?php endfor; ?>
        </section>

        <?php if ($currentGame['status'] === 'active'): ?>
            <section class="panel">
                <h2>Submit a guess</h2>
                <form method="post">
                    <input type="hidden" name="action" value="submit_guess">
                    <label for="guess">Guess</label>
                    <input
                        type="text"
                        id="guess"
                        name="guess"
                        maxlength="<?= (int) $currentGame['word_length'] ?>"
                        minlength="<?= (int) $currentGame['word_length'] ?>"
                        required
                        autocomplete="off"
                    >
                    <button type="submit">Check guess</button>
                </form>
            </section>
        <?php elseif ($currentGame['status'] === 'won'): ?>
            <p class="message success">
                You won! The word was <strong><?= htmlspecialchars(strtoupper($currentGame['target_word']), ENT_QUOTES, 'UTF-8') ?></strong>.
            </p>
        <?php else: ?>
            <p class="message error">
                Out of attempts. The word was <strong><?= htmlspecialchars(strtoupper($currentGame['target_word']), ENT_QUOTES, 'UTF-8') ?></strong>.
            </p>
        <?php endif; ?>

        <form method="post" class="reset-form">
            <input type="hidden" name="action" value="reset_game">
            <button type="submit" class="secondary">Start new game</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
