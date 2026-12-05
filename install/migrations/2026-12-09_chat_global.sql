-- @target: portal
-- =============================================================================
-- Live-Chat: serverübergreifender Kanal + Ignorierliste je Account (src/Core/Chat.php)
-- =============================================================================
CREATE TABLE IF NOT EXISTS `chat_global` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`   INT UNSIGNED NOT NULL,
    `server_tag`  VARCHAR(32)  NOT NULL,
    `account_id`  INT UNSIGNED NOT NULL,
    `player_name` VARCHAR(64)  NOT NULL,
    `message`     VARCHAR(500) NOT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at`  DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_chatg_account` (`account_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_ignore` (
    `account_id`         INT UNSIGNED NOT NULL,
    `ignored_account_id` INT UNSIGNED NOT NULL,
    `ignored_name`       VARCHAR(64)  NOT NULL DEFAULT '',
    `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`account_id`, `ignored_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
