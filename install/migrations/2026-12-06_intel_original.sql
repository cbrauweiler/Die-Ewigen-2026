-- @target: server
-- =============================================================================
-- Geheimdienst nach dem Original (de_2.0 secret.php)
--  - neue Einsatzarten (Flottenaufträge, Verteidigungsanlagen, Sabotagen) → ENUM → VARCHAR
--  - Sondenverlauf (letzte 10 je Ziel), Spielerstatus je Ziel, laufende Sabotagen
-- =============================================================================

ALTER TABLE `intel_missions` MODIFY `mission` VARCHAR(24) NOT NULL;
ALTER TABLE `intel_reports`  MODIFY `type`    VARCHAR(24) NOT NULL;

CREATE TABLE IF NOT EXISTS `intel_probe_history` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id`    INT UNSIGNED NOT NULL,
    `target_id`   INT UNSIGNED NOT NULL,
    `wt`          INT UNSIGNED NOT NULL DEFAULT 0,
    `data`        JSON         NOT NULL,
    `gathered_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_iph` (`owner_id`, `target_id`, `gathered_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intel_target_status` (
    `owner_id`  INT UNSIGNED NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `status`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`owner_id`, `target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intel_sabotage` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `target_id`   INT UNSIGNED NOT NULL,
    `attacker_id` INT UNSIGNED NOT NULL,
    `kind`        VARCHAR(16)  NOT NULL,
    `started_wt`  INT UNSIGNED NOT NULL,
    `until_wt`    INT UNSIGNED NOT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sab_target` (`target_id`, `kind`, `until_wt`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
