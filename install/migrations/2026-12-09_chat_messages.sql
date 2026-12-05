-- @target: server
-- =============================================================================
-- Live-Chat: Sektor-, Allianz- und Serverkanal (src/Core/Chat.php)
-- =============================================================================
CREATE TABLE IF NOT EXISTS `chat_messages` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `channel`     VARCHAR(10)  NOT NULL,
    `channel_id`  INT UNSIGNED NOT NULL DEFAULT 0,
    `player_id`   INT UNSIGNED NOT NULL,
    `account_id`  INT UNSIGNED NOT NULL DEFAULT 0,
    `player_name` VARCHAR(64)  NOT NULL,
    `message`     VARCHAR(500) NOT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at`  DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_chat_channel` (`channel`, `channel_id`, `id`),
    KEY `idx_chat_account` (`account_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
