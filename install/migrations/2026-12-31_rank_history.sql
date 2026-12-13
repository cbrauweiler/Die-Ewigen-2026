-- @target: server
-- Rangliste: Positionsänderungen seit dem letzten Statistik-Messpunkt (0/6/12/18 Uhr), Core/Ranking.
-- Spieler-Plätze in player_stats.rank_pos, Sektoren/Allianzen in rank_history.

ALTER TABLE `player_stats` ADD COLUMN IF NOT EXISTS `rank_pos` SMALLINT UNSIGNED DEFAULT NULL AFTER `collectors`;

CREATE TABLE IF NOT EXISTS `rank_history` (
    `kind`     CHAR(1)           NOT NULL,
    `ref_id`   INT UNSIGNED      NOT NULL,
    `taken_at` DATETIME          NOT NULL,
    `pos`      SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (`kind`, `taken_at`, `ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bestehende Messpunkte nachtragen (Plätze nach den damaligen Punkten), damit die
-- Rangliste sofort Änderungen zeigt und nicht erst nach dem nächsten Messpunkt.
UPDATE `player_stats` ps
JOIN (
    SELECT s.player_id, s.taken_at,
           ROW_NUMBER() OVER (PARTITION BY s.taken_at ORDER BY s.points DESC, p.player_name ASC, p.id ASC) AS rn
    FROM `player_stats` s JOIN `players` p ON p.id = s.player_id
) r ON r.player_id = ps.player_id AND r.taken_at = ps.taken_at
SET ps.rank_pos = r.rn
WHERE ps.rank_pos IS NULL;
