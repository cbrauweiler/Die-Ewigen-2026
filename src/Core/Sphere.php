<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Unendlichkeitssphäre: Spieler mit dem Gebäude teleportieren ihr System samt allem
 * Gebauten in einen eigenen Sektor (gründen) oder in einen Sphärensektor anderer
 * Spieler (beitreten per Code). EINZIGE Stelle für die Regeln.
 *
 * - Sphärensektoren liegen im Bereich sphere_sector_start … start + sphere_sector_max − 1
 *   und tragen einen 8-stelligen Code (sectors.sphere_code), den die Mitglieder in der
 *   Sektorpolitik sehen. Die automatische Verteilung (Sektoraufstieg, Umzug) nutzt nur
 *   die normalen Sektoren 2 … sector_count + 1 (regularRange()).
 * - Voraussetzungen: Funktion an (sphere_enabled), Gebäude gebaut, nicht pausiert,
 *   alle eigenen Flotten daheim, keine fremde Flotte auf dem Weg zum Spieler oder bei
 *   ihm stationiert; sphere_once_per_round (Default) = ein Sprung pro Runde, sonst
 *   Abklingzeit sphere_cooldown_hours seit dem letzten Sprung (Rundenreset leert sphere_moved_at).
 * - Beim Sprung: freie Systemnummer, Sektorzähler, Kommandantenämter und Stimmen im
 *   alten Sektor werden freigegeben; Nachricht an den Spieler und an den neuen Sektor.
 *   Wer gründet, wird Sektorkommandant (bis die Mitglieder anders wählen).
 */
final class Sphere
{
    public const BUILDING = 'unendlichkeitssphare';
    /** Code-Alphabet ohne verwechselbare Zeichen (0/O, 1/I/L). */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    public const CODE_LEN = 8;

    /** Server-Optionen mit Defaults (serverModel->config() mischt keine Defaults ein). */
    public static function cfg(array $cfg): array
    {
        static $d = null;
        $d ??= require ROOT . '/config/server_defaults.php';
        $g = fn(string $k) => $cfg[$k] ?? $d[$k] ?? 0;
        $start = max(2, (int)$g('sphere_sector_start'));
        return [
            'enabled'  => (int)$g('sphere_enabled') === 1,
            'start'    => $start,
            'max'      => max(0, (int)$g('sphere_sector_max')),
            'per'      => max(1, min(ServerLimits::MAX_PLAYERS_PER_SECTOR, (int)$g('sphere_players_per_sector'))),
            'once'     => (int)$g('sphere_once_per_round') === 1,
            'cooldown' => max(0, (int)$g('sphere_cooldown_hours')),
        ];
    }

    /** Nummern der normalen Spielsektoren [von, bis] (Sektor 1 = Startsektor gehört nicht dazu). */
    public static function regularRange(array $cfg): array
    {
        static $d = null;
        $d ??= require ROOT . '/config/server_defaults.php';
        return [2, 1 + max(1, (int)($cfg['sector_count'] ?? $d['sector_count'] ?? 25))];
    }

    /** Ist diese Sektornummer ein Sphärensektor? */
    public static function isSphereNumber(array $cfg, int $number): bool
    {
        $s = self::cfg($cfg);
        return $s['max'] > 0 && $number >= $s['start'] && $number < $s['start'] + $s['max'];
    }

