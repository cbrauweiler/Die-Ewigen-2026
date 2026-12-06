-- @target: portal
-- Tarnvorrichtung (Original: Z-Zerstörer): race_stats.<rasse>.cloak = 1 → Schiffe eines
-- Angreifers sind im Sektorstatus, in Entdeckungs- und Allianzmeldung unsichtbar.
-- Standard: nur der Zerstörer der Ztahara.
UPDATE `techtree_items`
   SET `race_stats` = JSON_MERGE_PATCH(COALESCE(NULLIF(`race_stats`, ''), '{}'), '{"ztahara":{"cloak":1}}')
 WHERE `category` = 'ships' AND `key` = 'zerstoerer';
