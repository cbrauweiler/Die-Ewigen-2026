<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Umfragen – Portal-DB `polls` + `poll_votes`.
 *
 * Eine Umfrage gilt für alle (server_id NULL) oder einen Server (nur dessen Mitglieder).
 * Angezeigt wird sie im Portal (Übersicht) und im Spiel (Übersicht des Servers bzw. bei
 * globalen Umfragen auf jedem Server). Abstimmen: POST /poll/{id}/vote, eine Stimme je
 * Account (bei Mehrfachauswahl eine Zeile je Option), danach nicht mehr änderbar.
 * Ergebnisse: `results` = always (sofort für alle) | vote (nach eigener Stimme, Standard) |
 * end (erst nach Ende). Umfragen mit ends_at in der Vergangenheit oder closed_at sind beendet
 * und bleiben noch RECENT_DAYS Tage mit Ergebnis sichtbar.
 * Verwaltung: /admin/polls – Super-Admins alle, Server-Admins nur für ihre Server.
 */
final class Polls
{
    public const RESULTS = [
        'vote'   => 'nach eigener Stimme',
        'always' => 'immer (auch ohne Stimme)',
        'end'    => 'erst nach Ende',
    ];
    public const MAX_OPTIONS = 10;
    public const RECENT_DAYS = 7;

    private static bool $ready = false;

