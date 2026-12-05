-- @target: server
-- =============================================================================
-- Migration: Missionen in KT + Flottenslot (src/Core/Missions.php)
--   * fleets.status 'mission': ganzer Slot I–III ist auf Mission
--   * player_missions: fleet_slot, cargo_pct, Abklingzeit/Zähler in KT
--   * laufende Missionen und Abklingzeiten von WT auf KT umgerechnet (÷ 4)
-- =============================================================================
-- Server, deren DB älter als die Missionen ist und nie gestartet wurde: Tabelle im
-- alten Aufbau anlegen, damit die Umstellung unten einheitlich durchläuft.
CREATE TABLE IF NOT EXISTS `player_missions` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`         INT UNSIGNED NOT NULL,
    `mission_key`       VARCHAR(48)  NOT NULL,
    `mission_name`      VARCHAR(96)  NOT NULL,
    `status`            VARCHAR(10)  NOT NULL DEFAULT 'active',
    `units_json`        TEXT         NOT NULL,
    `rewards_json`      TEXT         NOT NULL,
    `result_json`       TEXT         NULL,
    `factor`            DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    `success_pct`       TINYINT UNSIGNED NOT NULL DEFAULT 90,
    `loss_pct`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `fail_loss_pct`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `cooldown_wt`       INT UNSIGNED NOT NULL DEFAULT 0,
    `ticks_total`       INT UNSIGNED NOT NULL,
    `ticks_remaining`   INT UNSIGNED NOT NULL,
    `started_wt`        INT UNSIGNED NOT NULL DEFAULT 0,
    `finished_wt`       INT UNSIGNED NULL,
    `cooldown_until_wt` INT UNSIGNED NULL,
    `started_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at`       DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pm_player` (`player_id`, `status`),
    KEY `idx_pm_key` (`player_id`, `mission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `fleets` MODIFY `status` ENUM('home','outbound','defending','returning','mission') NOT NULL DEFAULT 'home';

ALTER TABLE `player_missions`
    ADD COLUMN IF NOT EXISTS `fleet_slot`        TINYINT UNSIGNED NULL AFTER `status`,
    ADD COLUMN IF NOT EXISTS `cargo_pct`         TINYINT UNSIGNED NOT NULL DEFAULT 100 AFTER `fleet_slot`,
    ADD COLUMN IF NOT EXISTS `cooldown_kt`       INT UNSIGNED NOT NULL DEFAULT 0 AFTER `fail_loss_pct`,
    ADD COLUMN IF NOT EXISTS `started_kt`        INT UNSIGNED NOT NULL DEFAULT 0 AFTER `finished_wt`,
    ADD COLUMN IF NOT EXISTS `finished_kt`       INT UNSIGNED NULL AFTER `started_kt`,
    ADD COLUMN IF NOT EXISTS `cooldown_until_kt` INT UNSIGNED NULL AFTER `finished_kt`;

UPDATE `player_missions` SET `cooldown_kt` = CEIL(`cooldown_wt` / 4);
UPDATE `player_missions`
   SET `ticks_remaining` = CEIL(`ticks_remaining` / 4), `ticks_total` = GREATEST(1, CEIL(`ticks_total` / 4)),
       `started_kt` = (SELECT COALESCE(MAX(`tick_number`), 0) FROM `tick_log` WHERE `type` = 'kt')
 WHERE `status` = 'active';
UPDATE `player_missions`
   SET `cooldown_until_kt` = (SELECT COALESCE(MAX(`tick_number`), 0) FROM `tick_log` WHERE `type` = 'kt')
       + CEIL(GREATEST(0, CAST(`cooldown_until_wt` AS SIGNED) - (SELECT COALESCE(MAX(`tick_number`), 0) FROM `tick_log` WHERE `type` = 'wt')) / 4)
 WHERE `status` <> 'active' AND `cooldown_until_wt` IS NOT NULL;

ALTER TABLE `player_missions` DROP COLUMN IF EXISTS `cooldown_wt`, DROP COLUMN IF EXISTS `cooldown_until_wt`;
