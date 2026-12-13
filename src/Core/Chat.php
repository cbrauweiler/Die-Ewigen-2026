<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Live-Chat wie im Original (de_2.0 chat.php / de_ajaxrpc.php managechat).
 *
 * Ein gemeinsamer Verlauf aus fünf Kanälen, geschrieben wird in einen davon:
 *   sector   – eigener Sektor                          (Server-DB chat_messages)
 *   alliance – nur die eigene Allianz                  (Server-DB chat_messages)
 *   meta     – eigene Allianz + Bündnispartner         (Server-DB chat_messages, channel_id = Allianz des Schreibers)
 *   server   – alle Spieler dieses Servers             (Server-DB chat_messages)
 *   global   – serverübergreifend                      (Portal-DB chat_global)
 *
 * Kommunikationssperre (players.hyperfunk_banned_until) gilt auch für den Chat.
 * Ignorieren (Portal chat_ignore, je Account) blendet Sektor/Server/Global aus, Allianz/Meta nie.
 * Texte werden roh gespeichert und im Browser per textContent ausgegeben.
 */
final class Chat
{
    public const CHANNELS   = ['sector' => 'Sektor', 'alliance' => 'Allianz', 'meta' => 'Meta', 'server' => 'Server', 'global' => 'Global'];
    /** Präfix der Sektorstatus-Meldungen (ChatController::sectorAlert) – nur sie lassen sich in Meta teilen. */
    public const ALERT_PREFIX = '🚨 Sektorstatus';
    public const MAX_LENGTH = 500;
    public const MIN_GAP    = 2;     // Sekunden zwischen zwei Nachrichten desselben Accounts
    public const INITIAL    = 60;    // Nachrichten beim ersten Laden je Quelle
    public const KEEP_DAYS  = 14;    // ältere Nachrichten werden gelegentlich gelöscht

    private static array $ready = [];

    // ─── Tabellen ────────────────────────────────────────────────────────────

