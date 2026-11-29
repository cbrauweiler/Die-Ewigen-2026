-- @target: portal
-- =============================================================================
-- Migration: DB-Session-Handler
--
-- Die `sessions`-Tabelle wird vom neuen DbSessionHandler
-- (src/Core/DbSessionHandler.php) als echter PHP-Session-Store benutzt,
-- statt nur als Audit-Log. Damit greift nicht mehr PHPs
-- `session.gc_maxlifetime` (Default 1440s = 24 min), sondern die tatsächliche
-- Cookie-Lifetime aus config/portal.php (Default 7 Tage), sliding bei jeder Aktivität.
--
-- Änderungen:
--   * account_id NULLABLE (anonyme Pre-Login-Session)
--   * payload    LONGBLOB (serialisierte $_SESSION)
--   * updated_at DATETIME (sliding-expiry / Audit)
--
-- Auf der Portal-DB ausführen.
-- =============================================================================

-- Alte Audit-Rows haben keinen payload → können nicht weiterverwendet werden.
-- Alle aktiven Sessions werden invalidiert, alle User müssen sich neu einloggen.
DELETE FROM `sessions`;

ALTER TABLE `sessions`
    MODIFY COLUMN `account_id` INT UNSIGNED DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `payload`    LONGBLOB DEFAULT NULL AFTER `user_agent`,
    ADD COLUMN IF NOT EXISTS `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;