    public static function ensureTables(Database $portal): void
    {
        if (self::$ready) return;
        $portal->execute("CREATE TABLE IF NOT EXISTS `polls` (
            `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `server_id`   INT UNSIGNED NULL,
            `question`    VARCHAR(200) NOT NULL,
            `description` TEXT         NULL,
            `options`     JSON         NOT NULL,
            `multi`       TINYINT(1)   NOT NULL DEFAULT 0,
            `results`     VARCHAR(10)  NOT NULL DEFAULT 'vote',
            `ends_at`     DATETIME     NULL,
            `closed_at`   DATETIME     NULL,
            `created_by`  INT UNSIGNED NULL,
            `created_at`  DATETIME     NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_polls_server` (`server_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $portal->execute("CREATE TABLE IF NOT EXISTS `poll_votes` (
            `poll_id`    INT UNSIGNED     NOT NULL,
            `account_id` INT UNSIGNED     NOT NULL,
            `option_idx` TINYINT UNSIGNED NOT NULL,
            `created_at` DATETIME         NOT NULL,
            PRIMARY KEY (`poll_id`, `account_id`, `option_idx`),
            KEY `idx_poll_votes_account` (`account_id`),
            CONSTRAINT `fk_poll_votes_poll` FOREIGN KEY (`poll_id`) REFERENCES `polls` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_poll_votes_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$ready = true;
    }

    public static function isOpen(array $poll): bool
    {
        if (!empty($poll['closed_at'])) return false;
        return empty($poll['ends_at']) || strtotime((string)$poll['ends_at']) > time();
    }

    /**
     * Umfragen für einen Account: laufende + kürzlich beendete.
     * $serverId = Spielansicht (globale + dieser Server), null = Portal (globale + alle eigenen Server).
     * Jede Umfrage kommt mit 'opts', 'my' (eigene Optionen), 'show' (Ergebnis sichtbar), 'counts', 'voters'.
     */
    public static function forAccount(Database $portal, int $accountId, ?int $serverId = null): array
    {
        try {
            self::ensureTables($portal);
            if ($serverId !== null) {
                $servers = [$serverId];
            } else {
                $servers = array_map('intval', array_column(
                    $portal->fetchAll("SELECT server_id FROM server_members WHERE account_id = ?", [$accountId]), 'server_id'));
            }
            $since = date('Y-m-d H:i:s', time() - self::RECENT_DAYS * 86400);
            $cond  = 'p.server_id IS NULL' . ($servers ? ' OR p.server_id IN (' . implode(',', array_fill(0, count($servers), '?')) . ')' : '');
            $rows = $portal->fetchAll(
                "SELECT p.*, s.name AS server_name FROM polls p LEFT JOIN servers s ON s.id = p.server_id
                  WHERE ({$cond})
                    AND COALESCE(p.closed_at, p.ends_at, '9999-12-31') > ?
                  ORDER BY (p.closed_at IS NULL AND (p.ends_at IS NULL OR p.ends_at > ?)) DESC, p.id DESC
                  LIMIT 10",
                array_merge($servers, [$since, date('Y-m-d H:i:s')])
            );
            return array_map(fn($p) => self::decorate($portal, $p, $accountId), $rows);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Ergebnisse, eigene Stimme, Sichtbarkeit anhängen. */
    public static function decorate(Database $portal, array $p, ?int $accountId): array
    {
        $p['opts'] = json_decode((string)$p['options'], true) ?: [];
        $p['open'] = self::isOpen($p);
        $counts = array_fill(0, count($p['opts']), 0);
        foreach ($portal->fetchAll("SELECT option_idx, COUNT(*) AS n FROM poll_votes WHERE poll_id = ? GROUP BY option_idx", [(int)$p['id']]) as $r) {
            if (isset($counts[(int)$r['option_idx']])) $counts[(int)$r['option_idx']] = (int)$r['n'];
        }
        $p['counts'] = $counts;
        $p['voters'] = (int)$portal->fetchValue("SELECT COUNT(DISTINCT account_id) FROM poll_votes WHERE poll_id = ?", [(int)$p['id']]);
        $p['my'] = $accountId ? array_map('intval', array_column(
            $portal->fetchAll("SELECT option_idx FROM poll_votes WHERE poll_id = ? AND account_id = ?", [(int)$p['id'], $accountId]), 'option_idx')) : [];
        $p['show'] = match ($p['results']) {
            'always' => true,
            'end'    => !$p['open'],
            default  => !$p['open'] || $p['my'] !== [],
        };
        return $p;
    }

    /** @return array{ok:bool, error?:string} */
    public static function vote(Database $portal, int $accountId, int $pollId, array $choices): array
    {
        self::ensureTables($portal);
        $p = $portal->fetchOne("SELECT * FROM polls WHERE id = ?", [$pollId]);
        if (!$p) return ['ok' => false, 'error' => 'Umfrage nicht gefunden.'];
        if (!self::isOpen($p)) return ['ok' => false, 'error' => 'Die Umfrage ist beendet.'];
        if ($p['server_id'] !== null && !$portal->fetchValue(
            "SELECT 1 FROM server_members WHERE server_id = ? AND account_id = ?", [(int)$p['server_id'], $accountId]
        )) {
            return ['ok' => false, 'error' => 'Diese Umfrage ist nur für Spieler des Servers.'];
        }
        $opts = json_decode((string)$p['options'], true) ?: [];
        $choices = array_values(array_unique(array_filter(array_map('intval', $choices),
            fn($i) => $i >= 0 && $i < count($opts))));
        if (!$choices) return ['ok' => false, 'error' => 'Bitte eine Antwort wählen.'];
        if (!(int)$p['multi']) $choices = [$choices[0]];
        if ($portal->fetchValue("SELECT 1 FROM poll_votes WHERE poll_id = ? AND account_id = ? LIMIT 1", [$pollId, $accountId])) {
            return ['ok' => false, 'error' => 'Du hast schon abgestimmt.'];
        }
        $now = date('Y-m-d H:i:s');
        foreach ($choices as $i) {
            $portal->execute(
                "INSERT IGNORE INTO poll_votes (poll_id, account_id, option_idx, created_at) VALUES (?, ?, ?, ?)",
                [$pollId, $accountId, $i, $now]
            );
        }
        return ['ok' => true];
    }

    /** @return array{ok:bool, error?:string, id?:int} */
    public static function create(Database $portal, int $adminId, array $in, ?array $allowedServers): array
    {
        self::ensureTables($portal);
        $q = trim(preg_replace('/\s+/u', ' ', (string)($in['question'] ?? '')) ?? '');
        if (mb_strlen($q) < 5) return ['ok' => false, 'error' => 'Bitte eine Frage eingeben.'];
        $opts = [];
        foreach (preg_split('/\R/u', (string)($in['options'] ?? '')) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !in_array($line, $opts, true)) $opts[] = mb_substr($line, 0, 120);
        }
        if (count($opts) < 2) return ['ok' => false, 'error' => 'Mindestens zwei Antworten (eine je Zeile).'];
        if (count($opts) > self::MAX_OPTIONS) return ['ok' => false, 'error' => 'Höchstens ' . self::MAX_OPTIONS . ' Antworten.'];

        $serverId = (int)($in['server_id'] ?? 0) ?: null;
        if ($allowedServers !== null && ($serverId === null || !in_array($serverId, $allowedServers, true))) {
            return ['ok' => false, 'error' => 'Du darfst nur Umfragen für deine Server anlegen.'];
        }
        $ends = trim((string)($in['ends_at'] ?? ''));
        $endsAt = $ends !== '' ? strtotime($ends) : false;
        if ($ends !== '' && (!$endsAt || $endsAt <= time())) return ['ok' => false, 'error' => 'Das Ende muss in der Zukunft liegen.'];

        $id = $portal->insert('polls', [
            'server_id'   => $serverId,
            'question'    => mb_substr($q, 0, 200),
            'description' => trim((string)($in['description'] ?? '')) ?: null,
            'options'     => json_encode($opts, JSON_UNESCAPED_UNICODE),
            'multi'       => !empty($in['multi']) ? 1 : 0,
            'results'     => isset(self::RESULTS[$in['results'] ?? '']) ? $in['results'] : 'vote',
            'ends_at'     => $endsAt ? date('Y-m-d H:i:s', $endsAt) : null,
            'created_by'  => $adminId,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
        return ['ok' => true, 'id' => $id];
    }

    /** Alle Umfragen für die Verwaltung. $serverIds = null → alle. */
    public static function adminList(Database $portal, ?array $serverIds): array
    {
        self::ensureTables($portal);
        if ($serverIds !== null && !$serverIds) return [];
        $where = $serverIds === null ? '' : ' WHERE p.server_id IN (' . implode(',', array_fill(0, count($serverIds), '?')) . ')';
        $rows = $portal->fetchAll(
            "SELECT p.*, s.name AS server_name, a.username AS creator FROM polls p
               LEFT JOIN servers s ON s.id = p.server_id LEFT JOIN accounts a ON a.id = p.created_by
             {$where} ORDER BY p.id DESC LIMIT 100", $serverIds ?? []);
        return array_map(function ($p) use ($portal) { $d = self::decorate($portal, $p, null); $d['show'] = true; return $d; }, $rows);
    }
}