    public static function ensureTables(Database $db, Database $portal): void
    {
        $k = spl_object_id($db) . '/' . spl_object_id($portal);
        if (isset(self::$ready[$k])) return;
        try {
            $db->execute("CREATE TABLE IF NOT EXISTS `chat_messages` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `channel`     VARCHAR(10)  NOT NULL,
                `channel_id`  INT UNSIGNED NOT NULL DEFAULT 0,
                `player_id`   INT UNSIGNED NOT NULL,
                `account_id`  INT UNSIGNED NOT NULL DEFAULT 0,
                `player_name` VARCHAR(64)  NOT NULL,
                `message`     VARCHAR(500) NOT NULL,
                `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `deleted_at`  DATETIME     NULL,
                PRIMARY KEY (`id`),
                KEY `idx_chat_channel` (`channel`, `channel_id`, `id`),
                KEY `idx_chat_account` (`account_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $portal->execute("CREATE TABLE IF NOT EXISTS `chat_global` (
                `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `server_id`   INT UNSIGNED NOT NULL,
                `server_tag`  VARCHAR(32)  NOT NULL,
                `account_id`  INT UNSIGNED NOT NULL,
                `player_name` VARCHAR(64)  NOT NULL,
                `message`     VARCHAR(500) NOT NULL,
                `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `deleted_at`  DATETIME     NULL,
                PRIMARY KEY (`id`),
                KEY `idx_chatg_account` (`account_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $portal->execute("CREATE TABLE IF NOT EXISTS `chat_ignore` (
                `account_id`         INT UNSIGNED NOT NULL,
                `ignored_account_id` INT UNSIGNED NOT NULL,
                `ignored_name`       VARCHAR(64)  NOT NULL DEFAULT '',
                `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`account_id`, `ignored_account_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable) {
        }
        self::$ready[$k] = true;
    }

    // ─── Zugehörigkeit ───────────────────────────────────────────────────────

    /** Sektor, Allianz (+ Tag), Bündnispartner (id → tag) des Spielers. */
    public static function context(Database $db, int $pid): array
    {
        $sector = (int)($db->fetchValue("SELECT sector_id FROM systems WHERE player_id = ? LIMIT 1", [$pid]) ?? 0);
        $ally   = (int)($db->fetchValue("SELECT alliance_id FROM alliance_members WHERE player_id = ? LIMIT 1", [$pid]) ?? 0);
        $tag    = $ally ? (string)($db->fetchValue("SELECT tag FROM alliances WHERE id = ?", [$ally]) ?? '') : '';
        $partners = [];
        if ($ally) {
            try {
                foreach ($db->fetchAll(
                    "SELECT a.id, a.tag FROM alliance_diplomacy d
                     JOIN alliances a ON a.id = IF(d.alliance_id = ?, d.target_alliance_id, d.alliance_id)
                     WHERE d.type = 'treaty' AND d.accepted = 1 AND (d.alliance_id = ? OR d.target_alliance_id = ?)",
                    [$ally, $ally, $ally]
                ) as $r) {
                    $partners[(int)$r['id']] = (string)$r['tag'];
                }
            } catch (\Throwable) {
            }
        }
        return ['sector' => $sector, 'alliance' => $ally, 'tag' => $tag, 'partners' => $partners];
    }

    /** Account-IDs, die dieser Account ignoriert. */
    public static function ignored(Database $portal, int $accountId): array
    {
        try {
            return array_map('intval', array_column(
                $portal->fetchAll("SELECT ignored_account_id FROM chat_ignore WHERE account_id = ?", [$accountId]),
                'ignored_account_id'
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    // ─── Lesen ───────────────────────────────────────────────────────────────

    /**
     * Neue Nachrichten seit $afterServer / $afterGlobal (0 = die letzten INITIAL).
     * @return array{messages: array, last_server: int, last_global: int}
     */
    public static function fetch(Database $db, Database $portal, array $player, int $accountId,
                                 int $afterServer, int $afterGlobal, bool $withGlobal = true): array
    {
        self::ensureTables($db, $portal);
        $pid  = (int)$player['id'];
        $ctx  = self::context($db, $pid);
        $ign  = self::ignored($portal, $accountId);

        // Server-DB: Server + eigener Sektor + eigene Allianz + Meta (eigene Allianz und Bündnispartner)
        $cond   = ["channel = 'server'"];
        $params = [];
        if ($ctx['sector']) { $cond[] = "(channel = 'sector' AND channel_id = ?)"; $params[] = $ctx['sector']; }
        if ($ctx['alliance']) {
            $cond[] = "(channel = 'alliance' AND channel_id = ?)";
            $params[] = $ctx['alliance'];
            $metaIds = array_merge([$ctx['alliance']], array_keys($ctx['partners']));
            $cond[] = "(channel = 'meta' AND channel_id IN (" . implode(',', array_fill(0, count($metaIds), '?')) . "))";
            array_push($params, ...$metaIds);
        }
        $where = 'deleted_at IS NULL AND (' . implode(' OR ', $cond) . ')';
        $rows = $afterServer > 0
            ? $db->fetchAll("SELECT * FROM chat_messages WHERE id > ? AND {$where} ORDER BY id LIMIT 200", array_merge([$afterServer], $params))
            : array_reverse($db->fetchAll("SELECT * FROM chat_messages WHERE {$where} ORDER BY id DESC LIMIT " . self::INITIAL, $params));

        $lastServer = $afterServer;
        if ($afterServer === 0) {
            $lastServer = (int)($db->fetchValue("SELECT COALESCE(MAX(id), 0) FROM chat_messages") ?? 0);
        }
        $out = [];
        foreach ($rows as $r) {
            $lastServer = max($lastServer, (int)$r['id']);
            $acc = (int)$r['account_id'];
            if (!in_array($r['channel'], ['alliance', 'meta'], true) && $acc !== $accountId && in_array($acc, $ign, true)) continue;
            // Meta: Tag der Allianz des Schreibers (auch die eigene, damit man sieht, wer spricht)
            $tag = '';
            if ($r['channel'] === 'meta') {
                $cid = (int)$r['channel_id'];
                $tag = $cid === $ctx['alliance'] ? $ctx['tag'] : ($ctx['partners'][$cid] ?? '');
            }
            $out[] = self::row('s', $r, $r['channel'], $tag, $accountId);
        }

        // Portal-DB: serverübergreifend
        $lastGlobal = $afterGlobal;
        if ($withGlobal) {
            $grows = $afterGlobal > 0
                ? $portal->fetchAll("SELECT * FROM chat_global WHERE id > ? AND deleted_at IS NULL ORDER BY id LIMIT 200", [$afterGlobal])
                : array_reverse($portal->fetchAll("SELECT * FROM chat_global WHERE deleted_at IS NULL ORDER BY id DESC LIMIT " . self::INITIAL));
            if ($afterGlobal === 0) {
                $lastGlobal = (int)($portal->fetchValue("SELECT COALESCE(MAX(id), 0) FROM chat_global") ?? 0);
            }
            foreach ($grows as $r) {
                $lastGlobal = max($lastGlobal, (int)$r['id']);
                $acc = (int)$r['account_id'];
                if ($acc !== $accountId && in_array($acc, $ign, true)) continue;
                $out[] = self::row('g', $r, 'global', (string)$r['server_tag'], $accountId);
            }
        }

        usort($out, fn($a, $b) => [$a['t'], $a['k'], $a['id']] <=> [$b['t'], $b['k'], $b['id']]);
        return ['messages' => $out, 'last_server' => $lastServer, 'last_global' => $lastGlobal];
    }

    private static function row(string $kind, array $r, string $channel, string $tag, int $me): array
    {
        $ts = strtotime((string)$r['created_at']) ?: time();
        return [
            'k'    => $kind,
            'id'   => (int)$r['id'],
            'ch'   => $channel,
            'tag'  => $tag,
            'name' => (string)$r['player_name'],
            'acc'  => (int)$r['account_id'],
            'me'   => (int)$r['account_id'] === $me,
            'text' => (string)$r['message'],
            't'    => $ts,
            'time' => date('H:i', $ts),
            'day'  => date('d.m.Y', $ts),
        ];
    }

    // ─── Schreiben ───────────────────────────────────────────────────────────

    /** @return array{ok:bool, error?:string} */
    public static function send(Database $db, Database $portal, array $server, array $player, int $accountId,
                                string $channel, string $text, ?int $channelId = null): array
    {
        self::ensureTables($db, $portal);
        $text = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '');
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        if ($text === '') return ['ok' => false, 'error' => 'Leere Nachricht.'];
        if (mb_strlen($text) > self::MAX_LENGTH) $text = mb_substr($text, 0, self::MAX_LENGTH);
        if (!isset(self::CHANNELS[$channel])) return ['ok' => false, 'error' => 'Unbekannter Kanal.'];

        $pid = (int)$player['id'];
        $ban = $db->fetchValue("SELECT hyperfunk_banned_until FROM players WHERE id = ?", [$pid]);
        if ($ban && strtotime((string)$ban) > time()) {
            return ['ok' => false, 'error' => 'Kommunikationssperre bis ' . date('d.m.Y H:i', strtotime((string)$ban)) . ' Uhr.'];
        }

        // Spamschutz: gemeinsamer Abstand über beide Quellen
        $since = date('Y-m-d H:i:s', time() - self::MIN_GAP);
        if ($db->fetchValue("SELECT 1 FROM chat_messages WHERE account_id = ? AND created_at > ? LIMIT 1", [$accountId, $since])
            || $portal->fetchValue("SELECT 1 FROM chat_global WHERE account_id = ? AND created_at > ? LIMIT 1", [$accountId, $since])) {
            return ['ok' => false, 'error' => 'Bitte nicht so schnell schreiben.'];
        }

        $name = mb_substr((string)$player['player_name'], 0, 64);
        $now  = date('Y-m-d H:i:s');
        if ($channel === 'global') {
            $portal->insert('chat_global', [
                'server_id' => (int)$server['id'], 'server_tag' => mb_substr((string)$server['name'], 0, 32),
                'account_id' => $accountId, 'player_name' => $name, 'message' => $text, 'created_at' => $now,
            ]);
        } else {
            $ctx = self::context($db, $pid);
            $cid = match ($channel) { 'sector' => $ctx['sector'], 'alliance', 'meta' => $ctx['alliance'], default => 0 };
            // Sektorstatus-Meldung an die Allianz des Ziels (Aufrufer hat den Kanal geprüft)
            if ($channelId !== null && $channel === 'alliance') $cid = $channelId;
            if (($channel === 'alliance' || $channel === 'meta') && !$cid) return ['ok' => false, 'error' => 'Du bist in keiner Allianz.'];
            if ($channel === 'sector' && !$cid)   return ['ok' => false, 'error' => 'Du hast noch keinen Sektor.'];
            $db->insert('chat_messages', [
                'channel' => $channel, 'channel_id' => $cid, 'player_id' => $pid, 'account_id' => $accountId,
                'player_name' => $name, 'message' => $text, 'created_at' => $now,
            ]);
        }
        if (str_contains($text, '@')) {
            try {
                self::notifyMentions($db, $portal, $server, $player, $accountId, $channel, $cid ?? 0, $text);
            } catch (\Throwable $e) {
                error_log('[Chat] Erwähnungen: ' . $e->getMessage());   // nie das Senden stören
            }
        }
        if (mt_rand(1, 200) === 1) self::cleanup($db, $portal);
        return ['ok' => true];
    }

    /**
     * Push „Erwähnung im Chat“ (AttackNotify, Art mention): @Name wie in chat.js – längster
     * passender Spielername direkt nach dem @, Groß/klein egal. Nur Spieler, die den Kanal
     * lesen können; nicht an sich selbst; nicht, wenn der Erwähnte den Schreiber ignoriert
     * (Sektor/Server/Global – wie die Anzeige).
     */
    private static function notifyMentions(Database $db, Database $portal, array $server, array $player, int $accountId,
                                           string $channel, int $cid, string $text): void
    {
        $writer = (string)$player['player_name'];
        $label  = self::CHANNELS[$channel] ?? $channel;
        $targets = [];   // slug => [Database, [rows]]
        if ($channel === 'global') {
            foreach ($portal->fetchAll("SELECT slug FROM servers WHERE status <> 'closed'") as $srv) {
                try {
                    $sdb = Database::server((string)$srv['slug']);
                    $targets[(string)$srv['slug']] = [$sdb, $sdb->fetchAll(
                        "SELECT id, account_id, player_name FROM players WHERE is_npc = 0 AND account_id > 0")];
                } catch (\Throwable) {
                }
            }
        } else {
            $sql = "SELECT DISTINCT p.id, p.account_id, p.player_name FROM players p ";
            $args = [];
            if ($channel === 'sector') {
                $sql .= "JOIN systems s ON s.player_id = p.id WHERE s.sector_id = ?"; $args = [$cid];
            } elseif ($channel === 'alliance' || $channel === 'meta') {
                $allies = [$cid];
                if ($channel === 'meta') {
                    // Meta: Allianz des Schreibers + Bündnispartner
                    $allies = array_merge([$cid], array_keys(self::context($db, (int)$player['id'])['partners']));
                }
                $sql .= "JOIN alliance_members am ON am.player_id = p.id WHERE am.alliance_id IN ("
                      . implode(',', array_fill(0, count($allies), '?')) . ")";
                $args = $allies;
            } else {
                $sql .= "WHERE 1 = 1";
            }
            $targets[(string)$server['slug']] = [$db, $db->fetchAll($sql . " AND p.is_npc = 0 AND p.account_id > 0", $args)];
        }

        $ignoring = [];   // Accounts, die den Schreiber ignorieren (gilt nicht für Allianz/Meta)
        if (!in_array($channel, ['alliance', 'meta'], true)) {
            try {
                $ignoring = array_flip(array_map('intval', array_column($portal->fetchAll(
                    "SELECT account_id FROM chat_ignore WHERE ignored_account_id = ?", [$accountId]), 'account_id')));
            } catch (\Throwable) {
            }
        }
        $excerpt = AttackNotify::excerpt($text, 180);
        $where   = $channel === 'global' ? 'Global · ' . (string)$server['name'] : $label;
        foreach ($targets as $slug => [$sdb, $rows]) {
            $rows = array_filter($rows, fn($r) => (int)$r['account_id'] !== $accountId && !isset($ignoring[(int)$r['account_id']]));
            $hit  = self::mentioned($text, $rows);
            if (!$hit) continue;
            AttackNotify::queuePush($sdb, $slug, $hit, 'mention', fn(int $p) => [
                'title' => '💬 ' . $writer . ' hat dich erwähnt (' . $where . ')',
                'body'  => $writer . ': ' . $excerpt,
                'url'   => '/game/' . $slug . '/overview',
            ]);
        }
    }

    /** IDs der in $text per @Name erwähnten Spieler (Zeilen mit id, player_name). */
    public static function mentioned(string $text, array $rows): array
    {
        usort($rows, fn($a, $b) => mb_strlen((string)$b['player_name']) <=> mb_strlen((string)$a['player_name']));
        $lower = mb_strtolower($text);
        $hits  = [];
        $off   = 0;
        while (($pos = mb_strpos($lower, '@', $off)) !== false) {
            $rest = mb_substr($lower, $pos + 1, 80);
            foreach ($rows as $r) {
                $n = mb_strtolower((string)$r['player_name']);
                if ($n === '' || !str_starts_with($rest, $n)) continue;
                $next = mb_substr($rest, mb_strlen($n), 1);
                if ($next !== '' && preg_match('/[\p{L}\p{N}_]/u', $next)) continue;   // nur ganzes Wort
                $hits[(int)$r['id']] = true;
                break;
            }
            $off = $pos + 1;
        }
        return array_keys($hits);
    }

    /**
     * Sektorstatus-Meldung aus dem eigenen Allianzchat in den Meta-Kanal teilen
     * (Bündnispartner sehen sie dann auch). Nur Meldungen der eigenen Allianz, jede nur einmal.
     * @return array{ok:bool, error?:string}
     */
    public static function shareAlert(Database $db, Database $portal, array $server, array $player, int $accountId, int $id): array
    {
        self::ensureTables($db, $portal);
        $ctx = self::context($db, (int)$player['id']);
        if (!$ctx['alliance']) return ['ok' => false, 'error' => 'Du bist in keiner Allianz.'];
        $row = $db->fetchOne(
            "SELECT message, player_name FROM chat_messages WHERE id = ? AND channel = 'alliance' AND channel_id = ? AND deleted_at IS NULL",
            [$id, $ctx['alliance']]
        );
        if (!$row || !str_starts_with((string)$row['message'], self::ALERT_PREFIX)) {
            return ['ok' => false, 'error' => 'Nur Sektorstatus-Meldungen deiner Allianz lassen sich teilen.'];
        }
        if ($db->fetchValue(
            "SELECT 1 FROM chat_messages WHERE channel = 'meta' AND channel_id = ? AND message = ? AND created_at > ? LIMIT 1",
            [$ctx['alliance'], (string)$row['message'], date('Y-m-d H:i:s', time() - 6 * 3600)]
        )) {
            return ['ok' => false, 'error' => 'Diese Meldung steht schon im Meta-Chat.'];
        }
        return self::send($db, $portal, $server, $player, $accountId, 'meta', (string)$row['message']);
    }

    public static function cleanup(Database $db, Database $portal): void
    {
        $cut = date('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400);
        try { $db->execute("DELETE FROM chat_messages WHERE created_at < ?", [$cut]); } catch (\Throwable) {}
        try { $portal->execute("DELETE FROM chat_global WHERE created_at < ?", [$cut]); } catch (\Throwable) {}
    }

    // ─── Moderation & Ignorieren ─────────────────────────────────────────────

    /** Nachricht ausblenden (Moderation). $kind 's' = Server-DB, 'g' = global. */
    public static function delete(Database $db, Database $portal, string $kind, int $id): bool
    {
        $t = $kind === 'g' ? $portal : $db;
        $table = $kind === 'g' ? 'chat_global' : 'chat_messages';
        return $t->execute("UPDATE `{$table}` SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL", [$id]) > 0;
    }

    /** Verfasser einer Nachricht ignorieren. @return string|null Name oder null */
    public static function ignore(Database $db, Database $portal, int $accountId, string $kind, int $id): ?string
    {
        $row = $kind === 'g'
            ? $portal->fetchOne("SELECT account_id, player_name FROM chat_global WHERE id = ?", [$id])
            : $db->fetchOne("SELECT account_id, player_name FROM chat_messages WHERE id = ?", [$id]);
        if (!$row || (int)$row['account_id'] === $accountId || (int)$row['account_id'] === 0) return null;
        $portal->execute(
            "INSERT INTO chat_ignore (account_id, ignored_account_id, ignored_name) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE ignored_name = VALUES(ignored_name)",
            [$accountId, (int)$row['account_id'], mb_substr((string)$row['player_name'], 0, 64)]
        );
        return (string)$row['player_name'];
    }

    public static function unignore(Database $portal, int $accountId, int $ignoredAccountId): void
    {
        $portal->execute("DELETE FROM chat_ignore WHERE account_id = ? AND ignored_account_id = ?", [$accountId, $ignoredAccountId]);
    }

    public static function ignoreList(Database $portal, int $accountId): array
    {
        try {
            return $portal->fetchAll(
                "SELECT ignored_account_id AS acc, ignored_name AS name FROM chat_ignore WHERE account_id = ? ORDER BY ignored_name",
                [$accountId]
            );
        } catch (\Throwable) {
            return [];
        }
    }
}
