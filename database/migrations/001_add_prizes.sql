-- Migração 001: Suporte a múltiplos prêmios por sala (Bingando — Diversão em família)
-- Preserva todas as salas já salvas no banco como jogos de 1 prêmio, sem apagar nenhum dado.
-- Compatível com MySQL 8.0+ e MariaDB 10.4+ (InnoDB, utf8mb4).
-- Execute em um banco já criado com o schema anterior.

SET NAMES utf8mb4;

-- 1) Criar tabela de prêmios por sala
CREATE TABLE IF NOT EXISTS `room_prizes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `room_id` BIGINT UNSIGNED NOT NULL,
    `prize_order` TINYINT UNSIGNED NOT NULL COMMENT 'Ordem do prêmio (1, 2, 3...)',
    `description` VARCHAR(160) NOT NULL COMMENT 'Descrição do prêmio',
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

-- 2) Adicionar controle de prêmio atual/total em rooms (se ainda não existir)
SET @has_cur_prize := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'current_prize_order'
);
SET @sql := IF(@has_cur_prize = 0,
    'ALTER TABLE `rooms` ADD COLUMN `current_prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `rule_diagonal`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_tot_prizes := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'total_prizes'
);
SET @sql := IF(@has_tot_prizes = 0,
    'ALTER TABLE `rooms` ADD COLUMN `total_prizes` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `current_prize_order`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) Adicionar prize_order em drawn_balls e atualizar chaves únicas por (room_id, prize_order, ...)
SET @has_db_prize := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'drawn_balls' AND COLUMN_NAME = 'prize_order'
);
SET @sql := IF(@has_db_prize = 0,
    'ALTER TABLE `drawn_balls` ADD COLUMN `prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `room_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_new_db_order_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'drawn_balls' AND INDEX_NAME = 'uq_drawn_room_prize_order'
);
SET @sql := IF(@has_new_db_order_idx = 0,
    'ALTER TABLE `drawn_balls` ADD UNIQUE KEY `uq_drawn_room_prize_order` (`room_id`, `prize_order`, `draw_order`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_new_db_ball_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'drawn_balls' AND INDEX_NAME = 'uq_drawn_room_prize_ball'
);
SET @sql := IF(@has_new_db_ball_idx = 0,
    'ALTER TABLE `drawn_balls` ADD UNIQUE KEY `uq_drawn_room_prize_ball` (`room_id`, `prize_order`, `ball_number`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_old_db_order_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'drawn_balls' AND INDEX_NAME = 'uq_drawn_room_order'
);
SET @sql := IF(@has_old_db_order_idx > 0,
    'ALTER TABLE `drawn_balls` DROP INDEX `uq_drawn_room_order`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_old_db_ball_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'drawn_balls' AND INDEX_NAME = 'uq_drawn_room_ball'
);
SET @sql := IF(@has_old_db_ball_idx > 0,
    'ALTER TABLE `drawn_balls` DROP INDEX `uq_drawn_room_ball`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4) Adicionar prize_order em card_verifications e atualizar chaves únicas por (room_id, prize_order, card_id)
SET @has_cv_prize := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'card_verifications' AND COLUMN_NAME = 'prize_order'
);
SET @sql := IF(@has_cv_prize = 0,
    'ALTER TABLE `card_verifications` ADD COLUMN `prize_order` TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `room_id`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_new_cv_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'card_verifications' AND INDEX_NAME = 'uq_verif_room_prize_card'
);
SET @sql := IF(@has_new_cv_idx = 0,
    'ALTER TABLE `card_verifications` ADD UNIQUE KEY `uq_verif_room_prize_card` (`room_id`, `prize_order`, `card_id`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_new_cv_win_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'card_verifications' AND INDEX_NAME = 'idx_verif_room_prize_win_order'
);
SET @sql := IF(@has_new_cv_win_idx = 0,
    'ALTER TABLE `card_verifications` ADD KEY `idx_verif_room_prize_win_order` (`room_id`, `prize_order`, `winning_draw_order`)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_old_cv_idx := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'card_verifications' AND INDEX_NAME = 'uq_verif_room_card'
);
SET @sql := IF(@has_old_cv_idx > 0,
    'ALTER TABLE `card_verifications` DROP INDEX `uq_verif_room_card`',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5) Preservar todas as salas existentes (que já possuem modalidade) como jogos de 1 prêmio
INSERT IGNORE INTO `room_prizes` (
    `room_id`, `prize_order`, `description`, `game_mode`,
    `rule_horizontal`, `rule_vertical`, `rule_diagonal`,
    `status`, `draw_count`, `started_at`, `finished_at`
)
SELECT
    r.`id`,
    1,
    '1º prêmio',
    r.`game_mode`,
    r.`rule_horizontal`,
    r.`rule_vertical`,
    r.`rule_diagonal`,
    CASE r.`status`
        WHEN 'finished' THEN 'finished'
        WHEN 'running' THEN 'running'
        ELSE 'pending'
    END,
    r.`draw_count`,
    r.`started_at`,
    r.`finished_at`
FROM `rooms` r
WHERE r.`game_mode` IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM `room_prizes` rp WHERE rp.`room_id` = r.`id`
  );
