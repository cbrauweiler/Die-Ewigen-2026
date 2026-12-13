-- @target: portal
-- Angriffswarnungen: Kanäle je Account (Mail, Browser-Push, Discord), Push-Geräte, Warteschlange
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_attack_mail`    TINYINT(1)   NOT NULL DEFAULT 0;
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_attack_push`    TINYINT(1)   NOT NULL DEFAULT 0;
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_attack_offline` TINYINT(1)   NOT NULL DEFAULT 1;
ALTER TABLE `accounts` ADD COLUMN IF NOT EXISTS `notify_discord_webhook` VARCHAR(255) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id`   INT UNSIGNED NOT NULL,
    `endpoint`     VARCHAR(700) NOT NULL,
    `endpoint_hash` CHAR(64)    NOT NULL,
    `p256dh`       VARCHAR(128) NOT NULL,
    `auth`         VARCHAR(64)  NOT NULL,
    `user_agent`   VARCHAR(255) DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at` DATETIME     DEFAULT NULL,
    `last_error`   VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_endpoint` (`endpoint_hash`),
    KEY `idx_account` (`account_id`),
    CONSTRAINT `fk_push_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notify_queue` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `server_id`  INT UNSIGNED NOT NULL DEFAULT 0,
    `kind`       VARCHAR(20)  NOT NULL DEFAULT 'attack',
    `title`      VARCHAR(200) NOT NULL,
    `body`       TEXT         NOT NULL,
    `url`        VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME     NOT NULL,
    `sent_at`    DATETIME     DEFAULT NULL,
    `result`     VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pending` (`sent_at`, `account_id`),
    CONSTRAINT `fk_notify_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
