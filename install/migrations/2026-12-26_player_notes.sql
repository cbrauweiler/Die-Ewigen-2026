-- @target: server
-- Zielnotizen: private Notizen eines Spielers zu anderen Spielern (Core\PlayerNotes)
CREATE TABLE IF NOT EXISTS `player_notes` (
    `owner_id`   INT UNSIGNED NOT NULL,
    `target_id`  INT UNSIGNED NOT NULL,
    `note`       TEXT         NOT NULL,
    `updated_at` DATETIME     NOT NULL,
    PRIMARY KEY (`owner_id`, `target_id`),
    KEY `idx_target` (`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
