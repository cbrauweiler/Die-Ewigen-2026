-- @target: server
-- =============================================================================
-- Migration: converters – eine Zeile je Spieler und Ressource
--
-- Beim Bau weiterer Wandler entstanden zusätzliche Zeilen mit 0% (das alte
-- INSERT … ON DUPLICATE KEY hatte keinen eindeutigen Schlüssel). Duplikate
-- werden entfernt (die Zeile mit dem höchsten Anteil bleibt), danach sichert
-- ein UNIQUE KEY ab. src/Core/Converters.php bereinigt zusätzlich zur Laufzeit.
-- =============================================================================

DELETE c1 FROM `converters` c1
  JOIN `converters` c2
    ON c1.player_id = c2.player_id
   AND c1.active_resource <=> c2.active_resource
   AND (c1.energy_share < c2.energy_share
        OR (c1.energy_share = c2.energy_share AND c1.id < c2.id));

ALTER TABLE `converters`
    ADD UNIQUE KEY IF NOT EXISTS `uq_player_res` (`player_id`, `active_resource`);
