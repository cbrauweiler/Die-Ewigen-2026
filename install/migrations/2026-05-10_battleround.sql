-- @target: portal
-- =============================================================================
-- Migration: Battleround + Rundenreset pro Server
--
-- Drei neue Felder in der Portal-Tabelle `servers`:
--   * battleround_active                — 1 = aktuell läuft eine Battleround
--   * battleround_start_at              — geplanter Auto-Start (NULL = manuell)
--   * battleround_end_at                — geplanter Auto-Reset (NULL = manuell)
--   * next_round_start_at               — geplanter Start der neuen Runde
--                                         (>= battleround_end_at + 1 h)
--   * auto_battleround_hours_after_end  — wenn ein Spieler die Runde gewinnt
--                                         (ticks_enabled→0), startet die
--                                         Battleround X Stunden später
--                                         automatisch (NULL = aus).
--
-- Auf der Portal-DB ausführen.
-- =============================================================================

ALTER TABLE `servers`
    ADD COLUMN IF NOT EXISTS `battleround_active`               TINYINT(1)   NOT NULL DEFAULT 0 AFTER `ticks_enabled`,
    ADD COLUMN IF NOT EXISTS `battleround_start_at`             DATETIME     DEFAULT NULL       AFTER `battleround_active`,
    ADD COLUMN IF NOT EXISTS `battleround_end_at`               DATETIME     DEFAULT NULL       AFTER `battleround_start_at`,
    ADD COLUMN IF NOT EXISTS `next_round_start_at`              DATETIME     DEFAULT NULL       AFTER `battleround_end_at`,
    ADD COLUMN IF NOT EXISTS `auto_battleround_hours_after_end` SMALLINT UNSIGNED DEFAULT NULL  AFTER `next_round_start_at`;
