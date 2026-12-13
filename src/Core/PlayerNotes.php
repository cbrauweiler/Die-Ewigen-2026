<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Zielnotizen: private Notizen eines Spielers zu anderen Spielern (nur für ihn sichtbar).
 * Bearbeiten in den Geheimdienstinformationen (intel?dossier=<id>), Hinweis 📝 mit Tooltip
 * neben dem Namen in Sektoransicht und Sektorstatus.
 * Notizen überdauern den Rundenreset (Spieler-IDs bleiben); PlayerPurge löscht sie.
 */
final class PlayerNotes
{
    public const MAX_LEN = 500;
    private static array $cache = [];

    public static function ensureTable(Database $db): void
    {
        $db->execute("CREATE TABLE IF NOT EXISTS `player_notes` (
            `owner_id`   INT UNSIGNED NOT NULL,
            `target_id`  INT UNSIGNED NOT NULL,
            `note`       TEXT         NOT NULL,
            `updated_at` DATETIME     NOT NULL,
            PRIMARY KEY (`owner_id`, `target_id`),
            KEY `idx_target` (`target_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** Alle Notizen eines Spielers: [target_id => ['note' => …, 'updated_at' => …]] (pro Request gecacht). */
    public static function forOwner(Database $db, int $ownerId): array
    {
        $key = spl_object_id($db) . ':' . $ownerId;
        if (isset(self::$cache[$key])) return self::$cache[$key];
        $out = [];
        try {
            foreach ($db->fetchAll("SELECT target_id, note, updated_at FROM player_notes WHERE owner_id = ?", [$ownerId]) as $r) {
                $out[(int)$r['target_id']] = ['note' => $r['note'], 'updated_at' => $r['updated_at']];
            }
        } catch (\Throwable) {
            // Tabelle fehlt noch → keine Notizen
        }
        return self::$cache[$key] = $out;
    }

    public static function get(Database $db, int $ownerId, int $targetId): ?array
    {
        return self::forOwner($db, $ownerId)[$targetId] ?? null;
    }

    /** Speichern; leerer Text löscht die Notiz. */
    public static function save(Database $db, int $ownerId, int $targetId, string $note): void
    {
        self::ensureTable($db);
        $note = trim(str_replace("\r\n", "\n", $note));
        $note = mb_substr($note, 0, self::MAX_LEN);
        if ($note === '') {
            $db->execute("DELETE FROM player_notes WHERE owner_id = ? AND target_id = ?", [$ownerId, $targetId]);
        } else {
            $db->execute("INSERT INTO player_notes (owner_id, target_id, note, updated_at) VALUES (?,?,?,?)
                          ON DUPLICATE KEY UPDATE note = VALUES(note), updated_at = VALUES(updated_at)",
                [$ownerId, $targetId, $note, date('Y-m-d H:i:s')]);
        }
        self::$cache = [];
    }

    /** Kleines 📝 mit der Notiz als Tooltip (leer, wenn keine Notiz). */
    public static function badge(Database $db, int $ownerId, int $targetId): string
    {
        $n = self::get($db, $ownerId, $targetId);
        if (!$n) return '';
        return ' <span class="note-badge" title="' . htmlspecialchars('Deine Notiz: ' . $n['note'], ENT_QUOTES) . '">📝</span>';
    }
}
