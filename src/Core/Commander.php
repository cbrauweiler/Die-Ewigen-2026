<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Kommandanten-Erfahrung nach dem Original (de_2.0 getfleetlevel, kt_systemkampf, military.php).
 *
 * - Jede Flotte (Slot 0–3) hat einen Kommandanten mit Angriffs- und Verteidigungserfahrung
 *   (`fleet_xp`, Original de_user_fleet.komatt/komdef). Die Erfahrung gehört zum Slot,
 *   nicht zu den Schiffen – sie bleibt auch, wenn die Flotte vernichtet oder umgestellt wird.
 * - Die Türme haben eine eigene Erfahrung (`players.defense_xp`, Original defenseexp).
 * - Erfahrung = Σ eigene im Kampf zerstörte Einheiten × Punktewert ÷ 100 (Angriff → Angriffs-,
 *   Verteidigung → Verteidigungserfahrung, Türme → Turmerfahrung; Planetarer Schild senkt die
 *   Turmverluste und damit auch deren Erfahrung).
 * - Formation (Stufe 24 = Omega … 1 = Alpha) aus der Erfahrung; Bonus auf Angriffs- und
 *   Lähmkraft = (24 − Stufe) × 0,4 % (0 % ohne Erfahrung, höchstens 9,2 %).
 * - Rundenreset leert alles.
 * Nicht übernommen: Spezialisierungen (+10 %/+50 % Erfahrung), Erfahrung als Zufallsgeschenk,
 * Erfahrung aus Artefakten/Allianzgeschenken, Erhabenen-Wertung der Ewigen Runde.
 */
final class Commander
{
    /** Index = Stufe aus level(): 24 Omega … 1 Alpha (0 = „Der Erhabene“, wird nie erreicht). */
    public const RANKS = ['Der Erhabene', 'Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon', 'Zeta', 'Eta', 'Theta',
        'Iota', 'Kappa', 'Lambda', 'My', 'Ny', 'Xi', 'Omikron', 'Pi', 'Rho', 'Sigma', 'Tau', 'Ypsilon',
        'Phi', 'Chi', 'Psi', 'Omega'];

    /** Erfahrung, ab der die i-te Formation (i = 0 … 23, Omega → Alpha) gilt – wie im Original. */
    public static function threshold(int $i): int
    {
        return $i === 0 ? 0 : $i * ($i - 1) * 30000 + 30000;
    }

    /** Original getfleetlevel(): 24 (Omega) ohne Erfahrung, 1 (Alpha) ab 15.210.000. */
    public static function level(int $xp): int
    {
        for ($i = 0; $i < 24; $i++) {
            if ($xp < self::threshold($i)) break;
        }
        return 24 - $i + 1;
    }

    /** Bonus als Anteil (0,004 = 0,4 %) auf Angriffs- und Lähmkraft. */
    public static function bonus(int $xp): float
    {
        return ((24 - self::level($xp)) * 0.4) / 100;
    }

    public static function rank(int $xp): string
    {
        return self::RANKS[self::level($xp)] ?? 'Omega';
    }

    /** Erfahrung für die nächste Formation (null = höchste erreicht). */
    public static function nextThreshold(int $xp): ?int
    {
        $lvl = self::level($xp);              // 24 … 1
        $i   = 25 - $lvl;                     // nächster Schwellen-Index
        return $i < 24 ? self::threshold($i) : null;
    }

    /** Anzeige-Daten für eine Erfahrung. */
    public static function info(int $xp): array
    {
        return ['xp' => $xp, 'rank' => self::rank($xp), 'level' => self::level($xp),
                'bonus_pct' => (24 - self::level($xp)) * 0.4, 'next' => self::nextThreshold($xp)];
    }

    /** Formationstabelle Omega → Alpha mit benötigter Erfahrung. */
    public static function table(): array
    {
        $out = [];
        for ($i = 0; $i < 24; $i++) {
            $out[] = ['rank' => self::RANKS[24 - $i], 'xp' => self::threshold($i), 'bonus_pct' => $i * 0.4];
        }
        return $out;
    }

    /**
     * Erfahrung aus eigenen Verlusten: wie im Original je Klasse abgerundet aufaddiert
     * (exp = ⌊exp + zerstört × Punkte ÷ 100⌋). $score: fn(key) => Punktewert der eigenen Rasse.
     */
    public static function xpFromLosses(array $losses, callable $score): int
    {
        $xp = 0;
        foreach ($losses as $k => $q) {
            if ((int)$q > 0) $xp = (int)floor($xp + (int)$q * (float)$score((string)$k) / 100);
        }
        return $xp;
    }

    public static function ensure(Database $db): void
    {
        $db->execute("CREATE TABLE IF NOT EXISTS `fleet_xp` (
            `player_id`   INT UNSIGNED NOT NULL,
            `slot_number` TINYINT      NOT NULL,
            `att_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
            `def_xp`      INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`player_id`, `slot_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** [player_id => [slot => ['att' => int, 'def' => int]]] für mehrere Spieler. */
    public static function load(Database $db, array $pids): array
    {
        $pids = array_values(array_unique(array_filter(array_map('intval', $pids))));
        if (!$pids) return [];
        try {
            $rows = $db->fetchAll(
                "SELECT player_id, slot_number, att_xp, def_xp FROM fleet_xp WHERE player_id IN ("
                . implode(',', array_fill(0, count($pids), '?')) . ")", $pids);
        } catch (\Throwable) {
            return [];   // Migration fehlt → alle ohne Erfahrung
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['player_id']][(int)$r['slot_number']] = ['att' => (int)$r['att_xp'], 'def' => (int)$r['def_xp']];
        }
        return $out;
    }

    public static function towerXp(Database $db, int $pid): int
    {
        try {
            return (int)($db->fetchValue("SELECT defense_xp FROM players WHERE id = ?", [$pid]) ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function add(Database $db, int $pid, int $slot, int $att, int $def): void
    {
        if ($att <= 0 && $def <= 0) return;
        $db->execute(
            "INSERT INTO fleet_xp (player_id, slot_number, att_xp, def_xp) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE att_xp = att_xp + VALUES(att_xp), def_xp = def_xp + VALUES(def_xp)",
            [$pid, $slot, max(0, $att), max(0, $def)]
        );
    }

    public static function addTower(Database $db, int $pid, int $xp): void
    {
        if ($xp > 0) $db->execute("UPDATE players SET defense_xp = defense_xp + ? WHERE id = ?", [$xp, $pid]);
    }
}
