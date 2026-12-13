-- =============================================================================
-- DIE EWIGEN – Portal-DB Schema
--
-- Wird von install/install.php (CLI) und install/web_install.php (Web)
-- eingespielt. Enthält alle Portal-Tabellen idempotent (CREATE TABLE IF NOT
-- EXISTS) inkl. Primary-Key, Indizes, Foreign-Keys und AUTO_INCREMENT.
--
-- Statische Daten:
--   * techtree_categories (21 Standard-Kategorien) werden hier mit-geseedet.
--   * techtree_items werden separat über techtree_seed.sql eingespielt.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- Accounts
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `accounts` (
    `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`       VARCHAR(32)  NOT NULL,
    `email`          VARCHAR(255) NOT NULL,
    `email_verified_at`   DATETIME DEFAULT NULL,
    `privacy_accepted_at` DATETIME DEFAULT NULL,
    `password_hash`  VARCHAR(255) NOT NULL,
    `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login`     DATETIME     DEFAULT NULL,
    `is_banned`      TINYINT(1)   NOT NULL DEFAULT 0,
    `is_npc`         TINYINT(1)   NOT NULL DEFAULT 0,
    `ban_reason`     VARCHAR(255) DEFAULT NULL,
    `appbar_items`   VARCHAR(255) DEFAULT NULL,
    `totp_secret`    VARCHAR(64)  DEFAULT NULL,
    `totp_enabled`   TINYINT(1)   NOT NULL DEFAULT 0,
    `totp_last_step` BIGINT       NOT NULL DEFAULT 0,
    `totp_recovery`  TEXT         DEFAULT NULL,
    `notify_newsletter` TINYINT(1) NOT NULL DEFAULT 0,
    `notify_round`   TINYINT(1)   NOT NULL DEFAULT 0,
    `notify_attack_mail`    TINYINT(1)   NOT NULL DEFAULT 0,
    `notify_attack_push`    TINYINT(1)   NOT NULL DEFAULT 0,
    `notify_attack_offline` TINYINT(1)   NOT NULL DEFAULT 1,
    `notify_discord_webhook` VARCHAR(255) DEFAULT NULL,
    `notify_push_battle`    TINYINT(1)   NOT NULL DEFAULT 0,
    `notify_push_hyperfunk` TINYINT(1)   NOT NULL DEFAULT 0,
    `notify_push_mention`   TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_username` (`username`),
    UNIQUE KEY `uq_email`    (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Sessions (DB-Session-Handler: src/Core/DbSessionHandler.php)
--   account_id ist NULL vor dem Login (anonyme Session mit CSRF-Token etc.)
--   payload    enthält die serialisierte $_SESSION-Map
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sessions` (
    `id`         VARCHAR(128)  NOT NULL,
    `account_id` INT UNSIGNED  DEFAULT NULL,
    `ip_address` VARCHAR(45)   DEFAULT NULL,
    `user_agent` VARCHAR(255)  DEFAULT NULL,
    `payload`    LONGBLOB      DEFAULT NULL,
    `created_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `expires_at` DATETIME      NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_account` (`account_id`),
    KEY `idx_expires` (`expires_at`),
    CONSTRAINT `fk_sessions_account` FOREIGN KEY (`account_id`)
        REFERENCES `accounts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Server-Registry
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `servers` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug`          VARCHAR(32)  NOT NULL,
    `name`          VARCHAR(64)  NOT NULL,
    `galaxy_name`   VARCHAR(64)  NOT NULL,
    `type`          ENUM('production','dev') NOT NULL DEFAULT 'production',
    `status`        ENUM('active','closed','maintenance','finished','relocation')
                                 NOT NULL DEFAULT 'active',
    `db_name`       VARCHAR(64)  NOT NULL,
    `visible`       TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`    INT          NOT NULL DEFAULT 0,
    `registration`  ENUM('open','invite','closed') NOT NULL DEFAULT 'open',
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ticks_enabled` TINYINT(1)   NOT NULL DEFAULT 1
        COMMENT '1 = Ticks laufen, 0 = Ticks gestoppt (z.B. Rundenende)',
    `battleround_active`               TINYINT(1)        NOT NULL DEFAULT 0,
    `battleround_start_at`             DATETIME          DEFAULT NULL,
    `battleround_end_at`               DATETIME          DEFAULT NULL,
    `next_round_start_at`              DATETIME          DEFAULT NULL,
    `auto_battleround_hours_after_end` SMALLINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_slug`    (`slug`),
    UNIQUE KEY `uq_db_name` (`db_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Server-Konfiguration (Key-Value pro Server)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `server_config` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`    INT UNSIGNED NOT NULL,
    `config_key`   VARCHAR(64)  NOT NULL,
    `config_value` TEXT         NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_server_config` (`server_id`, `config_key`),
    CONSTRAINT `fk_config_server` FOREIGN KEY (`server_id`)
        REFERENCES `servers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Server-Mitgliedschaft (Account ↔ Server)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `server_members` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id`       INT UNSIGNED NOT NULL,
    `server_id`        INT UNSIGNED NOT NULL,
    `joined_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `next_player_name` VARCHAR(32)  DEFAULT NULL,
    `next_race`        ENUM('eternal','ishtar','ktharr','ztahara') DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_member` (`account_id`, `server_id`),
    KEY `fk_member_server` (`server_id`),
    CONSTRAINT `fk_member_account` FOREIGN KEY (`account_id`)
        REFERENCES `accounts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_member_server`  FOREIGN KEY (`server_id`)
        REFERENCES `servers` (`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Admin-Rollen (super_admin, server_admin, supporter)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_roles` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `role`       ENUM('super_admin','server_admin','supporter') NOT NULL DEFAULT 'server_admin',
    `server_id`  INT UNSIGNED DEFAULT NULL,
    `granted_by` INT UNSIGNED DEFAULT NULL,
    `granted_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_account_role` (`account_id`, `role`),
    KEY `fk_role_server`   (`server_id`),
    CONSTRAINT `fk_role_account` FOREIGN KEY (`account_id`)
        REFERENCES `accounts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_role_server`  FOREIGN KEY (`server_id`)
        REFERENCES `servers` (`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Ankündigungen (Kristallpalast)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `announcements` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`  INT UNSIGNED DEFAULT NULL COMMENT 'NULL = gilt für alle Server',
    `account_id` INT UNSIGNED NOT NULL    COMMENT 'Erstellt von (Admin)',
    `subject`    VARCHAR(128) NOT NULL,
    `body`       TEXT         NOT NULL,
    `is_pinned`  TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_server`  (`server_id`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Sanktionen (Hyperfunk-Bann, Zwangsurlaub)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sanctions` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id`    INT UNSIGNED NOT NULL,
    `server_id`     INT UNSIGNED DEFAULT NULL,
    `player_id`     INT UNSIGNED DEFAULT NULL COMMENT 'ID in der Server-DB',
    `sanctioned_by` INT UNSIGNED NOT NULL,
    `type`          ENUM('hyperfunk_ban','vacation') NOT NULL,
    `reason`        TEXT         DEFAULT NULL,
    `starts_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ends_at`       DATETIME     DEFAULT NULL,
    `lifted_at`     DATETIME     DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `account_id` (`account_id`),
    KEY `server_id`  (`server_id`, `player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Account-Aktionsprotokoll (Logins, Logouts)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `account_log` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `action`     VARCHAR(64)  NOT NULL,
    `details`    JSON         DEFAULT NULL,
    `ip_address` VARCHAR(45)  DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_account_time` (`account_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Opt-In/Reset-Tokens, Passkeys, Mail-Warteschlange
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Techtree-Kategorien (Anzeigegruppen für Gebäude/Forschung)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `techtree_categories` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type`       ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL,
    `key`        VARCHAR(32)  NOT NULL,
    `label`      VARCHAR(64)  NOT NULL,
    `color`      VARCHAR(32)  NOT NULL DEFAULT 'var(--text-dim)',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `active`     TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_type_key` (`type`, `key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Statischer Seed (idempotent dank UNIQUE und INSERT IGNORE)
INSERT IGNORE INTO `techtree_categories` (`type`, `key`, `label`, `color`, `sort_order`, `active`) VALUES
('buildings', 'infrastructure', 'Infrastruktur',  'var(--accent)',   1, 1),
('buildings', 'production',     'Produktion',     'var(--green)',    2, 1),
('buildings', 'research',       'Forschung',      'var(--gold)',     3, 1),
('buildings', 'military',       'Militär',        'var(--red)',      4, 1),
('buildings', 'intel',          'Geheimdienst',   'var(--purple)',   5, 1),
('buildings', 'trade',          'Handel',         '#964B00',         6, 1),
('buildings', 'general',        'Allgemein',      'var(--text-dim)', 7, 1),
('buildings', 'efta',           'EFTA',           'var(--text-dim)', 99, 0),
('research',  'jaeger',         'Jäger',          'var(--accent)',   1, 1),
('research',  'jagdboot',       'Jagdboot',       'var(--green)',    2, 1),
('research',  'zerstoerer',     'Zerstörer',      'var(--gold)',     3, 1),
('research',  'kreuzer',        'Kreuzer',        'var(--red)',      4, 1),
('research',  'schlachter',     'Schlachter',     'var(--purple)',   5, 1),
('research',  'research',       'Allgemein',      'var(--text-dim)', 6, 1),
('research',  'general',        'Sonstiges',      'var(--text-dim)', 7, 1),
('research',  'cyborg',         'Cyborg',         'var(--text-dim)', 8, 1),
('research',  'military',       'Militär',        'var(--red)',     10, 1),
('research',  'infrastructure', 'Infrastruktur',  'var(--gold)',    20, 1),
('research',  'production',     'Produktion',     'var(--accent)',  30, 1),
('research',  'intel',          'Geheimdienst',   '#8e44ad',        40, 1),
('intel',            'general', 'Allgemein', '#8e44ad',         1, 1),
('sector_buildings', 'general', 'Allgemein', 'var(--text-dim)', 1, 1),
('sector_artifacts', 'general', 'Allgemein', 'var(--gold)',     1, 1);

-- -----------------------------------------------------------------------------
-- Techtree-Items (Gebäude, Forschung, Schiffe, Verteidigung)
-- Tabellenstruktur hier - Daten werden über techtree_seed.sql geladen.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `techtree_items` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category`     ENUM('buildings','research','ships','defenses','intel','sector_buildings','sector_artifacts') NOT NULL,
    `key`          VARCHAR(64)  NOT NULL,
    `general_name` VARCHAR(64)  NOT NULL,
    `race_names`   JSON         NOT NULL,
    `race_costs`   JSON         DEFAULT NULL,
    `race_ticks`   JSON         DEFAULT NULL,
    `base_cost`    JSON         NOT NULL,
    `build_ticks`  SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `sub_category` VARCHAR(32)  NOT NULL DEFAULT 'general',
    `effects`      JSON         NOT NULL,
    `requires`     JSON         NOT NULL,
    `description`  TEXT         DEFAULT NULL,
    `stats`        JSON         DEFAULT NULL,
    `race_stats`   JSON         DEFAULT NULL,
    `active`       TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_category_key` (`category`, `key`),
    KEY `idx_category` (`category`, `active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Missionskatalog (Admin → Missionen; Standardmissionen legt Missions.php an)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `missions` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key`           VARCHAR(48)  NOT NULL,
    `name`          VARCHAR(96)  NOT NULL,
    `icon`          VARCHAR(16)  NOT NULL DEFAULT '◎',
    `description`   TEXT         NULL,
    `duration_kt`   INT UNSIGNED NOT NULL DEFAULT 10,
    `cooldown_kt`   INT UNSIGNED NOT NULL DEFAULT 30,
    `success_pct`   TINYINT UNSIGNED NOT NULL DEFAULT 90,
    `loss_pct`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `fail_loss_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `min_round_wt`  INT UNSIGNED NOT NULL DEFAULT 0,
    `cargo`         INT UNSIGNED NOT NULL DEFAULT 0,
    `units`         TEXT         NOT NULL,
    `rewards`       TEXT         NOT NULL,
    `active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`    INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_mission_key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fortschrittsbelohnungen (Admin → Fortschritt, Core/ProgressRewards.php)
CREATE TABLE IF NOT EXISTS `progress_goals` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `metric`      VARCHAR(32)  NOT NULL,
    `name`        VARCHAR(96)  NOT NULL,
    `description` TEXT         NULL,
    `stages`      TEXT         NOT NULL,
    `active`      TINYINT(1)   NOT NULL DEFAULT 1,
    `sort_order`  INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Live-Chat: serverübergreifend + Ignorierliste (Core/Chat.php)
-- -----------------------------------------------------------------------------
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

-- Tick-Protokoll + Taktung (Core/TickLog.php)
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

-- -----------------------------------------------------------------------------
-- Feedback (Core\Feedback) + Umfragen (Core\Polls)
-- -----------------------------------------------------------------------------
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

-- Vorlagen für Schiffs-/Turmwerte (Core\UnitTemplates; vordefinierte Vorlagen legt ensure() an)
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

-- -----------------------------------------------------------------------------
-- Angriffswarnungen: Push-Geräte + Warteschlange (src/Core/AttackNotify.php, WebPush.php)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Ruhmeshalle: Rundenrückblick (src/Core/RoundRecap.php)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `round_history` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `server_id`     INT UNSIGNED NOT NULL,
    `server_name`   VARCHAR(64)  NOT NULL,
    `round_no`      INT UNSIGNED NOT NULL DEFAULT 1,
    `started_at`    DATETIME     NOT NULL,
    `ended_at`      DATETIME     NOT NULL,
    `end_reason`    VARCHAR(16)  NOT NULL DEFAULT 'erhabener',
    `wt_count`      INT UNSIGNED NOT NULL DEFAULT 0,
    `player_count`  INT UNSIGNED NOT NULL DEFAULT 0,
    `winner_name`   VARCHAR(32)  DEFAULT NULL,
    `winner_race`   VARCHAR(16)  DEFAULT NULL,
    `winner_account_id` INT UNSIGNED DEFAULT NULL,
    `data`          LONGTEXT     NOT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_round` (`server_id`, `started_at`),
    KEY `idx_ended` (`ended_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `round_results` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `round_id`    INT UNSIGNED NOT NULL,
    `account_id`  INT UNSIGNED DEFAULT NULL,
    `player_name` VARCHAR(32)  NOT NULL,
    `race`        VARCHAR(16)  NOT NULL,
    `rank_no`     INT UNSIGNED NOT NULL,
    `points`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `collectors`  INT UNSIGNED NOT NULL DEFAULT 0,
    `alliance_tag` VARCHAR(8)  DEFAULT NULL,
    `is_winner`   TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_round` (`round_id`, `rank_no`),
    KEY `idx_account` (`account_id`),
    CONSTRAINT `fk_rr_round`   FOREIGN KEY (`round_id`)   REFERENCES `round_history` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rr_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
