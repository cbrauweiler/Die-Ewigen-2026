<?php

namespace DieEwigen\Core;

/**
 * Allianzkasse, Allianzartefakte, Allianzprojekte, Allianzaufgaben, tägliches
 * Allianzgeschenk und Chronik – nach de_2.0 (ally_finance, ally_bldg, wt_allyjobs,
 * ally_dailygift, ally_history). EINZIGE Stelle für diese Regeln.
 *
 * Server-Option `alliance_projects_enabled` (Default 1) schaltet alles ab.
 */
class AllianceProjects
{
    /** Projekte: Artefakt- und Tronicpreis je Stufe (Kosten Stufe n = Preis × n), Höchststufe. */
    public const PROJECTS = [
        'base' => ['name' => 'Allianzsektorraumbasis', 'icon' => '🛰', 'art' => 5, 'tronic' => 20, 'max' => 1,
            'desc' => 'Grundlage aller weiteren Allianzprojekte.'],
        'feuroka' => ['name' => 'Leitzentrale Feuroka', 'icon' => '🔥', 'art' => 10, 'tronic' => 10, 'max' => 10,
            'desc' => '+1 % Feuerkraft der Schiffe aller Mitglieder je Stufe (Angriff und Verteidigung).'],
        'bloroka' => ['name' => 'Leitzentrale Bloroka', 'icon' => '⚡', 'art' => 5, 'tronic' => 5, 'max' => 10,
            'desc' => '+1 % EMP-Lähmkraft der Schiffe aller Mitglieder je Stufe.'],
        'diplomacy' => ['name' => 'Diplomatiezentrum', 'icon' => '🤝', 'art' => 2, 'tronic' => 1, 'max' => 50,
            'desc' => 'Je Stufe 2 % der Leitzentralen-Wirkung jedes Bündnispartners zusätzlich (bei Stufe 50 die volle).'],
        'converter' => ['name' => 'Notfallrohstoffkonverter', 'icon' => '♻', 'art' => 1, 'tronic' => 100, 'max' => 40,
            'desc' => 'Mitglieder tauschen Rohstoffe um. Verlust 50 % − 1 % je Stufe.'],
        'synth' => ['name' => 'Kollektorensynthetisierer', 'icon' => '🌀', 'art' => 1, 'tronic' => 1, 'max' => 50,
            'desc' => 'Jede gebaute Stufe schenkt allen aktuellen Mitgliedern sofort einen Kollektor.'],
    ];

    /** Allianzaufgaben in Reihenfolge der Rotation (Original-Typen 0, 1, 2, 4, 5). */
    public const JOBS = [
        'build_collectors' => ['name' => 'Kollektoren bauen',       'icon' => '🛠', 'text' => 'Baut gemeinsam %s Kollektoren.'],
        'steal_collectors' => ['name' => 'Kollektoren erobern',     'icon' => '🏴', 'text' => 'Erobert gemeinsam %s Kollektoren.'],
        'points'           => ['name' => 'Punkte erhöhen',          'icon' => '📈', 'text' => 'Steigert die Gesamtpunkte der Mitglieder auf %s.'],
        'missions'         => ['name' => 'Missionen starten',       'icon' => '🛰', 'text' => 'Startet gemeinsam %s Missionen.'],
        'war_artifacts'    => ['name' => 'Kriegsartefakte erringen', 'icon' => '🎖', 'text' => 'Erringt gemeinsam %s Kriegsartefakte.'],
    ];

    public const JOB_WT       = 480;                          // Laufzeit einer Aufgabe
    public const GIFT_TIERS   = [0, 1000, 2000, 3000, 4000, 5000]; // Relevanz-Schwellen
    public const GIFT_ARTS    = [1, 2, 2, 3, 3, 4];            // Allianzartefakte je Stufe
    public const RES          = ['multiplex', 'dyharra', 'iradium', 'eternium'];
    public const RES_VALUE    = ['multiplex' => 1, 'dyharra' => 2, 'iradium' => 3, 'eternium' => 4];
    public const RES_NAMES    = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium'];

    public static function enabled(array $cfg): bool
    {
        return (int)($cfg['alliance_projects_enabled'] ?? 1) === 1;
    }

    // ─── Lesen ─────────────────────────────────────────────────────────────────

