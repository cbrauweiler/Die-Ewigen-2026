-- @target: server
-- Allianzkasse, Allianzartefakte, Allianzprojekte, Allianzaufgaben, tägliches
-- Allianzgeschenk und Chronik (nach de_2.0). Regeln in src/Core/AllianceProjects.php.

ALTER TABLE `alliances`
    ADD COLUMN IF NOT EXISTS `tronic_depot` INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `tronic_goal`  INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `artifacts`    INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `relevance`    INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `job_type`     VARCHAR(20)  DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `job_goal`     BIGINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `job_progress` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `job_wt_left`  INT NOT NULL DEFAULT 0;

ALTER TABLE `alliance_members`
    ADD COLUMN IF NOT EXISTS `tronic_paid` INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE `players`
    ADD COLUMN IF NOT EXISTS `ally_gift_day` DATE DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `alliance_projects` (
    `alliance_id` INT UNSIGNED NOT NULL,
    `project_key` VARCHAR(20)  NOT NULL,
    `level`       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`alliance_id`, `project_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_history` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alliance_id` INT UNSIGNED NOT NULL,
    `kind`        VARCHAR(20)  NOT NULL,
    `text`        VARCHAR(255) NOT NULL,
    `created_at`  DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_alliance` (`alliance_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
