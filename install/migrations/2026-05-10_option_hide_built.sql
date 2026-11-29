-- @target: server
-- =============================================================================
-- Migration: Spieleroption "gebaute Einträge ausblenden"
--
-- Ergänzt zur bestehenden Option `option_hide_blocked` (Voraussetzungen fehlen)
-- die neue Option `option_hide_built` für bereits gebaute Gebäude bzw.
-- abgeschlossene Forschungen. View liest die Spalte direkt aus `players`.
--
-- Pro Server-DB ausführen.
-- =============================================================================

ALTER TABLE `players`
    ADD COLUMN IF NOT EXISTS `option_hide_built` TINYINT(1) NOT NULL DEFAULT 0
    AFTER `option_hide_blocked`;
