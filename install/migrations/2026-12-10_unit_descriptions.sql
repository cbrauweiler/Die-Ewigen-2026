-- @target: portal
-- =============================================================================
-- Schiffs- und Verteidigungsbeschreibungen: kurz (max. 60 Zeichen, passt ungekürzt
-- in Produktion/Verteidigung) und rassenneutral – die Texte gelten für alle
-- Rassen, die alten nannten Ewigen-Schiffsnamen und wurden mitten im Wort gekürzt.
-- Idempotent: setzt die Texte immer auf den neuen Stand.
-- =============================================================================
UPDATE techtree_items SET description = 'Wendiger Jäger gegen Jäger und Bomber; braucht Hangarplatz.' WHERE category = 'ships' AND `key` = 'jaeger';
UPDATE techtree_items SET description = 'Jagdboot gegen Jäger, lähmt zudem Kreuzer per EMP.' WHERE category = 'ships' AND `key` = 'jagdboot';
UPDATE techtree_items SET description = 'Schneller Zerstörer gegen Jagdboote, Bomber und Träger.' WHERE category = 'ships' AND `key` = 'zerstoerer';
UPDATE techtree_items SET description = 'Vielseitiges Kampfschiff mit Hangar für Jäger.' WHERE category = 'ships' AND `key` = 'kreuzer';
UPDATE techtree_items SET description = 'Schweres Großkampfschiff gegen Kreuzer, mit Jägerhangar.' WHERE category = 'ships' AND `key` = 'schlachtschiff';
UPDATE techtree_items SET description = 'Bomber gegen Verteidigungstürme; braucht Jägerschutz.' WHERE category = 'ships' AND `key` = 'bomber';
UPDATE techtree_items SET description = 'Erbeutet nach einem Sieg Kollektoren und zerfällt dabei.' WHERE category = 'ships' AND `key` = 'transmitterschiff';
UPDATE techtree_items SET description = 'Großer Träger, der viele Jäger in die Schlacht bringt.' WHERE category = 'ships' AND `key` = 'traeger';
UPDATE techtree_items SET description = 'Transportschiff mit EMP-Werfer, der Kreuzer lähmt.' WHERE category = 'ships' AND `key` = 'frachter';
UPDATE techtree_items SET description = 'Gigantisches Flaggschiff mit enormer Feuerkraft und EMP.' WHERE category = 'ships' AND `key` = 'titan';
UPDATE techtree_items SET description = 'Stationierte Jäger gegen Jäger und Bomber im System.' WHERE category = 'defenses' AND `key` = 'jaegergarnison';
UPDATE techtree_items SET description = 'Raketenabwehr gegen Jagdboote und Jäger.' WHERE category = 'defenses' AND `key` = 'raketenturm';
UPDATE techtree_items SET description = 'Laserabwehr gegen Bomber und Jagdboote.' WHERE category = 'defenses' AND `key` = 'laserturm';
UPDATE techtree_items SET description = 'Geschützturm gegen Zerstörer und Kreuzer.' WHERE category = 'defenses' AND `key` = 'autokanonenturm';
UPDATE techtree_items SET description = 'Schwerer Turm gegen Großkampfschiffe, lähmt per EMP.' WHERE category = 'defenses' AND `key` = 'plasmaturm';