    /** [key => level] einer Allianz. */
    public static function levels(Database $db, int $allianceId): array
    {
        $out = array_fill_keys(array_keys(self::PROJECTS), 0);
        foreach ($db->fetchAll("SELECT project_key, level FROM alliance_projects WHERE alliance_id = ?", [$allianceId]) as $r) {
            if (isset($out[$r['project_key']])) $out[$r['project_key']] = (int)$r['level'];
        }
        return $out;
    }

    /** Kosten der nächsten Stufe oder null bei Höchststufe. */
    public static function nextCost(string $key, int $level): ?array
    {
        $p = self::PROJECTS[$key] ?? null;
        if (!$p || $level >= $p['max']) return null;
        return ['art' => $p['art'] * ($level + 1), 'tronic' => $p['tronic'] * ($level + 1)];
    }

    /** Verlust des Notfallrohstoffkonverters in Prozent. */
    public static function converterLoss(int $level): int
    {
        return max(0, 50 - $level);
    }

    /**
     * Kampfbonus je Spieler aus den Leitzentralen (eigene + Bündnispartner × Diplomatiezentrum).
     * @return array<int, array{fire: float, emp: float}>
     */
    public static function combatBonus(Database $db, array $pids, array $cfg): array
    {
        $pids = array_values(array_unique(array_filter(array_map('intval', $pids))));
        if (!$pids || !self::enabled($cfg)) return [];
        try {
            $in  = implode(',', array_fill(0, count($pids), '?'));
            $mem = $db->fetchAll("SELECT player_id, alliance_id FROM alliance_members WHERE player_id IN ($in)", $pids);
            if (!$mem) return [];
            $lv = [];
            foreach ($db->fetchAll("SELECT alliance_id, project_key, level FROM alliance_projects WHERE project_key IN ('feuroka','bloroka','diplomacy')") as $r) {
                $lv[(int)$r['alliance_id']][$r['project_key']] = (int)$r['level'];
            }
            $partners = [];
            foreach ($db->fetchAll("SELECT alliance_id, target_alliance_id FROM alliance_diplomacy WHERE type = 'treaty' AND accepted = 1") as $r) {
                $a = (int)$r['alliance_id']; $b = (int)$r['target_alliance_id'];
                $partners[$a][$b] = true; $partners[$b][$a] = true;
            }
            $out = [];
            foreach ($mem as $m) {
                $aid  = (int)$m['alliance_id'];
                $fire = (float)($lv[$aid]['feuroka'] ?? 0);
                $emp  = (float)($lv[$aid]['bloroka'] ?? 0);
                $share = min(100, 2 * ($lv[$aid]['diplomacy'] ?? 0)) / 100;
                if ($share > 0) {
                    foreach (array_keys($partners[$aid] ?? []) as $pa) {
                        $fire += ($lv[$pa]['feuroka'] ?? 0) * $share;
                        $emp  += ($lv[$pa]['bloroka'] ?? 0) * $share;
                    }
                }
                if ($fire > 0 || $emp > 0) $out[(int)$m['player_id']] = ['fire' => $fire / 100, 'emp' => $emp / 100];
            }
            return $out;
        } catch (\Throwable) {
            return [];   // fehlende Tabelle o. Ä. darf nie einen Kampf verhindern
        }
    }

    // ─── Chronik ───────────────────────────────────────────────────────────────

