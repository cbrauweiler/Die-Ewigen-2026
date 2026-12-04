-- @target: portal
-- Geheimdienst nach dem Original: alte Agenten-Parameter entfallen
-- (Erfolg jetzt eigene/Ziel-Agenten × Rassenmodifikator, max. intel_success_cap).
-- Neue Werte (intel_*, sab_*) greifen über config/server_defaults.php und sind im Admin einstellbar.

DELETE FROM `server_config` WHERE `config_key` IN ('agent_success_max', 'agent_loss_on_fail', 'agent_convert_rate');

-- Agenten-Beschreibung: keine Konvertierung mehr (nur wenn der alte Standardtext noch drinsteht)
UPDATE `techtree_items`
SET `description` = 'Ausgebildeter Agent für Spionage und Sabotage. Kehrt nach dem Einsatz zurück – wird ein Einsatz entdeckt, werden einige Agenten enttarnt. Verteidigt zugleich gegen fremde Agenten.'
WHERE `category` = 'intel' AND `key` = 'agent' AND `description` LIKE '%verloren oder konvertiert%';
