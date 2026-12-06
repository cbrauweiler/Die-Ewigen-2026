-- @target: server
-- =============================================================================
-- Kriegsartefakte (Original de_2.0 kartefakt): pro Spieler gezählt, liefern
-- jede WT Energie (Server-Setting war_artifact_energy_per_wt), Vergabe im KT
-- nach verlorenen Punkten (war_artifact_points_attacker/_defender).
-- =============================================================================
ALTER TABLE `players` ADD COLUMN IF NOT EXISTS `war_artifacts` INT UNSIGNED NOT NULL DEFAULT 0;
