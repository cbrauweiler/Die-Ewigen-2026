-- @target: portal
-- Ruhmeshalle: Rückblick jeder beendeten Runde + Platzierungen je Account
CREATE TABLE IF NOT EXISTS `round_history` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`     INT UNSIGNED NOT NULL,
    `server_name`   VARCHAR(64)  NOT NULL,
    `round_no`      INT UNSIGNED NOT NULL DEFAULT 1,
    `started_at`    DATETIME     NOT NULL,
    `ended_at`      DATETIME     NOT NULL,
    `end_reason`    VARCHAR(16)  NOT NULL DEFAULT 'erhabener',
    `wt_count`      INT UNSIGNED NOT NULL DEFAULT 0,
    `player_count`  INT UNSIGNED NOT NULL DEFAULT 0,
    `winner_name`   VARCHAR(32)  DEFAULT NULL,
    `winner_race`   VARCHAR(16)  DEFAULT NULL,
    `winner_account_id` INT UNSIGNED DEFAULT NULL,
    `data`          LONGTEXT     NOT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_round` (`server_id`, `started_at`),
    KEY `idx_ended` (`ended_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `round_results` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `round_id`    INT UNSIGNED NOT NULL,
    `account_id`  INT UNSIGNED DEFAULT NULL,
    `player_name` VARCHAR(32)  NOT NULL,
    `race`        VARCHAR(16)  NOT NULL,
    `rank_no`     INT UNSIGNED NOT NULL,
    `points`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `collectors`  INT UNSIGNED NOT NULL DEFAULT 0,
    `alliance_tag` VARCHAR(8)  DEFAULT NULL,
    `is_winner`   TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_round` (`round_id`, `rank_no`),
    KEY `idx_account` (`account_id`),
    CONSTRAINT `fk_rr_round`   FOREIGN KEY (`round_id`)   REFERENCES `round_history` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rr_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
