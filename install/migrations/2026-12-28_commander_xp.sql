-- @target: server
-- Kommandanten-Erfahrung nach dem Original (Core\Commander): je Flotte (Slot 0–3) Angriffs- und
-- Verteidigungserfahrung, Türme je Spieler. Die alten, nie genutzten Spalten entfallen.
CREATE TABLE IF NOT EXISTS `fleet_xp` (
    `player_id`   INT UNSIGNED NOT NULL,
    `slot_number` TINYINT      NOT NULL,
    `att_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
    `def_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`, `slot_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `players` ADD COLUMN IF NOT EXISTS `defense_xp` INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE `players` DROP COLUMN IF EXISTS `commander_att_xp`;
ALTER TABLE `players` DROP COLUMN IF EXISTS `commander_def_xp`;
