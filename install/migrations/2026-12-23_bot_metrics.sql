-- @target: server
-- Botschutz-Messwerte je Spieler und Stunde (Core\BotGuard::measure): Aufrufe, Spitze/Minute,
-- gleichmäßigster Takt (min_cv = Streuung ×1000, cv_interval = mittlerer Abstand ×10 s)
CREATE TABLE IF NOT EXISTS `bot_metrics` (
    `player_id`   INT UNSIGNED      NOT NULL,
    `day`         DATE              NOT NULL,
    `hour`        TINYINT UNSIGNED  NOT NULL,
    `requests`    INT UNSIGNED      NOT NULL DEFAULT 0,
    `max_per_min` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `min_cv`      SMALLINT UNSIGNED DEFAULT NULL,
    `cv_interval` INT UNSIGNED      DEFAULT NULL,
    PRIMARY KEY (`player_id`, `day`, `hour`),
    KEY `idx_day` (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
