<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Botschutz: Captcha nur bei Verdacht (statt wie im Original stündlich für alle).
 * EINZIGE Stelle für die Regeln; GameController::init ruft guard() bei jedem Seitenaufruf.
 *
 * Auslöser (Server-Optionen bot_*):
 *  - rate     : mehr als bot_rate_per_min Seitenaufrufe in 60 s
 *  - rhythm   : 25 Aufrufe in auffällig gleichem Takt (Streuung < 5 % des Mittels, 2–300 s)
 *  - activity : in den letzten 7 Tagen ≥ bot_suspicious_days Tage mit ≥ bot_max_active_hours
 *               aktiven Stunden (player_activity), höchstens alle 12 h
 *  - interval : optional alle bot_check_interval_min Minuten aktiver Nutzung
 *  - admin    : von Hand ausgelöst (Admin → Server → Botschutz)
 * Eine offene Prüfung steht in bot_checks (solved_at NULL) und gilt geräteübergreifend:
 * jede Spielseite leitet auf /game/{slug}/verify um, bis das Captcha gelöst ist.
 * bot_max_failures Fehlversuche → Sperre für bot_lock_minutes. Chat-Abfragen zählen nicht.
 *
 * Captcha: 5 Ziffern als verzerrte SVG-Linienzüge mit Störlinien (ohne GD), Antwort nur
 * als Hash in der Session, 10 Minuten gültig, nach jedem Versuch neu.
 */
final class BotGuard
{
    private const DIGITS = [
        2 => [[[1, 4], [3, 1], [7, 1], [9, 4], [9, 6], [1, 15], [9, 15]]],
        3 => [[[1, 2], [8, 1], [9, 4], [8, 7], [4, 8], [8, 9], [9, 12], [8, 15], [1, 14]]],
        4 => [[[7, 15], [7, 1], [1, 11], [9, 11]]],
        5 => [[[9, 1], [2, 1], [1, 7], [6, 6], [9, 9], [9, 12], [7, 15], [1, 14]]],
        6 => [[[8, 1], [4, 1], [1, 6], [1, 13], [3, 15], [7, 15], [9, 12], [9, 10], [7, 8], [3, 8], [1, 10]]],
        7 => [[[1, 1], [9, 1], [4, 15]], [[3, 8], [8, 8]]],
        8 => [[[5, 8], [2, 6], [2, 3], [4, 1], [6, 1], [8, 3], [8, 6], [5, 8], [1, 11], [2, 14], [4, 15], [6, 15], [8, 14], [9, 11], [5, 8]]],
        9 => [[[9, 6], [7, 8], [3, 8], [1, 6], [1, 3], [3, 1], [7, 1], [9, 4], [9, 10], [7, 15], [2, 15]]],
    ];
    public const REASONS = [
        'rate'     => 'Sehr viele Aufrufe pro Minute',
        'rhythm'   => 'Gleichmäßiger Takt',
        'activity' => 'Ungewöhnlich lange Onlinezeiten',
        'interval' => 'Regelmäßige Prüfung',
        'admin'    => 'Vom Admin ausgelöst',
    ];
    public const RHYTHM_CV = 0.05;      // Streuung der Abstände darunter = Uhrwerk
    private const GRACE = 600;          // nach gelöster Prüfung 10 min Ruhe für rate/rhythm
    private const CAPTCHA_TTL = 600;

    public static function cfg(array $cfg): array
    {
        static $d = null;
        $d ??= require ROOT . '/config/server_defaults.php';
        $g = fn(string $k) => (int)($cfg[$k] ?? $d[$k] ?? 0);
        return [
            'enabled'  => $g('bot_protection') === 1,
            'rate'     => max(0, $g('bot_rate_per_min')),
            'rhythm'   => $g('bot_rhythm_check') === 1,
            'hours'    => max(0, min(24, $g('bot_max_active_hours'))),
            'days'     => max(1, min(7, $g('bot_suspicious_days'))),
            'interval' => max(0, $g('bot_check_interval_min')),
            'failures' => max(1, $g('bot_max_failures')),
            'lock'     => max(1, $g('bot_lock_minutes')),
        ];
    }

