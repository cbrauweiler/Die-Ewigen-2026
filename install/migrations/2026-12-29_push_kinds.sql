-- @target: portal
-- Weitere Push-Meldungen je Account einzeln einschaltbar (Core\AttackNotify::PUSH_KINDS)
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_push_battle`    TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_push_hyperfunk` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_push_mention`   TINYINT(1) NOT NULL DEFAULT 0;
