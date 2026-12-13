-- @target: portal
-- Reihenfolge der Server (Admin → Server per Drag & Drop, gilt im Portal; Produktiv/Dev getrennt)
ALTER TABLE `servers` ADD COLUMN IF NOT EXISTS `sort_order` INT NOT NULL DEFAULT 0;
-- Bisherige Reihenfolge (alphabetisch je Typ) übernehmen, solange noch nichts sortiert wurde
UPDATE `servers` s
  JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY `type` ORDER BY `name`, id) AS rn FROM `servers`) x ON x.id = s.id
   SET s.sort_order = x.rn * 10
 WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM `servers` WHERE sort_order <> 0) t);
