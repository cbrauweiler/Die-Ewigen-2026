-- @target: portal
-- Fortschrittsbelohnungen (Original de_2.0 Errungenschaften): Katalog der Ziele,
-- gepflegt unter Admin → Fortschritt. Beispielziele legt Core\ProgressRewards an.
CREATE TABLE IF NOT EXISTS `progress_goals` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `metric`      VARCHAR(32)  NOT NULL,
    `name`        VARCHAR(96)  NOT NULL,
    `description` TEXT         NULL,
    `stages`      TEXT         NOT NULL,
    `active`      TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`  INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
