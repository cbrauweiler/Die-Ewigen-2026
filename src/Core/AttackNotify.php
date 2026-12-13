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
 * Einstellungen je Account (Mein Konto → Angriffswarnungen): notify_attack_mail,
 * notify_attack_push, notify_discord_webhook, notify_attack_offline (nur wenn nicht gerade im Spiel).
 * Fehler hier dürfen nie das Losschicken einer Flotte stören.
 */
final class AttackNotify
{
    public const THROTTLE_MIN = 2;
    public const ONLINE_MIN   = 5;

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

            $acc = $portal->fetchOne(
                "SELECT id, email, email_verified_at, notify_attack_mail, notify_attack_push, notify_discord_webhook
                   FROM accounts WHERE id = ?", [$accId]);
            $result = $acc ? self::deliver($portal, $acc, self::bundle($items)) : 'aus';

            $ids = array_map(fn($r) => (int)$r['id'], $items);
            $portal->execute("UPDATE notify_queue SET sent_at = ?, result = ? WHERE id IN (" . implode(',', $ids) . ")",
                [$now, mb_substr($result, 0, 255)]);
            $sent++;
        }

        if ((int)date('i') === 23) {
            $portal->execute("DELETE FROM notify_queue WHERE sent_at IS NOT NULL AND sent_at < ?",
                [date('Y-m-d H:i:s', time() - 7 * 86400)]);
        }
        return ['sent' => $sent, 'waiting' => $waiting];
    }

    /** Mehrere offene Meldungen eines Accounts zu einer zusammenfassen. */
    private static function bundle(array $items): array
    {
        if (count($items) === 1) {
            return ['title' => $items[0]['title'], 'body' => $items[0]['body'], 'url' => $items[0]['url'],
                    'tag' => 'attack-' . $items[0]['server_id']];
        }
        $body = implode("\n\n", array_map(fn($r) => $r['title'] . "\n" . $r['body'], $items));
        return ['title' => '⚔ ' . count($items) . ' feindliche Flotten entdeckt', 'body' => $body,
                'url' => $items[count($items) - 1]['url'], 'tag' => 'attack-' . $items[0]['server_id']];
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
