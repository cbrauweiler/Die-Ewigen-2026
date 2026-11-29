-- @target: server
-- =============================================================================
-- Migration: messages.type-Spalte ergänzen.
--
-- In server_schema.sql ist die Spalte längst definiert, ältere Server-DBs
-- haben sie aber nicht — dort schlagen die Kategorie-Tabs in messages.php fehl
-- ("Unknown column 'm.type'"). Diese Migration ist idempotent über den
-- IF NOT EXISTS-Check (MySQL 8 / MariaDB 10.x).
--
-- Pro Server-DB ausführen (jeder aktive Server hat eine eigene DB).
-- =============================================================================

ALTER TABLE `messages`
    ADD COLUMN IF NOT EXISTS `type`
    ENUM('building','research','ship','defense','collector','probe','agent',
         'combat','intel','sector','tronic','erhabener','system')
    NOT NULL DEFAULT 'system' AFTER `player_id`;

-- Heuristisch alte Bestandsnachrichten in sinnvollere Kategorien einsortieren
-- (alle neuen ohne explizit gesetzten type fallen auf 'system' = Default).
UPDATE `messages` SET `type` = 'combat'
    WHERE `type` = 'system'
      AND (`subject` LIKE '%Kampf%'
        OR `subject` LIKE '%Angriff%'
        OR `subject` LIKE '%Feindlich%'
        OR `subject` LIKE '⚔%');

UPDATE `messages` SET `type` = 'intel'
    WHERE `type` = 'system'
      AND (`subject` LIKE '%Sonde%'
        OR `subject` LIKE '%Spionage%'
        OR `subject` LIKE '%Geheimdienst%'
        OR `subject` LIKE '%Agent%');

UPDATE `messages` SET `type` = 'collector'
    WHERE `type` = 'system' AND `subject` LIKE '%Kollektor%';

UPDATE `messages` SET `type` = 'building'
    WHERE `type` = 'system' AND `subject` LIKE '%Gebäude%';

UPDATE `messages` SET `type` = 'research'
    WHERE `type` = 'system' AND `subject` LIKE '%Forschung%';

UPDATE `messages` SET `type` = 'tronic'
    WHERE `type` = 'system' AND `subject` LIKE '%Tronic%';

UPDATE `messages` SET `type` = 'erhabener'
    WHERE `type` = 'system' AND (`subject` LIKE '%Erhabene%' OR `subject` LIKE '👑%');

UPDATE `messages` SET `type` = 'sector'
    WHERE `type` = 'system' AND `subject` LIKE '%Sektor%';
