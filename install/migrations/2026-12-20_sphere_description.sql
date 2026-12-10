-- @target: portal
-- Unendlichkeitssphäre: Beschreibung (nur wenn noch der Platzhaltertext drinsteht). Bleibt deaktiviert.
UPDATE `techtree_items`
   SET `description` = 'Teleportiert dein System samt allem Gebauten in einen eigenen Sektor oder per Beitrittscode in den Sphärensektor deiner Mitspieler. Aktivierung unter Optionen (wenn der Server die Funktion freigibt).'
 WHERE `key` = 'unendlichkeitssphare' AND `category` = 'buildings'
   AND (`description` IS NULL OR `description` = '' OR `description` = 'Unendlichkeitssphäre');
