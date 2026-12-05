-- @target: portal
-- =============================================================================
-- Techtree-Beschreibungen: Import-Reste aus dem Original entfernen.
-- Die Views geben Beschreibungen mit htmlspecialchars aus, daher erschienen
-- wörtliche \r\n, \" und <br> als Text; drei Texte endeten mitten im Wort.
-- Ändert nur Texte, die noch die fehlerhafte Fassung enthalten.
-- =============================================================================
UPDATE techtree_items SET description = CONCAT(SUBSTRING_INDEX(description, 'Sektorflotte dienen.', 1), 'Sektorflotte dienen.')
    WHERE `key` = 'sektor_raumbasis' AND description LIKE '%Sektorflotte dienen.%Sektorsprungfeldbegrenz';
UPDATE techtree_items SET description = TRIM(TRAILING '<br' FROM description) WHERE description LIKE '%<br';
UPDATE techtree_items SET description = TRIM(TRAILING CHAR(92 USING utf8mb4) FROM description) WHERE RIGHT(description, 1) = CHAR(92 USING utf8mb4);
UPDATE techtree_items SET description = REPLACE(description, CONCAT(CHAR(92 USING utf8mb4), 'r', CHAR(92 USING utf8mb4), 'n'), ' ') WHERE INSTR(description, CONCAT(CHAR(92 USING utf8mb4), 'r', CHAR(92 USING utf8mb4), 'n')) > 0;
UPDATE techtree_items SET description = REPLACE(description, CONCAT(CHAR(92 USING utf8mb4), '"'), '"') WHERE INSTR(description, CONCAT(CHAR(92 USING utf8mb4), '"')) > 0;
UPDATE techtree_items SET description = REPLACE(REPLACE(description, '<br />', ' '), '<br>', ' ') WHERE description LIKE '%<br%';
UPDATE techtree_items SET description = TRIM(REPLACE(REPLACE(description, '  ', ' '), '  ', ' ')) WHERE description LIKE '%  %' OR description LIKE '% ';
