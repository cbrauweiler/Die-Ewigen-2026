-- @target: portal
-- Feedback-Formular (Core\Feedback) und Umfragen (Core\Polls). Beide Klassen legen die
-- Tabellen auch selbst an; die Migration hält den Schemastand fest.
CREATE TABLE IF NOT EXISTS `feedback` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `server_id`  INT UNSIGNED NULL,
    `type`       VARCHAR(10)  NOT NULL DEFAULT 'bug',
    `subject`    VARCHAR(120) NOT NULL,
    `message`    TEXT         NOT NULL,
    `page`       VARCHAR(255) NULL,
    `user_agent` VARCHAR(255) NULL,
    `status`     VARCHAR(10)  NOT NULL DEFAULT 'new',
    `reply`      TEXT         NULL,
    `replied_by` INT UNSIGNED NULL,
    `replied_at` DATETIME     NULL,
    `created_at` DATETIME     NOT NULL,
    `updated_at` DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_feedback_account` (`account_id`, `created_at`),
    KEY `idx_feedback_status` (`status`, `created_at`),
    CONSTRAINT `fk_feedback_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `polls` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`   INT UNSIGNED NULL,
    `question`    VARCHAR(200) NOT NULL,
    `description` TEXT         NULL,
    `options`     JSON         NOT NULL,
    `multi`       TINYINT(1)   NOT NULL DEFAULT 0,
    `results`     VARCHAR(10)  NOT NULL DEFAULT 'vote',
    `ends_at`     DATETIME     NULL,
    `closed_at`   DATETIME     NULL,
    `created_by`  INT UNSIGNED NULL,
    `created_at`  DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_polls_server` (`server_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `poll_votes` (
    `poll_id`    INT UNSIGNED     NOT NULL,
    `account_id` INT UNSIGNED     NOT NULL,
    `option_idx` TINYINT UNSIGNED NOT NULL,
    `created_at` DATETIME         NOT NULL,
    PRIMARY KEY (`poll_id`, `account_id`, `option_idx`),
    KEY `idx_poll_votes_account` (`account_id`),
    CONSTRAINT `fk_poll_votes_poll` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_poll_votes_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
