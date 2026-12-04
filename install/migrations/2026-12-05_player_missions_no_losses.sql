-- @target: server
-- Laufende Missionen: Verluste ebenfalls auf 0 (Katalog siehe 2026-12-05_missions_no_losses_no_probes.sql).
-- Bereits mitgeschickte Sonden kommen unverändert zurück.

UPDATE `player_missions` SET `loss_pct` = 0, `fail_loss_pct` = 0 WHERE `status` = 'active';