    /** Spalten anlegen, falls die Migration noch nicht lief (nur in Sphären-Aktionen). */
    public static function ensureSchema(Database $db): void
    {
        static $done = [];
        $key = spl_object_id($db);
        if (isset($done[$key])) return;
        $done[$key] = true;
        try {
            $db->execute("ALTER TABLE sectors ADD COLUMN IF NOT EXISTS sphere_code VARCHAR(8) NULL DEFAULT NULL");
            $db->execute("ALTER TABLE players ADD COLUMN IF NOT EXISTS sphere_moved_at DATETIME NULL DEFAULT NULL");
            $has = $db->fetchValue("SELECT COUNT(*) FROM information_schema.STATISTICS
                                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sectors' AND INDEX_NAME = 'uq_sphere_code'");
            if (!(int)$has) $db->execute("ALTER TABLE sectors ADD UNIQUE KEY uq_sphere_code (sphere_code)");
        } catch (\Throwable) {}
    }

    /** Hat der Spieler die Sphäre gebaut? */
    public static function built(Database $db, int $pid): bool
    {
        return (bool)$db->fetchValue(
            "SELECT 1 FROM buildings WHERE player_id = ? AND building_type = ? AND level >= 1",
            [$pid, self::BUILDING]
        );
    }

    /**
     * Zustand für die Optionsseite: ['show' => bool, 'blockers' => string[], 'ready_at' => ?string,
     * 'sector' => aktuelle Sektorzeile, 'free' => freie Sphärensektoren, 'cfg' => cfg()].
     * show = false → Abschnitt gar nicht anzeigen (Funktion aus oder Gebäude fehlt).
     */
    public static function status(Database $db, array $cfg, array $player): array
    {
        $s = self::cfg($cfg);
        $pid = (int)$player['id'];
        if (!$s['enabled'] || !self::built($db, $pid)) return ['show' => false];
        self::ensureSchema($db);

        $blockers = [];
        $readyAt  = null;
        $moved = $db->fetchValue("SELECT sphere_moved_at FROM players WHERE id = ?", [$pid]);
        if ($moved && $s['once']) {
            $blockers[] = 'Die Sphäre hast du in dieser Runde schon genutzt (am '
                        . date('d.m.Y \u\m H:i', strtotime((string)$moved)) . ' Uhr) – sie ist erst in der nächsten Runde wieder bereit.';
        } elseif ($moved && $s['cooldown'] > 0) {
            $until = strtotime((string)$moved) + $s['cooldown'] * 3600;
            if ($until > time()) {
                $readyAt = date('Y-m-d H:i:s', $until);
                $blockers[] = 'Die Sphäre lädt sich noch auf (bereit am ' . date('d.m.Y \u\m H:i', $until) . ' Uhr).';
            }
        }
        $busy = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM fleets WHERE player_id = ? AND status <> 'home'", [$pid]
        );
        if ($busy) $blockers[] = 'Alle eigenen Flotten müssen daheim sein (auch keine Mission oder Verteidigung).';
        $foreign = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM fleets WHERE target_player_id = ? AND player_id <> ? AND status IN ('outbound','defending')",
            [$pid, $pid]
        );
        if ($foreign) $blockers[] = 'Solange fremde Flotten auf dem Weg zu dir oder bei dir stationiert sind, ist kein Sprung möglich.';

