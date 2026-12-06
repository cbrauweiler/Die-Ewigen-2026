-- @target: portal
-- Mobile App-Leiste: frei gewählte Schnellzugriffe je Account (kommagetrennte Keys, NULL = Standard)
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `appbar_items` VARCHAR(255) NULL DEFAULT NULL;
