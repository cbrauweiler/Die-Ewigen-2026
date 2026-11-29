<?php

namespace DieEwigen\Core;

/**
 * Settings – globale Key/Value-Einstellungen in der Portal-DB (`portal_settings`).
 *
 * Für Werte, die der Portal-Admin zur Laufzeit ändern können soll
 * (z.B. Update-Quelle). Zugangsdaten zur DB gehören NICHT hierher,
 * sondern in config/portal.local.php.
 *
 * Die Tabelle wird bei Bedarf angelegt, damit bestehende Installationen
 * ohne manuelle Migration funktionieren.
 */
class Settings
{
    private static ?array $cache = null;

    public static function ensureTable(?\PDO $pdo = null): void
    {
        $pdo ??= Database::portal()->pdo();
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `portal_settings` (
                `setting_key`   VARCHAR(64) NOT NULL,
                `setting_value` MEDIUMTEXT  DEFAULT NULL,
                `updated_at`    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    private static function load(): array
    {
        if (self::$cache === null) {
            try {
                $rows = Database::portal()->fetchAll("SELECT setting_key, setting_value FROM portal_settings");
                self::$cache = array_column($rows, 'setting_value', 'setting_key');
            } catch (\Throwable) {
                // Tabelle existiert noch nicht → leer
                self::$cache = [];
            }
        }
        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = self::load();
        return array_key_exists($key, $all) && $all[$key] !== null ? $all[$key] : $default;
    }

    public static function set(string $key, ?string $value): void
    {
        self::ensureTable();
        Database::portal()->execute(
            "INSERT INTO portal_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [$key, $value]
        );
        self::$cache = null;
    }

    public static function delete(string $key): void
    {
        try {
            Database::portal()->execute("DELETE FROM portal_settings WHERE setting_key = ?", [$key]);
        } catch (\Throwable) {}
        self::$cache = null;
    }

    /** JSON-Wert lesen (oder null) */
    public static function getJson(string $key): ?array
    {
        $raw = self::get($key);
        if ($raw === null) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    public static function setJson(string $key, array $value): void
    {
        self::set($key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
