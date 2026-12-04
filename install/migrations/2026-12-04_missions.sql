-- @target: portal
-- =============================================================================
-- Migration: Missionskatalog (Admin → Missionen)
--
-- Die Standardmissionen legt src/Core/Missions.php beim ersten Aufruf selbst an
-- (Missions::DEFAULTS), ebenso die Tabelle (Missions::ensureCatalog).
-- =============================================================================

CREATE TABLE IF NOT EXISTS `missions` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key`           VARCHAR(48)  NOT NULL,
    `name`          VARCHAR(96)  NOT NULL,
    `icon`          VARCHAR(16)  NOT NULL DEFAULT '◎',
    `description`   TEXT         NULL,
    `duration_wt`   INT UNSIGNED NOT NULL DEFAULT 40,
    `cooldown_wt`   INT UNSIGNED NOT NULL DEFAULT 120,
    `success_pct`   TINYINT UNSIGNED NOT NULL DEFAULT 90,
    `loss_pct`      TINYINT UNSIGNED NOT NULL DEFAULT 5,
    `fail_loss_pct` TINYINT UNSIGNED NOT NULL DEFAULT 30,
    `min_round_wt`  INT UNSIGNED NOT NULL DEFAULT 0,
    `units`         TEXT         NOT NULL,
    `rewards`       TEXT         NOT NULL,
    `active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`    INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mission_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
