-- @target: server
-- messages.type war ein ENUM ohne 'artifact': Sektorartefakt-Nachrichten (Kollektor-Spawn,
-- Sprung, Eroberung) scheiterten im Strict Mode und brachen den WT bzw. KT mittendrin ab
-- (Ertrag verbucht, aber kein tick_log-Eintrag → „verschluckter“ WT). VARCHAR verhindert
-- das auch für künftige Nachrichtentypen.
ALTER TABLE `messages` MODIFY COLUMN `type` VARCHAR(20) NOT NULL DEFAULT 'system';
