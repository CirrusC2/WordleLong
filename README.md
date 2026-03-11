# WordleLong

A PHP + MySQL Wordle-style game with two key differences:

- **Words can be any length** (not just 5 letters).
- **Words are restricted to a chosen subject category** (Cars, Aeroplanes, Animals, etc.).

## Tech stack

- PHP 8.1+
- MySQL 8+
- Plain HTML/CSS (no framework required)

## Project structure

- `index.php` - Main app, game flow, and UI.
- `src/Database.php` - PDO connection wrapper.
- `src/GameService.php` - Game logic + DB operations.
- `database/schema.sql` - Database schema and seed words.
- `config.php.example` - DB configuration template.

## Setup

1. **Create DB and tables**
   ```bash
   mysql -u root -p < database/schema.sql
   ```

2. **Create app config**
   ```bash
   cp config.php.example config.php
   ```
   Then edit `config.php` with your MySQL credentials.

3. **Run the app**
   ```bash
   php -S 0.0.0.0:8000
   ```

4. Open:
   - `http://localhost:8000`

## How it works

1. Pick a category (subject).
2. Optionally force a specific word length (or leave blank for random length from that category).
3. Submit guesses that match the target length.
   - Guesses are validated against the selected category word list.
4. Feedback colors:
   - Green = correct letter, correct position
   - Yellow = correct letter, wrong position
   - Gray = letter not in word

Attempt count scales with word length (between 6 and 12 attempts).