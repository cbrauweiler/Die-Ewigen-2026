-- @target: portal
-- =============================================================================
-- Migration: Neue Top-Level-Kategorien 'intel' und 'sector_buildings'
--
-- Bisher liefen Sektorgebäude und Geheimdienst-bezogene Einträge als
-- sub_category unter 'buildings'. Sie bekommen jetzt eigene Tabs im Techtree-
-- Editor und werden als eigenständige category geführt.
--
--   * 'sector_buildings' enthält die bisherigen sub_category='sector' Einträge.
--   * 'intel' nimmt Sonden + Agenten auf (Einheiten, keine Gebäude).
--
-- Auf der Portal-DB ausführen.
-- =============================================================================

-- 1) ENUM erweitern
ALTER TABLE `techtree_items`
    MODIFY COLUMN `category`
    ENUM('buildings','research','ships','defenses','intel','sector_buildings')
    NOT NULL;

-- 2) Sektorgebäude migrieren (sub_category bleibt erhalten als Untergruppe)
UPDATE `techtree_items`
   SET `category` = 'sector_buildings'
 WHERE `category`     = 'buildings'
   AND `sub_category` = 'sector';

-- 3) Neue techtree_categories für die zwei neuen Tabs erlauben.
--    Der ENUM type wird ebenfalls erweitert, damit Admins später Untergruppen
--    pflegen können.
ALTER TABLE `techtree_categories`
    MODIFY COLUMN `type`
    ENUM('buildings','research','ships','defenses','intel','sector_buildings')
    NOT NULL;

INSERT IGNORE INTO `techtree_categories` (`type`, `key`, `label`, `color`, `sort_order`, `active`) VALUES
('intel',            'general', 'Allgemein', '#8e44ad',         1, 1),
('sector_buildings', 'general', 'Allgemein', 'var(--text-dim)', 1, 1);

-- 4) Sonden + Agenten als techtree_items anlegen.
--    Voraussetzung für beide: Geheimdienst-Gebäude. Agenten zusätzlich
--    Geheimdienstausbildung (Tarnfeld). Kosten/Bauzeiten orientieren sich
--    an den bisherigen server_config-Defaults (probe_*, agent_*).
INSERT IGNORE INTO `techtree_items`
    (`category`, `key`, `general_name`, `race_names`, `race_costs`, `race_ticks`,
     `base_cost`, `build_ticks`, `sub_category`, `effects`, `requires`,
     `description`, `stats`, `race_stats`, `active`, `sort_order`)
VALUES
('intel', 'sonde', 'Spionagesonde',
 '{"eternal":"Spionagesonde","ishtar":"Aufklärungssonde","ktharr":"Späherauge","ztahara":"Spähdrohne"}',
 '{"eternal":{"multiplex":2000,"dyharra":500,"iradium":200},"ishtar":{"multiplex":2000,"dyharra":500,"iradium":200},"ktharr":{"multiplex":2000,"dyharra":500,"iradium":200},"ztahara":{"multiplex":2000,"dyharra":500,"iradium":200}}',
 '{"eternal":1,"ishtar":1,"ktharr":1,"ztahara":1}',
 '{}', 1, 'general', '{}',
 '[{"type":"building","key":"geheimdienst"}]',
 'Eine Einweg-Sonde, die Daten über ein fremdes System sammelt. Kehrt nicht zurück. Kann vom Ziel mit einer gewissen Wahrscheinlichkeit entdeckt werden.',
 NULL, NULL, 1, 1),

('intel', 'agent', 'Agent',
 '{"eternal":"Agent","ishtar":"Spitzel","ktharr":"Schattenkrieger","ztahara":"Sucherdrohne"}',
 '{"eternal":{"multiplex":4000,"dyharra":1000,"iradium":500,"eternium":100},"ishtar":{"multiplex":4000,"dyharra":1000,"iradium":500,"eternium":100},"ktharr":{"multiplex":4000,"dyharra":1000,"iradium":500,"eternium":100},"ztahara":{"multiplex":4000,"dyharra":1000,"iradium":500,"eternium":100}}',
 '{"eternal":2,"ishtar":2,"ktharr":2,"ztahara":2}',
 '{}', 2, 'general', '{}',
 '[{"type":"building","key":"geheimdienst"},{"type":"research","key":"geheimdienstausbildung"}]',
 'Ausgebildeter Agent für Spionage- und Sabotage-Missionen. Bei Erfolg unauffällig, bei Misserfolg verloren oder konvertiert.',
 NULL, NULL, 1, 2);
