-- @target: portal
-- Portal-Paket: Opt-In-Registrierung, Passwort vergessen, MFA (TOTP), Passkeys,
-- Benachrichtigungseinstellungen, Mail-Warteschlange.

ALTER TABLE `accounts`
    ADD COLUMN IF NOT EXISTS `email_verified_at`   DATETIME     DEFAULT NULL AFTER `email`,
    ADD COLUMN IF NOT EXISTS `privacy_accepted_at` DATETIME     DEFAULT NULL AFTER `email_verified_at`,
    ADD COLUMN IF NOT EXISTS `totp_secret`         VARCHAR(64)  DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `totp_enabled`        TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `totp_last_step`      BIGINT       NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `totp_recovery`       TEXT         DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `notify_newsletter`   TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `notify_round`        TINYINT(1)   NOT NULL DEFAULT 0;

-- Bestehende Accounts gelten als bestätigt
UPDATE `accounts` SET `email_verified_at` = `created_at` WHERE `email_verified_at` IS NULL;

CREATE TABLE IF NOT EXISTS `account_tokens` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `type`       VARCHAR(20)  NOT NULL,
    `token_hash` CHAR(64)     NOT NULL,
    `payload`    VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME     NOT NULL,
    `used_at`    DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_token` (`token_hash`),
    KEY `idx_account_type` (`account_id`, `type`),
    CONSTRAINT `fk_tokens_account` FOREIGN KEY (`account_id`)
        REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `passkeys` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id`    INT UNSIGNED NOT NULL,
    `credential_id` VARCHAR(255) NOT NULL,
    `public_key`    TEXT         NOT NULL,
    `sign_count`    INT UNSIGNED NOT NULL DEFAULT 0,
    `name`          VARCHAR(64)  NOT NULL DEFAULT 'Passkey',
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_used_at`  DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_credential` (`credential_id`),
    KEY `idx_account` (`account_id`),
    CONSTRAINT `fk_passkeys_account` FOREIGN KEY (`account_id`)
        REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mail_batches` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `kind`       VARCHAR(20)  NOT NULL,
    `subject`    VARCHAR(200) NOT NULL,
    `body`       MEDIUMTEXT   NOT NULL,
    `server_id`  INT UNSIGNED DEFAULT NULL,
    `recipients` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mail_queue` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id`   INT UNSIGNED DEFAULT NULL,
    `account_id` INT UNSIGNED DEFAULT NULL,
    `to_email`   VARCHAR(255) NOT NULL,
    `subject`    VARCHAR(200) NOT NULL,
    `body`       MEDIUMTEXT   NOT NULL,
    `headers`    TEXT         DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `send_after` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `sent_at`    DATETIME     DEFAULT NULL,
    `attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pending` (`sent_at`, `send_after`),
    KEY `idx_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
