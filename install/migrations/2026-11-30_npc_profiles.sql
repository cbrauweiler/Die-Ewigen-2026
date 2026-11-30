-- @target: server
-- =============================================================================
-- Migration: NPC-Persönlichkeiten
--
-- Pro NPC Archetyp, Tagesrhythmus (Online-Fenster) und Eigenschaften.
-- Wird von src/Core/NpcProfile.php gelesen; fehlende Profile würfelt der
-- NPC-Tick selbst. Die Tabelle legt NpcProfile::ensureTable() bei Bedarf
-- ebenfalls an – diese Migration hält das Schema nur sauber dokumentiert.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `npc_profiles` (
    `player_id`   INT UNSIGNED     NOT NULL,
    `archetype`   VARCHAR(16)      NOT NULL,
    `rhythm`      VARCHAR(16)      NOT NULL,
    `offset_min`  SMALLINT         NOT NULL DEFAULT 0,
    `skip_pct`    TINYINT UNSIGNED NOT NULL DEFAULT 10,
    `efficiency`  TINYINT UNSIGNED NOT NULL DEFAULT 80,
    `aggression`  TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `helpfulness` TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `risk`        TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `last_attack_at` DATETIME      DEFAULT NULL,
    `created_at`  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nachzügler: Installationen, die die Tabelle schon ohne die Spalte angelegt haben
ALTER TABLE `npc_profiles` ADD COLUMN IF NOT EXISTS `last_attack_at` DATETIME DEFAULT NULL;
