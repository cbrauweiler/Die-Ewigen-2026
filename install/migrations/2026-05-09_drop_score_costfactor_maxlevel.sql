-- @target: portal
-- =============================================================================
-- Migration: Punkte werden ab sofort dynamisch aus den Baukosten berechnet.
-- Formel: (M·1 + D·2 + I·3 + E·4) / 10  (siehe \DieEwigen\Models\Techtree::calcScore)
--
-- Damit entfallen folgende Spalten aus techtree_items:
--   * score        — wird aus race_costs/base_cost berechnet
--   * cost_factor  — Legacy aus altem Level-System (immer 1.x, nie genutzt)
--   * max_level    — Legacy aus altem Level-System (immer NULL)
--
-- Auf der Portal-DB ausführen.
-- =============================================================================

ALTER TABLE `techtree_items`
    DROP COLUMN `score`,
    DROP COLUMN `cost_factor`,
    DROP COLUMN `max_level`;
