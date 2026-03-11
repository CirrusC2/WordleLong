CREATE DATABASE IF NOT EXISTS wordlelong CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE wordlelong;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS words (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    word VARCHAR(64) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_words_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE,
    CONSTRAINT uq_category_word UNIQUE (category_id, word)
);

CREATE TABLE IF NOT EXISTS game_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_token CHAR(32) NOT NULL UNIQUE,
    category_id INT UNSIGNED NOT NULL,
    target_word_id INT UNSIGNED NOT NULL,
    word_length TINYINT UNSIGNED NOT NULL,
    max_attempts TINYINT UNSIGNED NOT NULL,
    status ENUM('active', 'won', 'lost') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_games_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_games_word FOREIGN KEY (target_word_id) REFERENCES words(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS guesses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    game_session_id BIGINT UNSIGNED NOT NULL,
    guess_word VARCHAR(64) NOT NULL,
    feedback_json JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_guesses_game FOREIGN KEY (game_session_id) REFERENCES game_sessions(id) ON DELETE CASCADE
);

INSERT INTO categories (name)
VALUES ('Cars'), ('Aeroplanes'), ('Animals')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO words (category_id, word)
SELECT c.id, w.word
FROM categories c
JOIN (
    SELECT 'Cars' AS category_name, 'sedan' AS word UNION ALL
    SELECT 'Cars', 'coupe' UNION ALL
    SELECT 'Cars', 'hatchback' UNION ALL
    SELECT 'Cars', 'convertible' UNION ALL
    SELECT 'Cars', 'roadster' UNION ALL
    SELECT 'Cars', 'minivan' UNION ALL
    SELECT 'Cars', 'supercar' UNION ALL
    SELECT 'Cars', 'limousine' UNION ALL
    SELECT 'Cars', 'porsche' UNION ALL
    SELECT 'Cars', 'ferrari' UNION ALL
    SELECT 'Cars', 'volkswagen' UNION ALL
    SELECT 'Cars', 'chevrolet' UNION ALL
    SELECT 'Cars', 'lamborghini' UNION ALL
    SELECT 'Cars', 'maserati' UNION ALL
    SELECT 'Cars', 'brakes' UNION ALL
    SELECT 'Cars', 'clutch' UNION ALL
    SELECT 'Cars', 'gearbox' UNION ALL
    SELECT 'Aeroplanes', 'biplane' UNION ALL
    SELECT 'Aeroplanes', 'glider' UNION ALL
    SELECT 'Aeroplanes', 'airbus' UNION ALL
    SELECT 'Aeroplanes', 'boeing' UNION ALL
    SELECT 'Aeroplanes', 'cockpit' UNION ALL
    SELECT 'Aeroplanes', 'fuselage' UNION ALL
    SELECT 'Aeroplanes', 'aileron' UNION ALL
    SELECT 'Aeroplanes', 'turbofan' UNION ALL
    SELECT 'Aeroplanes', 'runway' UNION ALL
    SELECT 'Aeroplanes', 'hangar' UNION ALL
    SELECT 'Aeroplanes', 'propeller' UNION ALL
    SELECT 'Aeroplanes', 'afterburner' UNION ALL
    SELECT 'Aeroplanes', 'supersonic' UNION ALL
    SELECT 'Aeroplanes', 'stabilizer' UNION ALL
    SELECT 'Aeroplanes', 'rudder' UNION ALL
    SELECT 'Animals', 'tiger' UNION ALL
    SELECT 'Animals', 'giraffe' UNION ALL
    SELECT 'Animals', 'kangaroo' UNION ALL
    SELECT 'Animals', 'dolphin' UNION ALL
    SELECT 'Animals', 'crocodile' UNION ALL
    SELECT 'Animals', 'chimpanzee' UNION ALL
    SELECT 'Animals', 'elephant' UNION ALL
    SELECT 'Animals', 'hippopotamus' UNION ALL
    SELECT 'Animals', 'meerkat' UNION ALL
    SELECT 'Animals', 'armadillo' UNION ALL
    SELECT 'Animals', 'porcupine'
) w ON w.category_name = c.name
ON DUPLICATE KEY UPDATE word = VALUES(word);
