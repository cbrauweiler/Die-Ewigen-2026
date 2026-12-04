-- @target: portal
-- =============================================================================
-- Missionen: vorerst keine Verluste, keine Spionagesonden mehr als Einsatz.
-- Betroffene Standardmissionen bekommen Ersatz-Einsatz (nur wenn noch Sonden drin).
-- =============================================================================

UPDATE `missions` SET `loss_pct` = 0, `fail_loss_pct` = 0;

UPDATE `missions`
SET `units` = '[{"type":"ship","key":"jagdboot","base":80}]',
    `description` = 'Schnelle Jagdboote vermessen unerforschte Regionen jenseits der Sektorgrenzen – und bringen manchmal Tronic mit.'
WHERE `key` = 'tiefenraum' AND `units` LIKE '%"probe"%';

UPDATE `missions`
SET `units` = '[{"type":"agent","key":"","base":5}]',
    `description` = 'Erfahrene Agenten suchen in den Hinterhöfen der Raumhäfen nach neuen Talenten.'
WHERE `key` = 'schattennetz' AND `units` LIKE '%"probe"%';

UPDATE `missions`
SET `units` = '[{"type":"ship","key":"traeger","base":4},{"type":"ship","key":"bomber","base":20}]'
WHERE `key` = 'artefaktspur' AND `units` LIKE '%"probe"%';
