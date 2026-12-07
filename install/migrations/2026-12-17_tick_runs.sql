-- @target: portal
-- Tick-Protokoll (Admin → Server → Log) und Taktung nach Zeitfenstern (Core/TickLog.php):
-- ausgefallene Cron-Aufrufe holen fällige WT/KT im nächsten Lauf nach.
CREATE TABLE IF NOT EXISTS `tick_runs` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`   INT UNSIGNED NOT NULL DEFAULT 0,
    `type`        VARCHAR(16)  NOT NULL,
    `status`      VARCHAR(10)  NOT NULL DEFAULT 'ok',
    `started_at`  DATETIME     NOT NULL,
    `duration_ms` INT UNSIGNED NULL,
    `tick_number` INT UNSIGNED NULL,
    `message`     VARCHAR(255) NULL,
    `output`      MEDIUMTEXT   NULL,
    PRIMARY KEY (`id`),
    KEY `idx_tr_server` (`server_id`, `started_at`),
    KEY `idx_tr_filter` (`server_id`, `type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tick_schedule` (
    `server_id` INT UNSIGNED NOT NULL,
    `type`      VARCHAR(16)  NOT NULL,
    `last_slot` BIGINT       NOT NULL,
    PRIMARY KEY (`server_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