    public static function history(Database $db, int $allianceId, string $kind, string $text): void
    {
        try {
            $db->insert('alliance_history', [
                'alliance_id' => $allianceId, 'kind' => $kind,
                'text' => mb_substr($text, 0, 255), 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {}
    }

    public static function historyList(Database $db, int $allianceId, int $limit = 100): array
    {
        try {
            return $db->fetchAll("SELECT kind, text, created_at FROM alliance_history WHERE alliance_id = ? ORDER BY id DESC LIMIT " . max(1, $limit), [$allianceId]);
        } catch (\Throwable) { return []; }
    }

    // ─── Kasse ─────────────────────────────────────────────────────────────────

    public static function deposit(Database $db, int $pid, int $allianceId, int $amount): array
    {
        if ($amount <= 0) return ['ok' => false, 'error' => 'Bitte eine Menge angeben.'];
        $db->beginTransaction();
        try {
            $n = $db->execute("UPDATE resources SET tronic = tronic - ? WHERE player_id = ? AND tronic >= ?", [$amount, $pid, $amount]);
            if ($n < 1) { $db->rollBack(); return ['ok' => false, 'error' => 'So viel Tronic hast du nicht.']; }
            $db->execute("UPDATE alliances SET tronic_depot = tronic_depot + ? WHERE id = ?", [$amount, $allianceId]);
            $db->execute("UPDATE alliance_members SET tronic_paid = tronic_paid + ? WHERE player_id = ? AND alliance_id = ?", [$amount, $pid, $allianceId]);
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
        return ['ok' => true];
    }

    // ─── Projekte ──────────────────────────────────────────────────────────────

    public static function build(Database $db, int $allianceId, string $key, string $byName): array
    {
        $p = self::PROJECTS[$key] ?? null;
        if (!$p) return ['ok' => false, 'error' => 'Unbekanntes Projekt.'];
        $levels = self::levels($db, $allianceId);
        if ($key !== 'base' && $levels['base'] < 1) return ['ok' => false, 'error' => 'Zuerst die Allianzsektorraumbasis bauen.'];
        $cost = self::nextCost($key, $levels[$key]);
        if (!$cost) return ['ok' => false, 'error' => 'Höchststufe erreicht.'];

        $db->beginTransaction();
        try {
            $n = $db->execute(
                "UPDATE alliances SET artifacts = artifacts - ?, tronic_depot = tronic_depot - ?, relevance = relevance + 10
                 WHERE id = ? AND artifacts >= ? AND tronic_depot >= ?",
                [$cost['art'], $cost['tronic'], $allianceId, $cost['art'], $cost['tronic']]);
            if ($n < 1) { $db->rollBack(); return ['ok' => false, 'error' => 'Nicht genug Allianzartefakte oder Tronic in der Kasse.']; }
            // bedingt auf die alte Stufe → kein Doppelbau bei gleichzeitigen Klicks
            $old = $levels[$key];
            if ($old === 0) {
                $db->execute("INSERT IGNORE INTO alliance_projects (alliance_id, project_key, level) VALUES (?, ?, 0)", [$allianceId, $key]);
            }
            $n = $db->execute("UPDATE alliance_projects SET level = level + 1 WHERE alliance_id = ? AND project_key = ? AND level = ?", [$allianceId, $key, $old]);
            if ($n < 1) { $db->rollBack(); return ['ok' => false, 'error' => 'Das Projekt wurde gerade schon ausgebaut.']; }

            $gift = 0;
            if ($key === 'synth') {
                $mids = array_map('intval', array_column($db->fetchAll("SELECT player_id FROM alliance_members WHERE alliance_id = ?", [$allianceId]), 'player_id'));
                foreach ($mids as $mid) {
                    $db->execute("INSERT INTO collectors (player_id, quantity) VALUES (?, 1) ON DUPLICATE KEY UPDATE quantity = quantity + 1", [$mid]);
                }
                $gift = count($mids);
            }
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }

        $lv = $old + 1;
        self::history($db, $allianceId, 'project', "{$byName} baut {$p['name']} Stufe {$lv}.");
        $body = "{$byName} hat {$p['name']} auf Stufe {$lv} ausgebaut."
              . ($gift ? "\nDer Kollektorensynthetisierer schenkt jedem Mitglied einen Kollektor." : '');
        self::notifyMembers($db, $allianceId, "{$p['icon']} Allianzprojekt: {$p['name']} Stufe {$lv}", $body);
        return ['ok' => true, 'level' => $lv];
    }

    /** Notfallrohstoffkonverter: $pay von $src bezahlen, erhält $tgt. */
    public static function convert(Database $db, int $pid, int $allianceId, string $src, string $tgt, int $pay): array
    {
        if (!isset(self::RES_VALUE[$src], self::RES_VALUE[$tgt]) || $src === $tgt) return ['ok' => false, 'error' => 'Bitte zwei verschiedene Rohstoffe wählen.'];
        $level = self::levels($db, $allianceId)['converter'];
        if ($level < 1) return ['ok' => false, 'error' => 'Deine Allianz hat keinen Notfallrohstoffkonverter.'];
        $have = (int)$db->fetchValue("SELECT {$src} FROM resources WHERE player_id = ?", [$pid]);
        $pay  = min($pay, $have);
        if ($pay <= 0) return ['ok' => false, 'error' => 'Nicht genug Rohstoffe.'];
        $loss = self::converterLoss($level);
        $get  = (int)floor(($pay - $pay * $loss / 100) * self::RES_VALUE[$src] / self::RES_VALUE[$tgt]);
        if ($get <= 0) return ['ok' => false, 'error' => 'Die Menge ist zu klein.'];
        $n = $db->execute("UPDATE resources SET {$src} = {$src} - ?, {$tgt} = {$tgt} + ? WHERE player_id = ? AND {$src} >= ?", [$pay, $get, $pid, $pay]);
        if ($n < 1) return ['ok' => false, 'error' => 'Nicht genug Rohstoffe.'];
        return ['ok' => true, 'pay' => $pay, 'get' => $get, 'loss' => $loss];
    }

    // ─── Aufgaben ──────────────────────────────────────────────────────────────

    /** Zielwert einer neuen Aufgabe. */
    public static function jobGoal(Database $db, int $allianceId, string $type, int $wt): int
    {
        $members = $db->fetchAll(
            "SELECT p.points, p.war_artifacts, COALESCE(c.quantity, 0) AS col
             FROM alliance_members am JOIN players p ON p.id = am.player_id
             LEFT JOIN collectors c ON c.player_id = am.player_id
             WHERE am.alliance_id = ?", [$allianceId]);
        $n = max(5, count($members));
        switch ($type) {
            case 'build_collectors':
                // Original: 25 × (1 − Rundenfortschritt) × Mitglieder; ohne festes Rundenende
                // sinkt der Faktor bis WT 20.000 linear auf 20 %.
                return max(25, (int)round(25 * $n * (1 - min(0.8, $wt / 20000))));
            case 'steal_collectors':
                $maxCol = (int)$db->fetchValue("SELECT COALESCE(MAX(quantity), 0) FROM collectors");
                return max(5, (int)round($maxCol * 0.05));
            case 'points':
                return max(100000, (int)round(array_sum(array_column($members, 'points')) * 1.05));
            case 'missions':
                return 7 * $n;
            case 'war_artifacts':
                return max(1, (int)round(array_sum(array_column($members, 'points')) * 0.015 / 5000 / 100));
        }
        return 1;
    }

    /** Fortschritt +$n für die Aufgabe $type der Allianz des Spielers (Hooks in WT/KT/Missionen). */
    public static function jobCount(Database $db, int $pid, string $type, int $n): void
    {
        if ($n <= 0) return;
        try {
            $db->execute(
                "UPDATE alliances a JOIN alliance_members am ON am.alliance_id = a.id
                 SET a.job_progress = a.job_progress + ?
                 WHERE am.player_id = ? AND a.job_type = ? AND a.job_wt_left > 0",
                [$n, $pid, $type]);
        } catch (\Throwable) {}
    }

    /** Aktueller Fortschritt (Punkte live aus der Summe). */
    public static function jobProgress(Database $db, array $alliance): int
    {
        if (($alliance['job_type'] ?? '') === 'points') {
            return (int)$db->fetchValue(
                "SELECT COALESCE(SUM(p.points), 0) FROM alliance_members am JOIN players p ON p.id = am.player_id WHERE am.alliance_id = ?",
                [(int)$alliance['id']]);
        }
        return (int)($alliance['job_progress'] ?? 0);
    }

    private static function nextJobType(?string $cur): string
    {
        $keys = array_keys(self::JOBS);
        $i = $cur !== null ? array_search($cur, $keys, true) : false;
        return $keys[$i === false ? 0 : ($i + 1) % count($keys)];
    }

    private static function startJob(Database $db, int $allianceId, ?string $prev, int $wt): void
    {
        $type = self::nextJobType($prev);
        $db->execute(
            "UPDATE alliances SET job_type = ?, job_goal = ?, job_progress = 0, job_wt_left = ? WHERE id = ?",
            [$type, self::jobGoal($db, $allianceId, $type, $wt), self::JOB_WT, $allianceId]);
    }

    /**
     * Je WT (cron/wt.php): Allianzartefakt alle `alliance_artifact_interval_wt` WT, Aufgaben
     * herunterzählen, erfüllte belohnen, abgelaufene ersetzen, neue Allianzen starten.
     * @param int $wt Nummer des laufenden WT
     */
    public static function processWT(Database $db, array $cfg, int $wt): void
    {
        if (!self::enabled($cfg)) return;
        $every = (int)($cfg['alliance_artifact_interval_wt'] ?? 96);
        if ($every > 0 && $wt > 0 && $wt % $every === 0) {
            $db->execute("UPDATE alliances SET artifacts = artifacts + 1");
        }

        foreach ($db->fetchAll("SELECT id, job_type, job_goal, job_progress, job_wt_left FROM alliances") as $a) {
            $aid = (int)$a['id'];
            if (!isset(self::JOBS[$a['job_type'] ?? ''])) { self::startJob($db, $aid, null, $wt); continue; }
            $left = (int)$a['job_wt_left'] - 1;
            $job  = self::JOBS[$a['job_type']];
            if (self::jobProgress($db, $a) >= (int)$a['job_goal']) {
                $rel = 100 + (int)round(max(0, $left) / 10);
                $db->execute("UPDATE alliances SET relevance = relevance + ?, artifacts = artifacts + 1 WHERE id = ?", [$rel, $aid]);
                self::history($db, $aid, 'job', "Allianzaufgabe „{$job['name']}“ erfüllt: +{$rel} Relevanz, +1 Allianzartefakt.");
                self::notifyMembers($db, $aid, "{$job['icon']} Allianzaufgabe erfüllt",
                    "Die Allianzaufgabe „{$job['name']}“ ist erfüllt.\nBelohnung: +{$rel} Relevanz und 1 Allianzartefakt.");
                self::startJob($db, $aid, $a['job_type'], $wt);
            } elseif ($left <= 0) {
                self::history($db, $aid, 'job', "Allianzaufgabe „{$job['name']}“ nicht rechtzeitig erfüllt.");
                self::startJob($db, $aid, $a['job_type'], $wt);
            } else {
                $db->execute("UPDATE alliances SET job_wt_left = ? WHERE id = ?", [$left, $aid]);
            }
        }
    }

    // ─── Tägliches Geschenk ───────────────────────────────────────────────────

    public static function giftTier(int $relevance): int
    {
        $tier = 0;
        foreach (self::GIFT_TIERS as $i => $min) if ($relevance >= $min) $tier = $i;
        return $tier;
    }

    /** Inhalt des Geschenks einer Stufe. */
    public static function giftContent(int $tier): array
    {
        return ['tronic' => $tier + 1, 'war_artifacts' => 1, 'defense_xp' => ($tier + 1) * 1000, 'artifacts' => self::GIFT_ARTS[$tier]];
    }

    public static function giftAvailable(array $player): bool
    {
        return ($player['ally_gift_day'] ?? null) !== date('Y-m-d');
    }

    public static function claimGift(Database $db, int $pid, int $allianceId): array
    {
        $today = date('Y-m-d');
        $rel   = (int)$db->fetchValue("SELECT relevance FROM alliances WHERE id = ?", [$allianceId]);
        $tier  = self::giftTier($rel);
        $g     = self::giftContent($tier);
        $db->beginTransaction();
        try {
            $n = $db->execute("UPDATE players SET ally_gift_day = ?, war_artifacts = war_artifacts + ?, defense_xp = defense_xp + ?
                               WHERE id = ? AND (ally_gift_day IS NULL OR ally_gift_day <> ?)",
                              [$today, $g['war_artifacts'], $g['defense_xp'], $pid, $today]);
            if ($n < 1) { $db->rollBack(); return ['ok' => false, 'error' => 'Das heutige Geschenk hast du schon abgeholt.']; }
            $db->execute("UPDATE resources SET tronic = tronic + ? WHERE player_id = ?", [$g['tronic'], $pid]);
            $db->execute("UPDATE alliances SET artifacts = artifacts + ? WHERE id = ?", [$g['artifacts'], $allianceId]);
            $db->commit();
        } catch (\Throwable $e) { $db->rollBack(); throw $e; }
        return ['ok' => true, 'tier' => $tier] + $g;
    }

    // ─── Hilfen ────────────────────────────────────────────────────────────────

    public static function notifyMembers(Database $db, int $allianceId, string $subject, string $body, ?int $except = null): void
    {
        foreach ($db->fetchAll("SELECT player_id FROM alliance_members WHERE alliance_id = ?", [$allianceId]) as $m) {
            if ($except !== null && (int)$m['player_id'] === $except) continue;
            try {
                $db->insert('messages', ['player_id' => (int)$m['player_id'], 'type' => 'system',
                    'subject' => $subject, 'body' => $body, 'sent_at' => date('Y-m-d H:i:s')]);
            } catch (\Throwable) {}
        }
    }
}
