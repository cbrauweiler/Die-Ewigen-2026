-- @target: server
-- Unendlichkeitssphäre: Beitrittscode je Sphärensektor, Abklingzeit je Spieler (Core\Sphere)
ALTER TABLE `sectors` ADD COLUMN IF NOT EXISTS `sphere_code` VARCHAR(8) NULL DEFAULT NULL;
ALTER TABLE `sectors` ADD UNIQUE INDEX IF NOT EXISTS `uq_sphere_code` (`sphere_code`);
ALTER TABLE `players` ADD COLUMN IF NOT EXISTS `sphere_moved_at` DATETIME NULL DEFAULT NULL;

-- Botschutz: Prüfungen (Captcha) je Spieler (Core\BotGuard)
CREATE TABLE IF NOT EXISTS `bot_checks` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`    INT UNSIGNED NOT NULL,
    `reason`       VARCHAR(16)  NOT NULL,
    `detail`       VARCHAR(255) DEFAULT NULL,
    `failures`     INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME     DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL,
    `solved_at`    DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_open` (`player_id`, `solved_at`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
