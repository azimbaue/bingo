-- Esquema do banco de dados: Bingando — Diversão em família (75 bolas, suporte a múltiplos prêmios)
-- Compatível com MySQL 8.0+ e MariaDB 10.4+ usando InnoDB e utf8mb4

SET NAMES utf8mb4;
SET time_zone = '-03:00';

CREATE TABLE IF NOT EXISTS `rooms` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `public_code` VARCHAR(32) NOT NULL COMMENT 'Identificador público da sala para o link de acompanhamento',
    `title` VARCHAR(120) NOT NULL DEFAULT 'Bingando',
    `organizer_token_hash` CHAR(64) NOT NULL COMMENT 'Hash SHA-256 do segredo privado do organizador',
    `status` ENUM('setup', 'running', 'finished') NOT NULL DEFAULT 'setup',
    `game_mode` ENUM('quina', 'full_card') NULL DEFAULT NULL COMMENT 'Modalidade do prêmio atual: quina ou full_card',
    `rule_horizontal` TINYINT(1) NOT NULL DEFAULT 1,
    `rule_vertical` TINYINT(1) NOT NULL DEFAULT 1,
    `rule_diagonal` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'As duas diagonais principais (↖↘ e ↗↙)',
    `current_prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Prêmio ativo no momento (1..total_prizes)',
    `total_prizes` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Quantidade total de prêmios configurados para a sala',
    `draw_count` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Quantidade de bolas sorteadas no prêmio ativo',
    `cards_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `cards_generated_at` DATETIME NULL DEFAULT NULL,
    `started_at` DATETIME NULL DEFAULT NULL,
    `finished_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_rooms_public_code` (`public_code`),
    UNIQUE KEY `uq_rooms_token_hash` (`organizer_token_hash`),
    KEY `idx_rooms_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `room_prizes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id` BIGINT UNSIGNED NOT NULL,
    `prize_order` TINYINT UNSIGNED NOT NULL COMMENT 'Ordem do prêmio (1, 2, 3...)',
    `description` VARCHAR(160) NOT NULL COMMENT 'Descrição do prêmio (ex.: Caixa de chocolates)',
    `game_mode` ENUM('quina', 'full_card') NOT NULL,
    `rule_horizontal` TINYINT(1) NOT NULL DEFAULT 1,
    `rule_vertical` TINYINT(1) NOT NULL DEFAULT 1,
    `rule_diagonal` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('pending', 'running', 'finished') NOT NULL DEFAULT 'pending',
    `draw_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `started_at` DATETIME NULL DEFAULT NULL,
    `finished_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_room_prize_order` (`room_id`, `prize_order`),
    CONSTRAINT `fk_room_prizes_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `drawn_balls` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id` BIGINT UNSIGNED NOT NULL,
    `prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Prêmio ao qual pertence esta bola sorteada',
    `draw_order` TINYINT UNSIGNED NOT NULL COMMENT 'Ordem sequencial do sorteio na rodada do prêmio (1 a 75)',
    `ball_number` TINYINT UNSIGNED NOT NULL COMMENT 'Número da bola sorteada (1 a 75)',
    `request_id` VARCHAR(64) NOT NULL COMMENT 'Identificador único do pedido para idempotência',
    `drawn_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_drawn_room_prize_order` (`room_id`, `prize_order`, `draw_order`),
    UNIQUE KEY `uq_drawn_room_prize_ball` (`room_id`, `prize_order`, `ball_number`),
    UNIQUE KEY `uq_drawn_room_request` (`room_id`, `request_id`),
    CONSTRAINT `fk_drawn_balls_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cards` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id` BIGINT UNSIGNED NOT NULL,
    `card_number` SMALLINT UNSIGNED NOT NULL COMMENT 'Número sequencial da cartela na sala (1..N)',
    `card_code` VARCHAR(32) NOT NULL COMMENT 'Código único impresso na cartela para conferência',
    `grid_json` TEXT NOT NULL COMMENT 'Grade 5x5 em JSON; posição [2][2] é null (centro livre)',
    `grid_signature` CHAR(64) NOT NULL COMMENT 'Hash SHA-256 da grade para impedir cartelas duplicadas na rodada',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_cards_room_number` (`room_id`, `card_number`),
    UNIQUE KEY `uq_cards_room_code` (`room_id`, `card_code`),
    UNIQUE KEY `uq_cards_room_signature` (`room_id`, `grid_signature`),
    CONSTRAINT `fk_cards_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `card_verifications` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id` BIGINT UNSIGNED NOT NULL,
    `prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Prêmio em que a cartela foi conferida vencedora',
    `card_id` BIGINT UNSIGNED NOT NULL,
    `card_code` VARCHAR(32) NOT NULL,
    `checked_at_draw_order` TINYINT UNSIGNED NOT NULL COMMENT 'Quantidade de bolas sorteadas no momento da conferência',
    `winning_draw_order` TINYINT UNSIGNED NOT NULL COMMENT 'Ordem da bola que completou a primeira condição válida desta cartela',
    `winning_ball_number` TINYINT UNSIGNED NOT NULL COMMENT 'Número da bola que completou a condição válida',
    `winning_lines_json` TEXT NOT NULL COMMENT 'Lista JSON das combinações válidas completadas',
    `is_tie` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 quando mais de uma cartela completou na mesma bola',
    `verified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_verif_room_prize_card` (`room_id`, `prize_order`, `card_id`),
    KEY `idx_verif_room_prize_win_order` (`room_id`, `prize_order`, `winning_draw_order`),
    CONSTRAINT `fk_verif_room`
        FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_verif_card`
        FOREIGN KEY (`card_id`) REFERENCES `cards` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
