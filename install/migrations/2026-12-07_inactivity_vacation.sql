-- @target: server
-- =============================================================================
-- Inaktive Accounts: Urlaubsmodus „wegen Inaktivität“ (sofort beendbar) + Sektor 1.
-- Die Schwelle steht in server_config.inactivity_days (Default 14, 0 = aus).
-- =============================================================================

ALTER TABLE `players`
    ADD COLUMN IF NOT EXISTS `vacation_inactive` TINYINT(1) NOT NULL DEFAULT 0 AFTER `deletion_relocated`;
