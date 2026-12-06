-- @target: portal
-- =============================================================================
-- Tronic-Kosten der Schiffe nach dem Original (de_2.0, rassenspezifisch):
--   Schlachtschiff  Ewige 2 · Ishtar 2 · K'Tharr 1 · Z'tah-ara 2
--   Träger          Ewige 1 · Ishtar 2 · K'Tharr 1 · Z'tah-ara 1
--   Titan           3 für alle Rassen; alle übrigen Schiffe 0
-- Werte stehen pro Rasse in race_costs; ein bisheriger Tronic-Standard in
-- base_cost entfällt bei Schiffen. Idempotent.
-- =============================================================================
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'jaeger';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'jagdboot';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'zerstoerer';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'kreuzer';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":2},"ishtar":{"tronic":2},"ktharr":{"tronic":1},"ztahara":{"tronic":2}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'schlachtschiff';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'bomber';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'transmitterschiff';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":1},"ishtar":{"tronic":2},"ktharr":{"tronic":1},"ztahara":{"tronic":1}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'traeger';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":0},"ishtar":{"tronic":0},"ktharr":{"tronic":0},"ztahara":{"tronic":0}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'frachter';
UPDATE techtree_items SET race_costs = JSON_MERGE_PATCH(COALESCE(NULLIF(race_costs, ''), '{}'), '{"eternal":{"tronic":3},"ishtar":{"tronic":3},"ktharr":{"tronic":3},"ztahara":{"tronic":3}}'), base_cost = JSON_REMOVE(COALESCE(NULLIF(base_cost, ''), '{}'), '$.tronic') WHERE category = 'ships' AND `key` = 'titan';
