-- =============================================================================
-- DIE EWIGEN – Server-DB Schema
--
-- Wird beim Anlegen eines neuen Servers von Server::create() pro Server-DB
-- eingespielt. Enthält alle 34 Tabellen idempotent (CREATE TABLE IF NOT
-- EXISTS) inkl. Primary-Key, Indizes, Foreign-Keys und Sektor-Seed.
--
-- Reihenfolge: zuerst Eltern-Tabellen (sectors, players, systems), dann
-- abhängige Tabellen, dann Sektor-Seed (Sektor 1 = "Start Sektor").
-- =============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- Sektoren – muss vor players + systems angelegt werden
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sectors` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `number`            INT UNSIGNED NOT NULL,
    `sector_name`       VARCHAR(64)  DEFAULT NULL,
    `commander_id`      INT UNSIGNED DEFAULT NULL,
    `base_commander_id` INT UNSIGNED DEFAULT NULL,
    `tax_pct`           TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `total_points`      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `player_count`      INT UNSIGNED NOT NULL DEFAULT 0,
    `sphere_code`       VARCHAR(8)   DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_number` (`number`),
    UNIQUE KEY `uq_sphere_code` (`sphere_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Spieler
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `players` (
    `id`                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id`               INT UNSIGNED NOT NULL,
    `player_name`              VARCHAR(32)  NOT NULL DEFAULT '',
    `is_npc`                   TINYINT(1)   NOT NULL DEFAULT 0,
    `relocation_pending`       TINYINT(1)   NOT NULL DEFAULT 0,
    `race`                     ENUM('eternal','ishtar','ktharr','ztahara') NOT NULL,
    `points`                   BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `rank_label`               VARCHAR(32)  NOT NULL DEFAULT 'Omega',
    `sector_id`                INT UNSIGNED DEFAULT NULL,
    `created_at`               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_active`              DATETIME     DEFAULT NULL,
    `vacation_until`           DATETIME     DEFAULT NULL,
    `vacation_started_at`      DATETIME     DEFAULT NULL,
    `deletion_at`              DATETIME     DEFAULT NULL,
    `deletion_relocated`       TINYINT(1)   NOT NULL DEFAULT 0,
    `vacation_inactive`        TINYINT(1)   NOT NULL DEFAULT 0,
    `option_hide_blocked`      TINYINT(1)   NOT NULL DEFAULT 0,
    `option_hide_built`        TINYINT(1)   NOT NULL DEFAULT 0,
    `option_energy_ui`         VARCHAR(16)  NOT NULL DEFAULT 'modern',
    `defense_xp`               INT UNSIGNED NOT NULL DEFAULT 0,
    `hyperfunk_banned_until`   DATETIME     DEFAULT NULL,
    `war_artifacts`            INT UNSIGNED NOT NULL DEFAULT 0,
    `collectors_stolen`        INT UNSIGNED NOT NULL DEFAULT 0,
    `sphere_moved_at`          DATETIME     DEFAULT NULL,
    `ally_gift_day`            DATE         DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_account` (`account_id`),
    KEY `idx_sector` (`sector_id`),
    KEY `idx_is_npc` (`is_npc`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Systeme (1 System = 1 Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `systems` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sector_id`     INT UNSIGNED NOT NULL,
    `system_number` INT UNSIGNED NOT NULL DEFAULT 0,
    `player_id`     INT UNSIGNED DEFAULT NULL,
    `joined_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_player` (`player_id`),
    KEY `idx_sector` (`sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Ressourcen (pro Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `resources` (
    `player_id` INT UNSIGNED  NOT NULL,
    `multiplex` DECIMAL(20,4) NOT NULL DEFAULT 0,
    `dyharra`   DECIMAL(20,4) NOT NULL DEFAULT 0,
    `iradium`   DECIMAL(20,4) NOT NULL DEFAULT 0,
    `eternium`  DECIMAL(20,4) NOT NULL DEFAULT 0,
    `tronic`    DECIMAL(20,4) NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Kollektoren
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `collectors` (
    `player_id` INT UNSIGNED NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Wandler
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `converters` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`       INT UNSIGNED NOT NULL,
    `type`            ENUM('standard','advanced') NOT NULL DEFAULT 'standard',
    `active_resource` ENUM('multiplex','dyharra','iradium','eternium') DEFAULT NULL,
    `energy_share`    DECIMAL(5,4) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_player` (`player_id`),
    UNIQUE KEY `uq_player_res` (`player_id`, `active_resource`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Gebäude (Spieler-Inventar)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `buildings` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`     INT UNSIGNED NOT NULL,
    `building_type` VARCHAR(64)  NOT NULL,
    `level`         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_building` (`player_id`, `building_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Bau-Warteschlange (Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `build_queue` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`       INT UNSIGNED NOT NULL,
    `type`            ENUM('building','research','ship','defense','collector','converter','probe','agent') NOT NULL,
    `item_type`       VARCHAR(64)  NOT NULL,
    `level_target`    SMALLINT UNSIGNED DEFAULT NULL,
    `quantity`        INT UNSIGNED NOT NULL DEFAULT 1,
    `ticks_total`     SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `ticks_remaining` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `started_at`      DATETIME     NOT NULL,
    `finishes_at`     DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_queue` (`player_id`, `finishes_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Forschung (Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `research` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`     INT UNSIGNED NOT NULL,
    `research_type` VARCHAR(64)  NOT NULL,
    `level`         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_research` (`player_id`, `research_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Schiffe (Bestand pro Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ships` (
    `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id` INT UNSIGNED NOT NULL,
    `ship_type` VARCHAR(64)  NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ship` (`player_id`, `ship_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Verteidigungsanlagen
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `defenses` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`    INT UNSIGNED NOT NULL,
    `defense_type` VARCHAR(64)  NOT NULL,
    `quantity`     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_defense` (`player_id`, `defense_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Flotten (4 Slots pro Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `fleets` (
    `id`                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`              INT UNSIGNED NOT NULL,
    `slot_number`            TINYINT      NOT NULL DEFAULT 1,
    `status`                 ENUM('home','outbound','defending','returning','mission') NOT NULL DEFAULT 'home',
    `mission`                ENUM('attack','defend','return') DEFAULT NULL,
    `defend_ticks`           TINYINT UNSIGNED DEFAULT NULL,
    `defend_ticks_remaining` TINYINT UNSIGNED DEFAULT NULL,
    `detected`               TINYINT(1)   NOT NULL DEFAULT 0,
    `target_player_id`       INT UNSIGNED DEFAULT NULL,
    `ships_json`             JSON         NOT NULL,
    `arrives_in_ticks`       TINYINT UNSIGNED DEFAULT NULL,
    `ticks_total`            TINYINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_slot` (`player_id`, `slot_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kommandanten-Erfahrung je Flotte (Core\Commander, Original komatt/komdef)
CREATE TABLE IF NOT EXISTS `fleet_xp` (
    `player_id`   INT UNSIGNED NOT NULL,
    `slot_number` TINYINT      NOT NULL,
    `att_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
    `def_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`, `slot_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Kampfberichte
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `battle_reports` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attacker_id`       INT UNSIGNED NOT NULL,
    `defender_id`       INT UNSIGNED DEFAULT NULL,
    `attacker_fleet_id` INT UNSIGNED DEFAULT NULL,
    `defender_fleet_id` INT UNSIGNED DEFAULT NULL,
    `winner`            ENUM('attacker','defender','draw') DEFAULT NULL,
    `collectors_stolen` INT UNSIGNED NOT NULL DEFAULT 0,
    `result_json`       JSON         NOT NULL,
    `happened_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attacker` (`attacker_id`),
    KEY `idx_defender` (`defender_id`),
    KEY `idx_time`     (`happened_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Erhabener (Sieg-Tracking)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `erhabener` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`     INT UNSIGNED NOT NULL,
    `wts_remaining` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `active`        TINYINT(1)   NOT NULL DEFAULT 1,
    `started_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_active`           (`active`),
    KEY `fk_erhabener_player` (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Hyperfunk (Spieler-zu-Spieler-Nachrichten)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `hyperfunk` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sender_id`       INT UNSIGNED NOT NULL,
    `sender_sector`   SMALLINT UNSIGNED DEFAULT NULL,
    `sender_system`   SMALLINT UNSIGNED DEFAULT NULL,
    `receiver_id`     INT UNSIGNED NOT NULL,
    `receiver_sector` SMALLINT UNSIGNED DEFAULT NULL,
    `receiver_system` SMALLINT UNSIGNED DEFAULT NULL,
    `subject`         VARCHAR(128) NOT NULL,
    `body`            TEXT         NOT NULL,
    `thread_id`       INT UNSIGNED DEFAULT NULL,
    `folder`          ENUM('inbox','sector','alliance') NOT NULL DEFAULT 'inbox',
    `is_read`         TINYINT(1)   NOT NULL DEFAULT 0,
    `sent_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at`      DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_receiver_unread` (`receiver_id`, `is_read`),
    KEY `idx_sender`          (`sender_id`),
    KEY `idx_thread`          (`thread_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- System-Nachrichten (an Spieler)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `messages` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`  INT UNSIGNED NOT NULL,
    `type`       VARCHAR(20)  NOT NULL DEFAULT 'system',
    `subject`    VARCHAR(128) NOT NULL,
    `body`       TEXT         NOT NULL,
    `is_read`    TINYINT(1)   NOT NULL DEFAULT 0,
    `sent_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at` DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_unread` (`player_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Allianzen
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `alliances` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(64)  NOT NULL,
    `tag`         VARCHAR(8)   NOT NULL,
    `founder_id`  INT UNSIGNED NOT NULL,
    `description` TEXT         DEFAULT NULL,
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `tronic_depot` INT UNSIGNED NOT NULL DEFAULT 0,
    `tronic_goal`  INT UNSIGNED NOT NULL DEFAULT 0,
    `artifacts`    INT UNSIGNED NOT NULL DEFAULT 0,
    `relevance`    INT UNSIGNED NOT NULL DEFAULT 0,
    `job_type`     VARCHAR(20)  DEFAULT NULL,
    `job_goal`     BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `job_progress` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `job_wt_left`  INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_name` (`name`),
    UNIQUE KEY `uq_tag`  (`tag`),
    KEY `fk_alliance_founder` (`founder_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_members` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alliance_id` INT UNSIGNED NOT NULL,
    `player_id`   INT UNSIGNED NOT NULL,
    `role`        ENUM('founder','co_leader','fleet_admin','member') NOT NULL DEFAULT 'member',
    `joined_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `tronic_paid` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_player`     (`player_id`),
    KEY `fk_am_alliance`       (`alliance_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_requests` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alliance_id` INT UNSIGNED NOT NULL,
    `player_id`   INT UNSIGNED NOT NULL,
    `message`     VARCHAR(255) DEFAULT NULL,
    `status`      ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_req`   (`alliance_id`, `player_id`),
    KEY `fk_req_player` (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_projects` (
    `alliance_id` INT UNSIGNED NOT NULL,
    `project_key` VARCHAR(20)  NOT NULL,
    `level`       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`alliance_id`, `project_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_history` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alliance_id` INT UNSIGNED NOT NULL,
    `kind`        VARCHAR(20)  NOT NULL,
    `text`        VARCHAR(255) NOT NULL,
    `created_at`  DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_alliance` (`alliance_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `alliance_diplomacy` (
    `id`                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `alliance_id`        INT UNSIGNED NOT NULL,
    `target_alliance_id` INT UNSIGNED NOT NULL,
    `type`               ENUM('treaty','war') NOT NULL,
    `initiated_by`       INT UNSIGNED NOT NULL,
    `accepted`           TINYINT(1)   NOT NULL DEFAULT 0,
    `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `peace_requested_by` INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_diplo`         (`alliance_id`, `target_alliance_id`, `type`),
    KEY `fk_diplo_target`         (`target_alliance_id`),
    KEY `fk_diplo_initiator`      (`initiated_by`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Geheimdienst
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `intel_probes` (
    `player_id` INT UNSIGNED NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intel_agents` (
    `player_id` INT UNSIGNED NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intel_missions` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `attacker_id`  INT UNSIGNED NOT NULL,
    `target_id`    INT UNSIGNED NOT NULL,
    `mission`      VARCHAR(24)  NOT NULL,
    `agents_sent`  SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `success`      TINYINT(1)   DEFAULT NULL,
    `agents_lost`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `executed_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attacker` (`attacker_id`),
    KEY `idx_target`   (`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `intel_reports` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `owner_id`    INT UNSIGNED NOT NULL,
    `target_id`   INT UNSIGNED NOT NULL,
    `type`        VARCHAR(24)  NOT NULL,
    `data`        JSON         NOT NULL,
    `gathered_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_owner_target_type` (`owner_id`, `target_id`, `type`),
    KEY `idx_owner`        (`owner_id`),
    KEY `fk_report_target` (`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- -----------------------------------------------------------------------------
-- Sektor-Politik
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sector_resources` (
    `sector_id`  INT UNSIGNED  NOT NULL,
    `multiplex`  DECIMAL(20,4) NOT NULL DEFAULT 0,
    `dyharra`    DECIMAL(20,4) NOT NULL DEFAULT 0,
    `iradium`    DECIMAL(20,4) NOT NULL DEFAULT 0,
    `eternium`   DECIMAL(20,4) NOT NULL DEFAULT 0,
    `tronic`     DECIMAL(20,4) NOT NULL DEFAULT 0,
    `updated_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_buildings` (
    `sector_id`    INT UNSIGNED NOT NULL,
    `building_key` VARCHAR(64)  NOT NULL,
    `built_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`sector_id`, `building_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_build_queue` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sector_id`       INT UNSIGNED NOT NULL,
    `type`            ENUM('building','ship','probe') NOT NULL,
    `item_key`        VARCHAR(64)  DEFAULT NULL,
    `quantity`        INT UNSIGNED NOT NULL DEFAULT 1,
    `ticks_total`     SMALLINT UNSIGNED NOT NULL,
    `ticks_remaining` SMALLINT UNSIGNED NOT NULL,
    `started_by`      INT UNSIGNED DEFAULT NULL,
    `started_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sector_type` (`sector_id`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_ships` (
    `sector_id` INT UNSIGNED NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_probes` (
    `sector_id` INT UNSIGNED NOT NULL,
    `quantity`  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_probe_reports` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sector_id`        INT UNSIGNED NOT NULL,
    `target_sector_id` INT UNSIGNED NOT NULL,
    `target_resources` JSON         DEFAULT NULL,
    `target_ships`     INT UNSIGNED NOT NULL DEFAULT 0,
    `target_buildings` JSON         DEFAULT NULL,
    `detected`         TINYINT(1)   NOT NULL DEFAULT 0,
    `launched_by`      INT UNSIGNED DEFAULT NULL,
    `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_sector_time` (`sector_id`, `created_at`),
    KEY `fk_spr_target`   (`target_sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_fleets` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `origin_sector_id` INT UNSIGNED NOT NULL,
    `target_sector_id` INT UNSIGNED NOT NULL,
    `quantity`         INT UNSIGNED NOT NULL,
    `status`           ENUM('outbound','returning') NOT NULL DEFAULT 'outbound',
    `ticks_remaining`  SMALLINT UNSIGNED NOT NULL,
    `ticks_total`      SMALLINT UNSIGNED NOT NULL,
    `launched_by`      INT UNSIGNED DEFAULT NULL,
    `launched_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_origin` (`origin_sector_id`),
    KEY `idx_target` (`target_sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sektorartefakte: laufen pro Server, springen zwischen Sektoren.
-- Mehrere Instanzen pro Artefakt-Key sind nicht erlaubt (UNIQUE artifact_key).
-- Die Effekte stehen im Techtree (techtree_items.effects), nicht hier.
CREATE TABLE IF NOT EXISTS `sector_artifacts` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `artifact_key`    VARCHAR(64)  NOT NULL,
    `sector_id`       INT UNSIGNED NOT NULL,
    `ticks_in_sector` INT UNSIGNED NOT NULL DEFAULT 0,
    `spawned_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_jump_at`    DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_artifact_key` (`artifact_key`),
    KEY `idx_sector` (`sector_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sector_votes` (
    `sector_id`           INT UNSIGNED NOT NULL,
    `voter_player_id`     INT UNSIGNED NOT NULL,
    `candidate_player_id` INT UNSIGNED NOT NULL,
    `voted_at`            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`sector_id`, `voter_player_id`),
    KEY `idx_candidate`        (`sector_id`, `candidate_player_id`),
    KEY `fk_sector_vote_voter` (`voter_player_id`),
    KEY `fk_sector_vote_cand`  (`candidate_player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Handelsangebote (öffentliches Schwarzes Brett, anonym für andere Spieler)
-- offer_*  = was der Anbieter gibt
-- want_*   = was der Anbieter dafür haben möchte
-- *_data   = JSON: {"multiplex":1000,"dyharra":500} oder {"jaeger":100,"bomber":20}
-- *_value  = berechneter Punktwert für Markt-/Limit-Prüfung
-- min_until = Stornierung erst ab diesem Zeitpunkt erlaubt (Anti-Verstecken)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `trade_offers` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`       INT UNSIGNED NOT NULL,
    `offer_type`      ENUM('resources','ships') NOT NULL,
    `offer_data`      JSON NOT NULL,
    `offer_value`     BIGINT UNSIGNED NOT NULL,
    `want_type`       ENUM('resources','ships') NOT NULL,
    `want_data`       JSON NOT NULL,
    `want_value`      BIGINT UNSIGNED NOT NULL,
    `restricted_race` ENUM('eternal','ishtar','ktharr','ztahara') DEFAULT NULL,
    `status`          ENUM('open','completed','cancelled','expired') NOT NULL DEFAULT 'open',
    `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `min_until`       DATETIME     NOT NULL,
    `expires_at`      DATETIME     NOT NULL,
    `completed_at`    DATETIME     DEFAULT NULL,
    `accepted_by`     INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_status` (`player_id`, `status`),
    KEY `idx_status_expires` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Schiff-Lieferungen (Cooldown beim Empfänger nach Trade-Annahme)
-- arrives_at = Zeitpunkt ab dem die Schiffe in ships eingebucht werden
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `trade_ship_deliveries` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`    INT UNSIGNED NOT NULL,
    `ship_type`    VARCHAR(64)  NOT NULL,
    `quantity`     INT UNSIGNED NOT NULL,
    `arrives_at`   DATETIME     NOT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `from_offer`   INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_arrives` (`player_id`, `arrives_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Audit-Log Handel
-- event: created | accepted | cancelled | expired | tax_paid | penalty_paid
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `trade_log` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `offer_id`   INT UNSIGNED NOT NULL,
    `event`      VARCHAR(32)  NOT NULL,
    `actor_id`   INT UNSIGNED DEFAULT NULL,
    `data_json`  JSON         DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_offer` (`offer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Tick-Log
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tick_log` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `type`        ENUM('wt','kt') NOT NULL,
    `tick_number` INT UNSIGNED NOT NULL,
    `executed_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `duration_ms` INT UNSIGNED DEFAULT NULL,
    `notes`       TEXT         DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_type_tick` (`type`, `tick_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Spieler-Aktionsprotokoll (für Supporter-Ansicht)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `action_log` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`  INT UNSIGNED NOT NULL,
    `action`     VARCHAR(64)  NOT NULL,
    `details`    JSON         DEFAULT NULL,
    `ip_address` VARCHAR(45)  DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_player_time` (`player_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- NPC-Persönlichkeiten (Archetyp, Tagesrhythmus, Eigenschaften) – NpcProfile
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `npc_profiles` (
    `player_id`   INT UNSIGNED     NOT NULL,
    `archetype`   VARCHAR(16)      NOT NULL,
    `rhythm`      VARCHAR(16)      NOT NULL,
    `offset_min`  SMALLINT         NOT NULL DEFAULT 0,
    `skip_pct`    TINYINT UNSIGNED NOT NULL DEFAULT 10,
    `efficiency`  TINYINT UNSIGNED NOT NULL DEFAULT 80,
    `aggression`  TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `helpfulness` TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `risk`        TINYINT UNSIGNED NOT NULL DEFAULT 50,
    `last_attack_at` DATETIME      DEFAULT NULL,
    `created_at`  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- Sektor-Seed: Sektor 1 = "Start Sektor" wird immer angelegt.
-- INSERT IGNORE → idempotent beim Wiederausführen.
-- -----------------------------------------------------------------------------
INSERT IGNORE INTO `sectors` (`id`, `number`, `sector_name`)
VALUES (1, 1, 'Start Sektor');

-- -----------------------------------------------------------------------------
-- Missionen der Spieler (Missionszentrale)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `player_missions` (
    `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`         INT UNSIGNED NOT NULL,
    `mission_key`       VARCHAR(48)  NOT NULL,
    `mission_name`      VARCHAR(96)  NOT NULL,
    `status`            VARCHAR(10)  NOT NULL DEFAULT 'active',
    `fleet_slot`        TINYINT UNSIGNED NULL,
    `cargo_pct`         TINYINT UNSIGNED NOT NULL DEFAULT 100,
    `units_json`        TEXT         NOT NULL,
    `rewards_json`      TEXT         NOT NULL,
    `result_json`       TEXT         NULL,
    `factor`            DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    `success_pct`       TINYINT UNSIGNED NOT NULL DEFAULT 90,
    `loss_pct`          TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `fail_loss_pct`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `cooldown_kt`       INT UNSIGNED NOT NULL DEFAULT 0,
    `ticks_total`       INT UNSIGNED NOT NULL,
    `ticks_remaining`   INT UNSIGNED NOT NULL,
    `started_wt`        INT UNSIGNED NOT NULL DEFAULT 0,
    `finished_wt`       INT UNSIGNED NULL,
    `started_kt`        INT UNSIGNED NOT NULL DEFAULT 0,
    `finished_kt`       INT UNSIGNED NULL,
    `cooldown_until_kt` INT UNSIGNED NULL,
    `started_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at`       DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pm_player` (`player_id`, `status`),
    KEY `idx_pm_key` (`player_id`, `mission_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Fortschrittsbelohnungen: erreichte Stufe je Ziel (Core/ProgressRewards.php)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `player_progress` (
    `player_id` INT UNSIGNED NOT NULL,
    `goal_id`   INT UNSIGNED NOT NULL,
    `stage`     INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`player_id`, `goal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Live-Chat: Sektor/Allianz/Server (Core/Chat.php)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Statistik: Verlauf (alle 6 h) + Onlinezeiten (Core/PlayerStats)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `player_stats` (
    `player_id`  INT UNSIGNED    NOT NULL,
    `taken_at`   DATETIME        NOT NULL,
    `points`     BIGINT          NOT NULL DEFAULT 0,
    `collectors` INT UNSIGNED    NOT NULL DEFAULT 0,
    `rank_pos`   SMALLINT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (`player_id`, `taken_at`),
    KEY `idx_ps_taken` (`taken_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ranglistenplätze von Sektoren (s) und Allianzen (a) je Messpunkt (Core/Ranking)
CREATE TABLE IF NOT EXISTS `rank_history` (
    `kind`     CHAR(1)           NOT NULL,
    `ref_id`   INT UNSIGNED      NOT NULL,
    `taken_at` DATETIME          NOT NULL,
    `pos`      SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (`kind`, `taken_at`, `ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `player_activity` (
    `player_id` INT UNSIGNED     NOT NULL,
    `day`       DATE             NOT NULL,
    `hour`      TINYINT UNSIGNED NOT NULL,
    `level`     TINYINT UNSIGNED NOT NULL DEFAULT 2,
    PRIMARY KEY (`player_id`, `day`, `hour`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Botschutz: Prüfungen (Captcha) je Spieler (Core\BotGuard)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bot_checks` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `player_id`    INT UNSIGNED NOT NULL,
    `reason`       VARCHAR(16)  NOT NULL,
    `detail`       VARCHAR(255) DEFAULT NULL,
    `failures`     INT UNSIGNED NOT NULL DEFAULT 0,
    `locked_until` DATETIME     DEFAULT NULL,
    `created_at`   DATETIME     NOT NULL,
    `solved_at`    DATETIME     DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_player_open` (`player_id`, `solved_at`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Botschutz: Messwerte je Spieler und Stunde (Core\BotGuard::measure)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bot_metrics` (
    `player_id`   INT UNSIGNED      NOT NULL,
    `day`         DATE              NOT NULL,
    `hour`        TINYINT UNSIGNED  NOT NULL,
    `requests`    INT UNSIGNED      NOT NULL DEFAULT 0,
    `max_per_min` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `min_cv`      SMALLINT UNSIGNED DEFAULT NULL,
    `cv_interval` INT UNSIGNED      DEFAULT NULL,
    PRIMARY KEY (`player_id`, `day`, `hour`),
    KEY `idx_day` (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Zielnotizen (src/Core/PlayerNotes.php)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `player_notes` (
    `owner_id`   INT UNSIGNED NOT NULL,
    `target_id`  INT UNSIGNED NOT NULL,
    `note`       TEXT         NOT NULL,
    `updated_at` DATETIME     NOT NULL,
    PRIMARY KEY (`owner_id`, `target_id`),
    KEY `idx_target` (`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
