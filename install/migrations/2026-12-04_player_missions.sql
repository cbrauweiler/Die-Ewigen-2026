-- @target: server
-- =============================================================================
-- Migration: laufende/abgeschlossene Missionen pro Spieler
--
-- Wird auch von Missions::ensureServerTable() bei Bedarf angelegt.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `player_missions` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`         INT UNSIGNED NOT NULL,
    `mission_key`       VARCHAR(48)  NOT NULL,
    `mission_name`      VARCHAR(96)  NOT NULL,
    `status`            VARCHAR(10)  NOT NULL DEFAULT 'active',
    `units_json`        TEXT         NOT NULL,
    `rewards_json`      TEXT         NOT NULL,
    `result_json`       TEXT         NULL,
    `factor`            DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    `success_pct`       TINYINT UNSIGNED NOT NULL DEFAULT 90,
    `loss_pct`          TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `fail_loss_pct`     TINYINT UNSIGNED NOT NULL DEFAULT 30,
    `cooldown_wt`       INT UNSIGNED NOT NULL DEFAULT 0,
    `ticks_total`       INT UNSIGNED NOT NULL,
    `ticks_remaining`   INT UNSIGNED NOT NULL,
    `started_wt`        INT UNSIGNED NOT NULL DEFAULT 0,
    `finished_wt`       INT UNSIGNED NULL,
    `cooldown_until_wt` INT UNSIGNED NULL,
    `started_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at`       DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pm_player` (`player_id`, `status`),
    KEY `idx_pm_key` (`player_id`, `mission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
