-- @target: portal
-- Kollektor-Kosten nach dem Original (de_2.0 resource.php):
--   Multiplex = 1000 + floor(n²/20·150), Dyharra = 100 + floor(n²/20·20)
--   n = vorhandene + im Bau befindliche Kollektoren.
-- Ersetzt das bisherige Exponential-Modell (Basis × Exponent^n).

UPDATE `server_config` SET `config_value` = '1000' WHERE `config_key` = 'collector_base_cost_m';
UPDATE `server_config` SET `config_value` = '100'  WHERE `config_key` = 'collector_base_cost_d';

INSERT IGNORE INTO `server_config` (`server_id`, `config_key`, `config_value`)
SELECT `id`, 'collector_cost_factor_m', '150' FROM `servers`;
INSERT IGNORE INTO `server_config` (`server_id`, `config_key`, `config_value`)
SELECT `id`, 'collector_cost_factor_d', '20' FROM `servers`;
INSERT IGNORE INTO `server_config` (`server_id`, `config_key`, `config_value`)
SELECT `id`, 'collector_cost_divisor', '20' FROM `servers`;

DELETE FROM `server_config` WHERE `config_key` = 'collector_cost_exponent';
