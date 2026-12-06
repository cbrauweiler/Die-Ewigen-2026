-- @target: server
-- Fortschrittsbelohnungen: erreichte Stufe je Spieler und Ziel, Zähler erbeuteter Kollektoren.
CREATE TABLE IF NOT EXISTS `player_progress` (
    `player_id` INT UNSIGNED NOT NULL,
    `goal_id`   INT UNSIGNED NOT NULL,
    `stage`     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`, `goal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `players` ADD COLUMN IF NOT EXISTS `collectors_stolen` INT UNSIGNED NOT NULL DEFAULT 0;