    public static function ensureTable(Database $db): void
    {
        static $done = [];
        if (isset($done[spl_object_id($db)])) return;
        $done[spl_object_id($db)] = true;
        $db->execute(
            "CREATE TABLE IF NOT EXISTS bot_checks (
                id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
                player_id    INT UNSIGNED NOT NULL,
                reason       VARCHAR(16)  NOT NULL,
                detail       VARCHAR(255) DEFAULT NULL,
                failures     INT UNSIGNED NOT NULL DEFAULT 0,
                locked_until DATETIME     DEFAULT NULL,
                created_at   DATETIME     NOT NULL,
                solved_at    DATETIME     DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_player_open (player_id, solved_at),
                KEY idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /** Offene Prüfung des Spielers oder null. */
    public static function pending(Database $db, int $pid): ?array
    {
        return $db->fetchOne(
            "SELECT * FROM bot_checks WHERE player_id = ? AND solved_at IS NULL ORDER BY id DESC LIMIT 1", [$pid]
        ) ?: null;
    }

    /** Prüfung anlegen (keine zweite, solange eine offen ist). */
    public static function challenge(Database $db, int $pid, string $reason, string $detail = ''): void
    {
        if (self::pending($db, $pid)) return;
        $db->insert('bot_checks', [
            'player_id' => $pid, 'reason' => $reason, 'detail' => mb_substr($detail, 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Bei jedem Seitenaufruf: Verdacht prüfen, bei offener Prüfung zur Captcha-Seite umleiten.
     * $isVerifyPage = true auf der Captcha-Seite selbst (kein Umleiten, nichts zählen).
     */
    public static function guard(Database $db, string $slug, array $serverCfg, int $pid, bool $isVerifyPage = false): void
    {
        $c = self::cfg($serverCfg);
        if (!$c['enabled'] || $isVerifyPage) return;
        try {
            $now = time();
            $st  = &$_SESSION['__bot'][$slug];
            if (!is_array($st ?? null)) $st = ['t' => [], 'ok' => 0, 'since' => $now, 'act' => 0];

            if (!self::pending($db, $pid)) {
                $st['t'][] = $now;
                if (count($st['t']) > 40) $st['t'] = array_slice($st['t'], -40);
                self::measure($db, $pid, $st, $now);
                [$reason, $detail] = self::suspicion($db, $pid, $c, $st, $now);
                if ($reason === null) return;
                self::challenge($db, $pid, $reason, $detail);
            }
        } catch (\Throwable) {
            // Tabelle fehlt (Migration noch nicht gelaufen) → anlegen; sonst nie das Spiel blockieren
            try { self::ensureTable($db); } catch (\Throwable) {}
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $_SESSION['__bot_return'][$slug] = $_SERVER['REQUEST_URI'] ?? null;
        }
        header('Location: ' . url('/game/' . $slug . '/verify'));
        exit;
    }

    // ─── Messwerte (Protokoll für Admin/Support) ─────────────────────────────

    /** Takt der letzten 25 Aufrufe: [mittlerer Abstand s, Streuung (Variationskoeffizient)] oder null. */
    public static function rhythmOf(array $t): ?array
    {
        if (count($t) < 25) return null;
        $last = array_slice($t, -25);
        $iv = [];
        for ($i = 1; $i < count($last); $i++) $iv[] = $last[$i] - $last[$i - 1];
        $mean = array_sum($iv) / count($iv);
        if ($mean <= 0) return null;
        $var = array_sum(array_map(fn($x) => ($x - $mean) ** 2, $iv)) / count($iv);
        return [$mean, sqrt($var) / $mean];
    }

    /**
     * Dieselben Werte, nach denen guard() entscheidet, je Stunde sammeln: Aufrufe, Spitze pro
     * Minute, gleichmäßigster Takt (nur bei 2–300 s Abstand, wie die Prüfung). In der Session
     * gepuffert, in `bot_metrics` höchstens alle 5 min bzw. beim Stundenwechsel geschrieben.
     */
    private static function measure(Database $db, int $pid, array &$st, int $now): void
    {
        $hour = date('Y-m-d H', $now);
        $m = &$st['m'];
        if (!is_array($m ?? null) || ($m['h'] ?? '') !== $hour) {
            if (is_array($m ?? null) && ($m['n'] ?? 0) > 0) self::flushMetrics($db, $pid, $m);
            $m = ['h' => $hour, 'n' => 0, 'pm' => 0, 'cv' => null, 'iv' => null, 'w' => $now];
        }
        $m['n']++;
        $m['pm'] = max((int)$m['pm'], count(array_filter($st['t'], fn($x) => $x >= $now - 60)));
        $r = self::rhythmOf($st['t']);
        if ($r && $r[0] >= 2 && $r[0] <= 300 && ($m['cv'] === null || $r[1] < $m['cv'])) {
            $m['cv'] = $r[1]; $m['iv'] = $r[0];
        }
        if ($now - (int)$m['w'] >= 300) {
            self::flushMetrics($db, $pid, $m);
            $m = ['h' => $hour, 'n' => 0, 'pm' => 0, 'cv' => null, 'iv' => null, 'w' => $now];
        }
    }

    private static function flushMetrics(Database $db, int $pid, array $m): void
    {
        [$day, $h] = explode(' ', (string)$m['h']);
        $cv = $m['cv'] === null ? null : (int)round($m['cv'] * 1000);
        $iv = $m['iv'] === null ? null : (int)round($m['iv'] * 10);
        $sql = "INSERT INTO bot_metrics (player_id, day, hour, requests, max_per_min, min_cv, cv_interval)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE requests = requests + VALUES(requests),
                    max_per_min = GREATEST(max_per_min, VALUES(max_per_min)),
                    cv_interval = IF(VALUES(min_cv) IS NOT NULL AND (min_cv IS NULL OR VALUES(min_cv) < min_cv), VALUES(cv_interval), cv_interval),
                    min_cv = IF(VALUES(min_cv) IS NOT NULL AND (min_cv IS NULL OR VALUES(min_cv) < min_cv), VALUES(min_cv), min_cv)";
        $args = [$pid, $day, (int)$h, (int)$m['n'], (int)$m['pm'], $cv, $iv];
        try {
            $db->execute($sql, $args);
        } catch (\Throwable) {
            try { self::ensureMetricsTable($db); $db->execute($sql, $args); } catch (\Throwable) {}
        }
    }

    public static function ensureMetricsTable(Database $db): void
    {
        $db->execute(
            "CREATE TABLE IF NOT EXISTS bot_metrics (
                player_id   INT UNSIGNED      NOT NULL,
                day         DATE              NOT NULL,
                hour        TINYINT UNSIGNED  NOT NULL,
                requests    INT UNSIGNED      NOT NULL DEFAULT 0,
                max_per_min SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                min_cv      SMALLINT UNSIGNED DEFAULT NULL,
                cv_interval INT UNSIGNED      DEFAULT NULL,
                PRIMARY KEY (player_id, day, hour),
                KEY idx_day (day)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Messwerte der letzten $days Tage, neuester Tag zuerst:
     * [['day' => 'Y-m-d', 'hours' => [0..23 => null|['n','pm','cv' (Anteil),'iv' (s)]]], …]
     */
    public static function metrics(Database $db, int $pid, int $days = 7): array
    {
        $have = [];
        try {
            foreach ($db->fetchAll(
                "SELECT day, hour, requests, max_per_min, min_cv, cv_interval FROM bot_metrics WHERE player_id = ? AND day >= ?",
                [$pid, date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]
            ) as $r) {
                $have[(string)$r['day']][(int)$r['hour']] = [
                    'n'  => (int)$r['requests'], 'pm' => (int)$r['max_per_min'],
                    'cv' => $r['min_cv'] === null ? null : (int)$r['min_cv'] / 1000,
                    'iv' => $r['cv_interval'] === null ? null : (int)$r['cv_interval'] / 10,
                ];
            }
        } catch (\Throwable) {}
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $out[] = ['day' => $d, 'hours' => $have[$d] ?? []];
        }
        return $out;
    }

    /** Alle Prüfungen eines Spielers, neueste zuerst. */
    public static function checks(Database $db, int $pid, int $limit = 30): array
    {
        try {
            return $db->fetchAll("SELECT * FROM bot_checks WHERE player_id = ? ORDER BY id DESC LIMIT " . max(1, $limit), [$pid]);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array{0: ?string, 1: string} Grund + Detail oder [null, ''] */
    private static function suspicion(Database $db, int $pid, array $c, array &$st, int $now): array
    {
        $calm = $now - (int)$st['ok'] < self::GRACE;
        $t = $st['t'];

        if (!$calm && $c['rate'] > 0) {
            $perMin = count(array_filter($t, fn($x) => $x >= $now - 60));
            if ($perMin > $c['rate']) return ['rate', "{$perMin} Aufrufe in 60 s"];
        }
        if (!$calm && $c['rhythm'] && ($r = self::rhythmOf($t))) {
            [$mean, $cv] = $r;
            if ($mean >= 2 && $mean <= 300 && $cv < self::RHYTHM_CV) {
                $st['t'] = [];
                return ['rhythm', sprintf('24 Abstände ≈ %.1f s (Streuung %.1f %%)', $mean, $cv * 100)];
            }
        }
        if ($c['interval'] > 0 && $now - max((int)$st['ok'], (int)$st['since']) > $c['interval'] * 60) {
            return ['interval', "alle {$c['interval']} min"];
        }
        // Onlinezeiten höchstens einmal pro Stunde und Sitzung nachsehen
        if ($c['hours'] > 0 && $now - (int)$st['act'] >= 3600) {
            $st['act'] = $now;
            $recent = (int)$db->fetchValue(
                "SELECT COUNT(*) FROM bot_checks WHERE player_id = ? AND reason = 'activity' AND created_at >= ?",
                [$pid, date('Y-m-d H:i:s', $now - 12 * 3600)]
            );
            if (!$recent) {
                $days = self::longDays($db, $pid, $c['hours']);
                if (count($days) >= $c['days']) {
                    return ['activity', count($days) . ' Tage mit ≥ ' . $c['hours'] . ' aktiven Stunden (max. ' . max($days) . ')'];
                }
            }
        }
        return [null, ''];
    }

    /** Tage der letzten 7 mit mindestens $hours aktiven Stunden: [Tag => Stunden]. */
    public static function longDays(Database $db, int $pid, int $hours): array
    {
        $out = [];
        try {
            foreach ($db->fetchAll(
                "SELECT day, COUNT(*) AS h FROM player_activity WHERE player_id = ? AND day >= ? AND level >= 2 GROUP BY day",
                [$pid, date('Y-m-d', strtotime('-6 days'))]
            ) as $r) {
                if ((int)$r['h'] >= $hours) $out[(string)$r['day']] = (int)$r['h'];
            }
        } catch (\Throwable) {}
        return $out;
    }

    // ─── Captcha ─────────────────────────────────────────────────────────────

    /** Neues Captcha erzeugen; gibt das SVG als data-URI zurück. */
    public static function newCaptcha(string $slug): string
    {
        $digits = '';
        for ($i = 0; $i < 5; $i++) $digits .= (string)array_rand(self::DIGITS);
        $_SESSION['__bot_cap'][$slug] = ['h' => hash('sha256', $digits . session_id()), 'at' => time()];
        return 'data:image/svg+xml;base64,' . base64_encode(self::svg($digits));
    }

    private static function svg(string $digits): string
    {
        $W = 240; $H = 80;
        $r = fn(float $a, float $b) => $a + (random_int(0, 10000) / 10000) * ($b - $a);
        $col = ['#9fd8ff', '#ffd38a', '#b7f5c0', '#f5b7e8', '#e8e8f8', '#ffb3a1'];
        $paths = [];
        foreach (str_split($digits) as $i => $d) {
            $sc  = $r(2.2, 2.8);
            $ang = deg2rad($r(-18, 18));
            $sk  = $r(-0.25, 0.25);
            $ox  = 22 + $i * 42 + $r(-5, 5);
            $oy  = $H / 2 + $r(-7, 7);
            $c   = $col[random_int(0, count($col) - 1)];
            $w   = $r(2.6, 3.6);
            foreach (self::DIGITS[(int)$d] as $line) {
                $pts = [];
                foreach ($line as [$x, $y]) {
                    $x = ($x - 5 + $r(-0.5, 0.5)) * $sc; $y = ($y - 8 + $r(-0.5, 0.5)) * $sc;
                    $x += $sk * $y;
                    $pts[] = sprintf('%.1f %.1f', $ox + $x * cos($ang) - $y * sin($ang), $oy + $x * sin($ang) + $y * cos($ang));
                }
                $paths[] = '<path d="M' . implode(' L', $pts) . '" stroke="' . $c . '" stroke-width="' . sprintf('%.1f', $w)
                         . '" fill="none" stroke-linecap="round" stroke-linejoin="round"/>';
            }
        }
        for ($i = 0; $i < 7; $i++) {
            $paths[] = sprintf(
                '<path d="M%.1f %.1f C%.1f %.1f %.1f %.1f %.1f %.1f" stroke="%s" stroke-width="%.1f" fill="none" opacity=".75"/>',
                $r(-10, 40), $r(0, $H), $r(40, 120), $r(-20, $H + 20), $r(120, 200), $r(-20, $H + 20), $r(200, $W + 10), $r(0, $H),
                $col[random_int(0, count($col) - 1)], $r(1.2, 2.4)
            );
        }
        for ($i = 0; $i < 45; $i++) {
            $paths[] = sprintf('<circle cx="%.1f" cy="%.1f" r="%.1f" fill="%s" opacity=".7"/>',
                $r(0, $W), $r(0, $H), $r(0.6, 1.8), $col[random_int(0, count($col) - 1)]);
        }
        shuffle($paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '">'
             . '<rect width="100%" height="100%" fill="#0b1222"/>' . implode('', $paths) . '</svg>';
    }

    /** Antwort prüfen. Rückgabe ['ok' => bool, 'error' => …, 'locked_until' => …]. */
    public static function verify(Database $db, string $slug, array $serverCfg, int $pid, string $answer): array
    {
        $c = self::cfg($serverCfg);
        $p = self::pending($db, $pid);
        if (!$p) return ['ok' => true];
        if (!empty($p['locked_until']) && strtotime((string)$p['locked_until']) > time()) {
            return ['ok' => false, 'error' => 'Zu viele Fehlversuche – bitte warte bis ' . date('H:i', strtotime((string)$p['locked_until'])) . ' Uhr.'];
        }
        $cap = $_SESSION['__bot_cap'][$slug] ?? null;
        unset($_SESSION['__bot_cap'][$slug]);
        $answer = preg_replace('/\D/', '', $answer) ?? '';
        $good = is_array($cap) && time() - (int)$cap['at'] <= self::CAPTCHA_TTL
             && hash_equals((string)$cap['h'], hash('sha256', $answer . session_id()));
        if ($good) {
            $db->execute("UPDATE bot_checks SET solved_at = ? WHERE player_id = ? AND solved_at IS NULL", [date('Y-m-d H:i:s'), $pid]);
            $_SESSION['__bot'][$slug] = ['t' => [], 'ok' => time(), 'since' => time(), 'act' => time()];
            ActionLog::player($slug, $pid, 'bot_check_solved', ['reason' => $p['reason'], 'failures' => (int)$p['failures']]);
            return ['ok' => true];
        }
        $fails = (int)$p['failures'] + 1;
        $lock  = $fails % $c['failures'] === 0 ? date('Y-m-d H:i:s', time() + $c['lock'] * 60) : null;
        $db->execute("UPDATE bot_checks SET failures = ?, locked_until = COALESCE(?, locked_until) WHERE id = ?", [$fails, $lock, (int)$p['id']]);
        return ['ok' => false, 'error' => $lock
            ? "Zu viele Fehlversuche – gesperrt für {$c['lock']} Minuten."
            : 'Das war leider nicht richtig. Bitte versuche es mit dem neuen Bild noch einmal.'];
    }

    /** Rücksprung-URL nach gelöstem Captcha (nur eigene Spielseiten). */
    public static function returnUrl(string $slug): string
    {
        $u = (string)($_SESSION['__bot_return'][$slug] ?? '');
        unset($_SESSION['__bot_return'][$slug]);
        return ($u !== '' && str_contains($u, '/game/' . $slug) && !str_contains($u, '/verify') && !str_contains($u, '//'))
            ? $u : url('/game/' . $slug);
    }

    // ─── Admin ───────────────────────────────────────────────────────────────

    /**
     * Übersicht „Auffällige Spieler“: alle mit Prüfungen in $days Tagen oder auffälligen
     * Onlinezeiten. Rückgabe je Spieler: name, coord, checks, open, failures, solved,
     * reasons [grund => n], last, locked_until, long_days [Tag => Stunden], max_hours.
     */
    public static function overview(Database $db, array $serverCfg, int $days = 14): array
    {
        self::ensureTable($db);
        $c = self::cfg($serverCfg);
        $rows = [];
        foreach ($db->fetchAll(
            "SELECT b.*, p.player_name, sec.number AS sn, sys.system_number AS sysn
               FROM bot_checks b JOIN players p ON p.id = b.player_id
               LEFT JOIN systems sys ON sys.player_id = p.id LEFT JOIN sectors sec ON sec.id = sys.sector_id
              WHERE b.created_at >= ? ORDER BY b.id DESC",
            [date('Y-m-d H:i:s', strtotime("-{$days} days"))]
        ) as $b) {
            $pid = (int)$b['player_id'];
            $r = &$rows[$pid];
            $r ??= ['id' => $pid, 'name' => $b['player_name'], 'coord' => ($b['sn'] ?? '?') . ':' . ($b['sysn'] ?? '?'),
                    'checks' => 0, 'open' => null, 'failures' => 0, 'solved' => 0, 'reasons' => [], 'last' => $b['created_at'],
                    'locked_until' => null, 'details' => []];
            $r['checks']++;
            $r['failures'] += (int)$b['failures'];
            if ($b['solved_at']) $r['solved']++; elseif (!$r['open']) { $r['open'] = $b; $r['locked_until'] = $b['locked_until']; }
            $r['reasons'][$b['reason']] = ($r['reasons'][$b['reason']] ?? 0) + 1;
            if (count($r['details']) < 3 && $b['detail']) $r['details'][] = $b['detail'];
            unset($r);
        }
        // Onlinezeiten der letzten 7 Tage (auch ohne Prüfung)
        $hours = max(1, $c['hours'] ?: 20);
        try {
            $act = $db->fetchAll(
                "SELECT a.player_id, a.day, COUNT(*) AS h, p.player_name, sec.number AS sn, sys.system_number AS sysn
                   FROM player_activity a JOIN players p ON p.id = a.player_id AND COALESCE(p.is_npc, 0) = 0
                   LEFT JOIN systems sys ON sys.player_id = p.id LEFT JOIN sectors sec ON sec.id = sys.sector_id
                  WHERE a.day >= ? AND a.level >= 2 GROUP BY a.player_id, a.day",
                [date('Y-m-d', strtotime('-6 days'))]
            );
        } catch (\Throwable) { $act = []; }
        $maxH = [];
        foreach ($act as $a) {
            $pid = (int)$a['player_id'];
            $maxH[$pid] = max($maxH[$pid] ?? 0, (int)$a['h']);
            if ((int)$a['h'] < $hours) continue;
            $r = &$rows[$pid];
            $r ??= ['id' => $pid, 'name' => $a['player_name'], 'coord' => ($a['sn'] ?? '?') . ':' . ($a['sysn'] ?? '?'),
                    'checks' => 0, 'open' => null, 'failures' => 0, 'solved' => 0, 'reasons' => [], 'last' => null,
                    'locked_until' => null, 'details' => []];
            $r['long_days'][(string)$a['day']] = (int)$a['h'];
            unset($r);
        }
        foreach ($rows as $pid => &$r) {
            $r['long_days'] ??= [];
            $r['max_hours'] = $maxH[$pid] ?? 0;
            // Verdachtsstufe für die Sortierung: offene/gesperrte Prüfungen, Fehlversuche, lange Tage
            $r['score'] = ($r['open'] ? 50 : 0) + ($r['locked_until'] ? 30 : 0) + $r['failures'] * 5
                        + count($r['long_days']) * 8 + ($r['reasons']['rhythm'] ?? 0) * 10 + ($r['reasons']['rate'] ?? 0) * 4;
        }
        unset($r);
        uasort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
        return $rows;
    }

    /** Offene Prüfung aufheben (Admin). */
    public static function dismiss(Database $db, int $pid): void
    {
        self::ensureTable($db);
        $db->execute("UPDATE bot_checks SET solved_at = ?, detail = CONCAT(COALESCE(detail, ''), ' · vom Admin aufgehoben')
                       WHERE player_id = ? AND solved_at IS NULL", [date('Y-m-d H:i:s'), $pid]);
    }
}
