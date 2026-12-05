-- @target: server
-- =============================================================================
-- Inaktive Accounts: Urlaubsmodus „wegen Inaktivität“ (sofort beendbar) + Sektor 1.
-- Die Schwelle steht in server_config.inactivity_days (Default 14, 0 = aus).
-- Legt auch die Urlaubs-/Löschmodus-Spalten an, die sonst erst beim ersten
-- Betreten (GameController::ensurePlayerColumns) bzw. im WT entstehen – auf nie
-- gestarteten Servern fehlen sie sonst.
-- =============================================================================

ALTER TABLE `players`
    ADD COLUMN IF NOT EXISTS `last_active`         DATETIME   DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `vacation_until`      DATETIME   DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `vacation_started_at` DATETIME   DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `deletion_at`         DATETIME   DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `deletion_relocated`  TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS `vacation_inactive`   TINYINT(1) NOT NULL DEFAULT 0;
