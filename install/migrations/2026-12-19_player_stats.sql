-- @target: server
-- Statistikseite: Verlauf (Punkte/Kollektoren alle 6 h) und Onlinezeiten je Stunde
CREATE TABLE IF NOT EXISTS `player_stats` (
    `player_id`  INT UNSIGNED    NOT NULL,
    `taken_at`   DATETIME        NOT NULL,
    `points`     BIGINT          NOT NULL DEFAULT 0,
    `collectors` INT UNSIGNED    NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`, `taken_at`),
    KEY `idx_ps_taken` (`taken_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `player_activity` (
    `player_id` INT UNSIGNED     NOT NULL,
    `day`       DATE             NOT NULL,
    `hour`      TINYINT UNSIGNED NOT NULL,
    `level`     TINYINT UNSIGNED NOT NULL DEFAULT 2,
    PRIMARY KEY (`player_id`, `day`, `hour`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
