-- @target: portal
-- =============================================================================
-- Migration: Missionen nach dem Original – Dauer/Abklingzeit in KT, Flottenmissionen
-- über Frachtraum statt fester Schiffslisten (src/Core/Missions.php).
--   * duration_wt/cooldown_wt → duration_kt/cooldown_kt (÷ 4 = 12-min-KT bei 3-min-WT)
--   * neues Feld cargo (benötigter Frachtraum, 0 = keine Flottenmission)
--   * Standardmissionen mit Schiffen werden zu Frachtmissionen
--   * Frachtschiff der Ishtar: 550 Frachtraum (Original), sonst 500 aus den Basis-Stats
-- =============================================================================
ALTER TABLE `missions`
    ADD COLUMN IF NOT EXISTS `duration_kt` INT UNSIGNED NOT NULL DEFAULT 10 AFTER `description`,
    ADD COLUMN IF NOT EXISTS `cooldown_kt` INT UNSIGNED NOT NULL DEFAULT 30 AFTER `duration_kt`,
    ADD COLUMN IF NOT EXISTS `cargo`       INT UNSIGNED NOT NULL DEFAULT 0  AFTER `min_round_wt`;

UPDATE `missions` SET `duration_kt` = GREATEST(1, CEIL(`duration_wt` / 4)), `cooldown_kt` = CEIL(`cooldown_wt` / 4);

UPDATE `missions` SET `cargo` = 10000, `units` = '[]', `description` = 'Ein Bergbaukonsortium braucht Frachtraum, um Erz aus einem Asteroidenfeld zu holen. Bezahlt wird in Rohstoffen.' WHERE `key` = 'bergbau_eskorte';
UPDATE `missions` SET `cargo` = 12000, `units` = '[]', `name` = 'Konvoi-Fracht', `description` = 'Ein Handelskonvoi sucht zusätzlichen Frachtraum durch umkämpften Raum. Der Lohn wird in allen vier Rohstoffen gezahlt.' WHERE `key` = 'konvoischutz';
UPDATE `missions` SET `cargo` = 8000,  `units` = '[]', `name` = 'Piratenbeute bergen', `description` = 'Ein Piratennest wurde ausgehoben – wer Frachtraum mitbringt, darf das Lager räumen. Nicht jeder kommt zurück.' WHERE `key` = 'piratennest';
UPDATE `missions` SET `cargo` = 15000, `units` = '[]', `description` = 'Nach einer alten Raumschlacht treiben Tausende Wracks im All. Je mehr Frachtraum, desto mehr Brauchbares kommt heim.' WHERE `key` = 'wrackfeld';
UPDATE `missions` SET `cargo` = 10000, `units` = '[]', `description` = 'Eine aufgegebene Kolonie hat ihre Sonnenkollektoren zurückgelassen. Sie müssen abgebaut und heimgeflogen werden.' WHERE `key` = 'kollektorfelder';
UPDATE `missions` SET `cargo` = 5000,  `units` = '[]', `name` = 'Tiefenraum-Handel', `description` = 'Händler jenseits der Sektorgrenzen zahlen in Tronic – wenn man ihnen genug Ware bringt.' WHERE `key` = 'tiefenraum';
UPDATE `missions` SET `cargo` = 20000, `units` = '[]', `name` = 'Tributlieferung', `description` = 'Eingeschüchterte Nachbarn zahlen Tribut in Tronic und Kollektoren – abholen muss man ihn selbst.' WHERE `key` = 'machtdemonstration';
UPDATE `missions` SET `cargo` = 15000, `units` = '[]' WHERE `key` = 'artefaktspur';
-- Eigene Missionen mit Schiffen: Schiffe entfallen (cleanList), Frachtraum als Ersatz
UPDATE `missions` SET `cargo` = 10000 WHERE `cargo` = 0 AND `units` LIKE '%"type":"ship"%';

ALTER TABLE `missions` DROP COLUMN IF EXISTS `duration_wt`, DROP COLUMN IF EXISTS `cooldown_wt`;

UPDATE `techtree_items` SET `race_stats` = JSON_SET(`race_stats`, '$.ishtar.cargo', 550)
 WHERE `category` = 'ships' AND `key` = 'frachter' AND JSON_CONTAINS_PATH(`race_stats`, 'one', '$.ishtar');
