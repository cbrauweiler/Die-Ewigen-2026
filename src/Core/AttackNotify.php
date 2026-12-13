<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Angriffswarnungen außerhalb des Spiels: Mail, Browser-Push (WebPush), persönlicher Discord-Webhook.
 *
 * - queueAttack(): von FleetDispatcher::send aufgerufen, wenn das Ziel einen Angriff ENTDECKT
 *   (dieselbe Information, die es auch im Spiel bekommt – getarnte Schiffe zählen nicht mit).
 *   Schreibt nur in die Warteschlange `notify_queue` (kein Versand im Request des Angreifers).
 * - process(): cron.php jede Minute. Bündelt alles Offene je Account zu einer Meldung,
 *   höchstens eine Meldung je THROTTLE_MIN Minuten und Account.
 *
 * Einstellungen je Account (Mein Konto → Benachrichtigungen): notify_attack_mail,
 * notify_attack_push, notify_discord_webhook, notify_attack_offline (nur wenn nicht gerade im Spiel –
 * gilt für alle Arten).
 *
 * Weitere Meldungen nur als Browser-Push, je Art einzeln einschaltbar (PUSH_KINDS):
 * Kampf stattgefunden (cron/kt.php), neue Hyperfunk-Nachricht (HyperfunkController, NpcChatter),
 * Erwähnung im Chat (Chat::send). Gleiche Warteschlange, gleiche Drossel je Account.
 * Fehler hier dürfen nie das Spiel stören.
 */
final class AttackNotify
{
    public const THROTTLE_MIN = 2;
    public const ONLINE_MIN   = 5;

    /** Push-Arten: Art => [Spalte in accounts, Beschriftung, Sammeltitel]. */
    public const PUSH_KINDS = [
        'battle'    => ['col' => 'notify_push_battle',    'label' => 'Kampf stattgefunden',      'many' => '⚔ %d Kämpfe'],
        'hyperfunk' => ['col' => 'notify_push_hyperfunk', 'label' => 'Neue Hyperfunk-Nachricht', 'many' => '📡 %d neue Hyperfunk-Nachrichten'],
        'mention'   => ['col' => 'notify_push_mention',   'label' => 'Erwähnung im Chat',        'many' => '💬 %d Erwähnungen im Chat'],
    ];