        $sector = $db->fetchOne("SELECT * FROM sectors WHERE id = ?", [(int)$player['sector_id']]) ?: [];
        return [
            'show'     => true,
            'blockers' => $blockers,
            'ready_at' => $readyAt,
            'sector'   => $sector,
            'free'     => self::freeCount($db, $s),
            'cfg'      => $s,
        ];
    }

    /** Wie viele Sphärensektoren lassen sich noch gründen (leer oder nicht angelegt)? */
    public static function freeCount(Database $db, array $s): int
    {
        if ($s['max'] <= 0) return 0;
        $used = (int)$db->fetchValue(
            "SELECT COUNT(*) FROM sectors WHERE number BETWEEN ? AND ? AND player_count > 0",
            [$s['start'], $s['start'] + $s['max'] - 1]
        );
        return max(0, $s['max'] - $used);
    }

    /** Code normalisieren (Leerzeichen/Bindestriche weg, Großbuchstaben). */
    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    /** Code zur Anzeige: ABCD-EFGH. */
    public static function formatCode(?string $code): string
    {
        $c = (string)$code;
        return strlen($c) === self::CODE_LEN ? substr($c, 0, 4) . '-' . substr($c, 4) : $c;
    }

    /** Neuen, auf dem Server eindeutigen Code erzeugen. */
    public static function newCode(Database $db): string
    {
        for ($try = 0; $try < 50; $try++) {
            $c = '';
            for ($i = 0; $i < self::CODE_LEN; $i++) $c .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            if (!$db->fetchValue("SELECT 1 FROM sectors WHERE sphere_code = ?", [$c])) return $c;
        }
        throw new \RuntimeException('Kein freier Sphären-Code gefunden.');
    }

    /** Sektorkommandant: neuen Code erzeugen (alter wird ungültig). */
    public static function regenerateCode(Database $db, array $cfg, int $sectorId): ?string
    {
        self::ensureSchema($db);
        $sec = $db->fetchOne("SELECT number, sphere_code FROM sectors WHERE id = ?", [$sectorId]);
        if (!$sec || empty($sec['sphere_code'])) return null;
        $code = self::newCode($db);
        $db->execute("UPDATE sectors SET sphere_code = ? WHERE id = ?", [$code, $sectorId]);
        return $code;
    }

    /** Neuen Sphärensektor gründen und hinspringen. Rückgabe ['ok', 'message'|'error']. */
    public static function found(Database $db, string $slug, array $cfg, array $player): array
    {
        $st = self::status($db, $cfg, $player);
        if (!$st['show']) return self::fail('Die Unendlichkeitssphäre ist nicht verfügbar.');
        if ($st['blockers']) return self::fail($st['blockers'][0]);
        $s = $st['cfg'];
        if ($s['max'] <= 0) return self::fail('Auf diesem Server können keine Sphärensektoren gegründet werden.');

        $db->beginTransaction();
        try {
            // Kleinste freie Nummer: noch nicht angelegt oder leer (leere werden neu vergeben)
            $rows = $db->fetchAll(
                "SELECT id, number, player_count FROM sectors WHERE number BETWEEN ? AND ? FOR UPDATE",
                [$s['start'], $s['start'] + $s['max'] - 1]
            );
            $byNum = array_column($rows, null, 'number');
            $target = null;
            for ($n = $s['start']; $n < $s['start'] + $s['max']; $n++) {
                if (!isset($byNum[$n]) || (int)$byNum[$n]['player_count'] === 0) { $target = $n; break; }
            }
            if ($target === null) { $db->rollback(); return self::fail('Alle Sphärensektoren sind vergeben.'); }

            $code = self::newCode($db);
            if (isset($byNum[$target])) {
                $secId = (int)$byNum[$target]['id'];
                // Leeren Sektor neu vergeben: Name, Ämter und Steuer zurücksetzen
                $db->execute(
                    "UPDATE sectors SET sphere_code = ?, sector_name = NULL, commander_id = NULL,
                            base_commander_id = NULL, tax_pct = 0 WHERE id = ?",
                    [$code, $secId]
                );
                try { $db->execute("DELETE FROM sector_votes WHERE sector_id = ?", [$secId]); } catch (\Throwable) {}
            } else {
                $secId = $db->insert('sectors', ['number' => $target, 'player_count' => 0, 'sphere_code' => $code]);
            }
            self::move($db, (int)$player['id'], $secId, $s['per']);
            // Der Gründer führt den neuen Sektor, bis die Mitglieder anders wählen
            $db->execute("UPDATE sectors SET commander_id = ? WHERE id = ?", [(int)$player['id'], $secId]);
            $db->commit();
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable) {}
            return self::fail('Der Sprung ist fehlgeschlagen: ' . $e->getMessage());
        }
        ActionLog::player($slug, (int)$player['id'], 'sphere_found', ['sector' => $target]);
        return ['ok' => true, 'message' => "Sprung geglückt! Dein System liegt jetzt im neuen Sektor {$target}. "
            . 'Der Beitrittscode für deine Mitspieler steht in der Sektorpolitik: ' . self::formatCode($code)];
    }

    /** Einem Sphärensektor per Code beitreten. */
    public static function join(Database $db, string $slug, array $cfg, array $player, string $code): array
    {
        $st = self::status($db, $cfg, $player);
        if (!$st['show']) return self::fail('Die Unendlichkeitssphäre ist nicht verfügbar.');
        if ($st['blockers']) return self::fail($st['blockers'][0]);
        $s = $st['cfg'];
        $code = self::normalizeCode($code);
        if (strlen($code) !== self::CODE_LEN) return self::fail('Der Code hat ' . self::CODE_LEN . ' Zeichen.');

        $db->beginTransaction();
        try {
            $sec = $db->fetchOne("SELECT id, number, player_count FROM sectors WHERE sphere_code = ? FOR UPDATE", [$code]);
            if (!$sec) { $db->rollback(); return self::fail('Zu diesem Code gibt es keinen Sektor.'); }
            if ((int)$sec['id'] === (int)$player['sector_id']) { $db->rollback(); return self::fail('Du bist bereits in diesem Sektor.'); }
            if ((int)$sec['player_count'] >= $s['per']) { $db->rollback(); return self::fail("Sektor {$sec['number']} ist voll ({$s['per']} Systeme)."); }
            self::move($db, (int)$player['id'], (int)$sec['id'], $s['per']);
            $db->commit();
        } catch (\Throwable $e) {
            try { $db->rollback(); } catch (\Throwable) {}
            return self::fail('Der Sprung ist fehlgeschlagen: ' . $e->getMessage());
        }
        ActionLog::player($slug, (int)$player['id'], 'sphere_join', ['sector' => (int)$sec['number']]);
        return ['ok' => true, 'message' => "Sprung geglückt! Dein System liegt jetzt in Sektor {$sec['number']}."];
    }

    /** System umziehen (innerhalb der laufenden Transaktion). */
    private static function move(Database $db, int $pid, int $newSecId, int $cap): void
    {
        $old = $db->fetchOne(
            "SELECT sys.sector_id, sec.number FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?",
            [$pid]
        );
        $oldSecId = (int)($old['sector_id'] ?? 0);
        $used = array_flip(array_map('intval', array_column(
            $db->fetchAll("SELECT system_number FROM systems WHERE sector_id = ?", [$newSecId]), 'system_number'
        )));
        $num = 1;
        while (isset($used[$num])) $num++;
        if ($num > $cap) throw new \RuntimeException('Sektor ist voll.');

        $db->execute("UPDATE systems SET sector_id = ?, system_number = ? WHERE player_id = ?", [$newSecId, $num, $pid]);
        $db->execute("UPDATE players SET sector_id = ?, relocation_pending = 0, sphere_moved_at = ? WHERE id = ?",
            [$newSecId, date('Y-m-d H:i:s'), $pid]);
        if ($oldSecId) {
            $db->execute("UPDATE sectors SET player_count = IF(player_count > 0, player_count - 1, 0) WHERE id = ?", [$oldSecId]);
            $db->execute("UPDATE sectors SET commander_id = NULL WHERE id = ? AND commander_id = ?", [$oldSecId, $pid]);
            $db->execute("UPDATE sectors SET base_commander_id = NULL WHERE id = ? AND base_commander_id = ?", [$oldSecId, $pid]);
        }
        $db->execute("UPDATE sectors SET player_count = player_count + 1 WHERE id = ?", [$newSecId]);
        // Stimmen von und für den Spieler gehören zum alten Sektor
        try { $db->execute("DELETE FROM sector_votes WHERE voter_player_id = ? OR candidate_player_id = ?", [$pid, $pid]); } catch (\Throwable) {}

        $me  = $db->fetchOne("SELECT player_name FROM players WHERE id = ?", [$pid]);
        $sec = $db->fetchOne("SELECT number FROM sectors WHERE id = ?", [$newSecId]);
        $now = date('Y-m-d H:i:s');
        $db->insert('messages', [
            'player_id' => $pid, 'type' => 'sector', 'subject' => '∞ Unendlichkeitssphäre',
            'body' => "Dein System wurde nach {$sec['number']}:{$num} teleportiert"
                . ($old ? " (vorher Sektor {$old['number']})." : '.'),
            'sent_at' => $now,
        ]);
        foreach ($db->fetchAll("SELECT player_id FROM systems WHERE sector_id = ? AND player_id <> ?", [$newSecId, $pid]) as $m) {
            $db->insert('messages', [
                'player_id' => (int)$m['player_id'], 'type' => 'sector', 'subject' => '∞ Neues System im Sektor',
                'body' => "{$me['player_name']} ist per Unendlichkeitssphäre in {$sec['number']}:{$num} eingetroffen.",
                'sent_at' => $now,
            ]);
        }
    }

    private static function fail(string $msg): array
    {
        return ['ok' => false, 'error' => $msg];
    }
}
