-- @target: portal
-- Vorlagen für Schiffs- und Verteidigungswerte (Core\UnitTemplates, Admin → Schiffe & Verteidigung).
-- Die vordefinierten Vorlagen „Standard“ (Werte des bisherigen Techtrees) und
-- „Ausgewogen (Empfehlung)“ legt UnitTemplates::ensure() beim ersten Aufruf aus techtree_items an.
-- Server wählen ihre Vorlage über server_config `unit_template` (leer = Standard).
CREATE TABLE IF NOT EXISTS `unit_templates` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `builtin`     VARCHAR(32) NULL DEFAULT NULL,
    `name`        VARCHAR(100) NOT NULL,
    `description` TEXT NULL,
    `data`        LONGTEXT NOT NULL,
    `created_by`  INT UNSIGNED NULL DEFAULT NULL,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_builtin` (`builtin`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