    /**
     * Push-Meldung der Art $kind für Spieler $pids eines Servers vormerken. $msg(pid) liefert
     * ['title' => …, 'body' => …, 'url' => …] oder null. Nur Menschen mit eingeschalteter Art und
     * mindestens einem Push-Gerät; mit „nur wenn ich nicht spiele“ nicht, solange sie aktiv sind.
     */
    public static function queuePush(Database $db, string $slug, array $pids, string $kind, callable $msg): void
    {
        try {
            $col  = self::PUSH_KINDS[$kind]['col'] ?? null;
            $pids = array_values(array_unique(array_filter(array_map('intval', $pids))));
            if (!$col || !$pids) return;
            $players = $db->fetchAll(
                "SELECT id, account_id, is_npc, last_active FROM players WHERE id IN ("
                . implode(',', array_fill(0, count($pids), '?')) . ")", $pids);
            $players = array_filter($players, fn($p) => (int)$p['is_npc'] === 0 && (int)$p['account_id'] > 0);
            if (!$players) return;

            $portal = Database::portal();
            $accIds = array_values(array_unique(array_map(fn($p) => (int)$p['account_id'], $players)));
            $ph     = implode(',', array_fill(0, count($accIds), '?'));
            $accs = [];
            foreach ($portal->fetchAll("SELECT id, `{$col}` AS want, notify_attack_offline FROM accounts WHERE id IN ($ph)", $accIds) as $a) {
                if ((int)$a['want'] === 1) $accs[(int)$a['id']] = $a;
            }
            if (!$accs) return;
            $withDevice = array_flip(array_map('intval', array_column($portal->fetchAll(
                "SELECT DISTINCT account_id FROM push_subscriptions WHERE account_id IN ($ph)", $accIds), 'account_id')));

            $srv = self::serverRow($portal, $slug);
            $now = date('Y-m-d H:i:s');
            foreach ($players as $p) {
                $aid = (int)$p['account_id'];
                if (!isset($accs[$aid], $withDevice[$aid])) continue;
                if ((int)$accs[$aid]['notify_attack_offline'] === 1 && $p['last_active']
                    && strtotime((string)$p['last_active']) > time() - self::ONLINE_MIN * 60) {
                    continue;   // spielt gerade – sieht es im Spiel
                }
                $m = $msg((int)$p['id']);
                if (!$m) continue;
                $portal->insert('notify_queue', [
                    'account_id' => $aid,
                    'server_id'  => (int)($srv['id'] ?? 0),
                    'kind'       => $kind,
                    'title'      => mb_substr((string)$m['title'] . ($srv ? ' – ' . $srv['name'] : ''), 0, 200),
                    'body'       => mb_substr((string)$m['body'], 0, 2000),
                    'url'        => mb_substr((string)($m['url'] ?? "/game/{$slug}/overview"), 0, 255),
                    'created_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            error_log('[AttackNotify] ' . $e->getMessage());
        }
    }

    private static array $servers = [];
    private static function serverRow(Database $portal, string $slug): ?array
    {
        if (!array_key_exists($slug, self::$servers)) {
            self::$servers[$slug] = $portal->fetchOne("SELECT id, name FROM servers WHERE slug = ?", [$slug]) ?: null;
        }
        return self::$servers[$slug];
    }

    /** Kurzer Textauszug für Push-Meldungen. */
    public static function excerpt(string $text, int $len = 140): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return mb_strlen($t) > $len ? mb_substr($t, 0, $len - 1) . '…' : $t;
    }

    /** Ein Angriff auf $targetPid wurde entdeckt. */
    public static function queueAttack(Database $db, string $slug, array $cfg, int $targetPid,
                                       string $origin, int $ships, int $eta): void
    {
        try {
            $t = $db->fetchOne(
                "SELECT p.account_id, p.is_npc, p.last_active, p.player_name, sec.number AS sn, sys.system_number AS sys_n
                   FROM players p
                   LEFT JOIN systems sys ON sys.player_id = p.id
                   LEFT JOIN sectors sec ON sec.id = sys.sector_id
                  WHERE p.id = ?", [$targetPid]);
            if (!$t || (int)$t['is_npc'] === 1 || (int)$t['account_id'] <= 0) return;

            $portal = Database::portal();
            $acc = $portal->fetchOne(
                "SELECT id, notify_attack_mail, notify_attack_push, notify_attack_offline, notify_discord_webhook
                   FROM accounts WHERE id = ?", [(int)$t['account_id']]);
            if (!$acc || !self::wantsAny($acc)) return;

            if ((int)$acc['notify_attack_offline'] === 1 && $t['last_active']
                && strtotime((string)$t['last_active']) > time() - self::ONLINE_MIN * 60) {
                return; // spielt gerade – sieht es im Spiel
            }

            $srv  = $portal->fetchOne("SELECT id, name FROM servers WHERE slug = ?", [$slug]);
            $iv   = max(1, (int)($cfg['kt_interval'] ?? 3));
            $hit  = (intdiv(intdiv(time(), 60), $iv) + max(1, $eta)) * $iv * 60;
            $when = date('H:i', $hit) . (date('Y-m-d', $hit) !== date('Y-m-d') ? ' (' . date('d.m.', $hit) . ')' : '');
            $coord = $t['sn'] !== null ? "{$t['sn']}:{$t['sys_n']}" : '';

            $portal->insert('notify_queue', [
                'account_id' => (int)$acc['id'],
                'server_id'  => (int)($srv['id'] ?? 0),
                'kind'       => 'attack',
                'title'      => '⚔ Angriff auf ' . ($coord ?: $t['player_name']) . ($srv ? ' – ' . $srv['name'] : ''),
                'body'       => "Feindliche Flotte von {$origin} entdeckt.\nSchiffe: " . number_format($ships, 0, ',', '.')
                              . " · Einschlag in {$eta} KT (ca. {$when} Uhr)",
                'url'        => "/game/{$slug}/sectorstatus",
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log('[AttackNotify] ' . $e->getMessage());
        }
    }

    public static function wantsAny(array $acc): bool
    {
        return (int)($acc['notify_attack_mail'] ?? 0) === 1
            || (int)($acc['notify_attack_push'] ?? 0) === 1
            || self::validDiscord((string)($acc['notify_discord_webhook'] ?? ''));
    }

    /** Nur echte Discord-Webhooks (sonst könnte man den Server beliebige URLs abrufen lassen). */
    public static function validDiscord(string $url): bool
    {
        return (bool)preg_match('~^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+$~', $url);
    }

    /** Warteschlange abarbeiten. @return array{sent:int, waiting:int} */
    public static function process(Database $portal): array
    {
        $rows = $portal->fetchAll("SELECT * FROM notify_queue WHERE sent_at IS NULL ORDER BY id LIMIT 500");
        $byAcc = [];
        foreach ($rows as $r) $byAcc[(int)$r['account_id']][] = $r;
        $sent = $waiting = 0;
        $now  = date('Y-m-d H:i:s');

        foreach ($byAcc as $accId => $items) {
            $recent = $portal->fetchValue(
                "SELECT 1 FROM notify_queue WHERE account_id = ? AND sent_at > ? AND result <> 'aus' LIMIT 1",
                [$accId, date('Y-m-d H:i:s', time() - self::THROTTLE_MIN * 60)]);
            if ($recent) { $waiting += count($items); continue; }

            $acc = $portal->fetchOne("SELECT * FROM accounts WHERE id = ?", [$accId]);
            $byKind = [];
            foreach ($items as $r) $byKind[(string)$r['kind']][] = $r;
            foreach ($byKind as $kind => $list) {
                if ($kind === 'attack') {
                    $result = $acc ? self::deliver($portal, $acc, self::bundle($list)) : 'aus';
                } else {
                    // Weitere Arten nur als Push – und nur, wenn die Art noch eingeschaltet ist
                    $col = self::PUSH_KINDS[$kind]['col'] ?? '';
                    $result = $acc && $col !== '' && (int)($acc[$col] ?? 0) === 1
                        ? self::deliver($portal, ['notify_attack_mail' => 0, 'notify_attack_push' => 1, 'notify_discord_webhook' => ''] + $acc,
                                        self::bundle($list, $kind))
                        : 'aus';
                }
                $ids = array_map(fn($r) => (int)$r['id'], $list);
                $portal->execute("UPDATE notify_queue SET sent_at = ?, result = ? WHERE id IN (" . implode(',', $ids) . ")",
                    [$now, mb_substr($result, 0, 255)]);
            }
            $sent++;
        }

        if ((int)date('i') === 23) {
            $portal->execute("DELETE FROM notify_queue WHERE sent_at IS NOT NULL AND sent_at < ?",
                [date('Y-m-d H:i:s', time() - 7 * 86400)]);
        }
        return ['sent' => $sent, 'waiting' => $waiting];
    }

    /** Mehrere offene Meldungen eines Accounts zu einer zusammenfassen. */
    private static function bundle(array $items, string $kind = 'attack'): array
    {
        $tag = $kind . '-' . $items[0]['server_id'];
        if (count($items) === 1) {
            return ['title' => $items[0]['title'], 'body' => $items[0]['body'], 'url' => $items[0]['url'], 'tag' => $tag];
        }
        $body  = implode("\n\n", array_map(fn($r) => $r['title'] . "\n" . $r['body'], $items));
        $title = $kind === 'attack' ? '⚔ ' . count($items) . ' feindliche Flotten entdeckt'
                                    : sprintf(self::PUSH_KINDS[$kind]['many'] ?? '%d Meldungen', count($items));
        return ['title' => $title, 'body' => mb_substr($body, 0, 3000), 'url' => $items[count($items) - 1]['url'], 'tag' => $tag];
    }

    /**
     * An alle eingeschalteten Kanäle des Accounts senden.
     * @return string Kurzprotokoll, z. B. "mail ok, push 2/2, discord ok" oder "aus"
     */
    public static function deliver(Database $portal, array $acc, array $msg): string
    {
        $log = [];
        $abs = self::absUrl((string)($msg['url'] ?? '/'));

        if ((int)$acc['notify_attack_mail'] === 1 && $acc['email_verified_at'] && Mailer::enabled()) {
            $body = $msg['body'] . "\n\nZum Sektorstatus: {$abs}\n\nDiese Warnung kannst du in „Mein Konto → Angriffswarnungen“ abschalten.";
            try {
                $log[] = Mailer::sendNow((string)$acc['email'], $msg['title'], Mailer::wrap($body), (int)$acc['id']) ? 'mail ok' : 'mail fehler';
            } catch (\Throwable $e) {
                $log[] = 'mail fehler';
            }
        }

        if ((int)$acc['notify_attack_push'] === 1 && WebPush::available()) {
            $subs = $portal->fetchAll("SELECT * FROM push_subscriptions WHERE account_id = ?", [(int)$acc['id']]);
            $ok = 0;
            $payload = json_encode(['title' => $msg['title'], 'body' => $msg['body'], 'url' => $abs,
                                    'tag' => $msg['tag'] ?? 'attack'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($subs as $s) {
                $r = WebPush::send($s, $payload);
                if ($r['error'] === null) {
                    $ok++;
                    $portal->execute("UPDATE push_subscriptions SET last_used_at = ?, last_error = NULL WHERE id = ?",
                        [date('Y-m-d H:i:s'), $s['id']]);
                } elseif (in_array($r['status'], [404, 410], true)) {
                    $portal->execute("DELETE FROM push_subscriptions WHERE id = ?", [$s['id']]); // Abo erloschen
                } else {
                    $portal->execute("UPDATE push_subscriptions SET last_error = ? WHERE id = ?",
                        [mb_substr((string)$r['error'], 0, 255), $s['id']]);
                }
            }
            if ($subs) $log[] = "push {$ok}/" . count($subs);
        }

        $hook = (string)($acc['notify_discord_webhook'] ?? '');
        if (self::validDiscord($hook)) {
            $err = Alerts::postWebhook($hook, "**{$msg['title']}**\n{$msg['body']}\n<{$abs}>");
            $log[] = $err === null ? 'discord ok' : "discord {$err}";
        }
        return $log ? implode(', ', $log) : 'aus';
    }

    /** Absolute URL (site_url), sonst Pfad mit base_path. */
    public static function absUrl(string $path): string
    {
        if (Mailer::config()['site_url'] !== '') return Mailer::absUrl($path);
        $cfg = require ROOT . '/config/portal.php';
        return rtrim($cfg['app']['base_path'] ?? '', '/') . '/' . ltrim($path, '/');
    }
}
