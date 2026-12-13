<?php

namespace DieEwigen\Core;

/**
 * Alarmierung des Betreibers: prüft jede Minute (cron.php) und nach jedem Backup, ob etwas
 * dauerhaft schiefläuft, und meldet es per E-Mail und/oder Webhook (Discord-kompatibel).
 *
 * Zustände (je Schlüssel, gespeichert in portal_settings `alert_state`):
 *   tick:<sid>:<wt|kt>  die letzten ALERT_ERRORS Läufe dieses Ticks sind alle fehlgeschlagen
 *   stall:<sid>         Server aktiv mit Ticks an, aber seit > max(3 × WT-Takt, 15 min) kein WT gelaufen
 *   backup              letzter Backup-Lauf fehlgeschlagen bzw. seit > 26 h kein erfolgreiches Backup
 * Neu → „🔴“-Meldung, besteht weiter → Erinnerung alle REPEAT_H Stunden, behoben → „🟢“-Meldung.
 * Einmalige Ereignisse: Cron lief länger als CRON_GAP_MIN Minuten nicht (gemeldet beim nächsten Lauf).
 *
 * Einstellungen: alert_emails (Komma-Liste), alert_webhook (https-URL). Ohne beides wird nur
 * der Zustand gepflegt (Admin-Seite und /health zeigen ihn trotzdem).
 */
final class Alerts
{
    public const ALERT_ERRORS = 3;
    public const REPEAT_H     = 6;
    public const CRON_GAP_MIN = 10;

    /** Aktuelle Probleme ermitteln: [Schlüssel => Text]. */
    public static function problems(Database $portal): array
    {
        $out = [];
        TickLog::ensureTables($portal);
        $servers = $portal->fetchAll("SELECT id, slug, name, status, ticks_enabled FROM servers");
        $defaults = require ROOT . '/config/server_defaults.php';
        foreach ($servers as $s) {
            $sid = (int)$s['id'];
            $active = in_array($s['status'], ['active', 'relocation'], true) && (int)$s['ticks_enabled'] === 1;
            if (!$active) continue;
            foreach (['wt' => 'WT', 'kt' => 'KT'] as $type => $label) {
                $runs = $portal->fetchAll(
                    "SELECT status, message, started_at FROM tick_runs WHERE server_id = ? AND type = ? ORDER BY id DESC LIMIT " . self::ALERT_ERRORS,
                    [$sid, $type]
                );
                if (count($runs) === self::ALERT_ERRORS && !array_filter($runs, fn($r) => $r['status'] !== 'error')) {
                    $out["tick:{$sid}:{$type}"] = "{$s['name']}: die letzten " . self::ALERT_ERRORS . " {$label} sind fehlgeschlagen – zuletzt: "
                        . ($runs[0]['message'] ?: 'ohne Meldung') . ' (' . date('d.m. H:i', strtotime($runs[0]['started_at'])) . ')';
                }
            }
            $wtInt = (int)($portal->fetchValue(
                "SELECT config_value FROM server_config WHERE server_id = ? AND config_key = 'wt_interval'", [$sid]
            ) ?: ($defaults['wt_interval'] ?? 60));
            $last = $portal->fetchValue("SELECT MAX(started_at) FROM tick_runs WHERE server_id = ? AND type = 'wt'", [$sid]);
            $limit = max(3 * max(1, $wtInt), 15) * 60;
            if ($last && time() - strtotime((string)$last) > $limit) {
                $out["stall:{$sid}"] = "{$s['name']}: seit " . self::ago(strtotime((string)$last)) . ' kein WT gelaufen (Takt ' . $wtInt . ' min)';
            }
        }

        $bk = DbBackup::settings();
        if ($bk['enabled']) {
            $lastRun = $portal->fetchOne("SELECT status, message, started_at FROM tick_runs WHERE server_id = 0 AND type = 'backup' ORDER BY id DESC LIMIT 1");
            $lastOk  = $portal->fetchValue("SELECT MAX(started_at) FROM tick_runs WHERE server_id = 0 AND type = 'backup' AND status = 'ok'");
            if ($lastRun && $lastRun['status'] === 'error') {
                $out['backup'] = 'Datenbank-Backup fehlgeschlagen (' . date('d.m. H:i', strtotime($lastRun['started_at'])) . '): ' . $lastRun['message'];
            } elseif ($lastRun && (!$lastOk || time() - strtotime((string)$lastOk) > 26 * 3600)) {
                $out['backup'] = 'Seit ' . ($lastOk ? self::ago(strtotime((string)$lastOk)) : 'Beginn') . ' kein erfolgreiches Datenbank-Backup';
            }
        }
        return $out;
    }

    /** Zustände abgleichen und Meldungen verschicken. Gibt die verschickten Texte zurück. */
    public static function evaluate(Database $portal): array
    {
        $state = Settings::getJson('alert_state') ?? [];
        $now   = time();
        $sent  = [];
        $problems = self::problems($portal);

        foreach ($problems as $key => $text) {
            if (!isset($state[$key])) {
                $state[$key] = ['since' => $now, 'sent' => $now, 'text' => $text];
                $sent[] = self::notify("🔴 Die Ewigen: Problem", $text);
            } elseif ($now - (int)$state[$key]['sent'] >= self::REPEAT_H * 3600) {
                $state[$key]['sent'] = $now;
                $state[$key]['text'] = $text;
                $sent[] = self::notify("🔴 Die Ewigen: Problem besteht weiter", $text . ' (seit ' . self::ago((int)$state[$key]['since']) . ')');
            } else {
                $state[$key]['text'] = $text;
            }
        }
        foreach ($state as $key => $st) {
            if (isset($problems[$key])) continue;
            $sent[] = self::notify("🟢 Die Ewigen: behoben", 'Behoben nach ' . self::ago((int)$st['since']) . ': ' . $st['text']);
            unset($state[$key]);
        }
        Settings::setJson('alert_state', $state);
        return array_values(array_filter($sent));
    }

    /** Aus cron.php: Lücke seit dem letzten Cron-Lauf melden, dann Zeitpunkt merken. */
    public static function cronHeartbeat(): ?int
    {
        $last = (int)Settings::get('cron_last_run', '0');
        $now  = time();
        Settings::set('cron_last_run', (string)$now);
        if ($last > 0 && $now - $last > self::CRON_GAP_MIN * 60) {
            $gap = (int)round(($now - $last) / 60);
            self::notify('🟠 Die Ewigen: Cron-Ausfall', "Der Cron lief {$gap} Minuten nicht (" . date('d.m. H:i', $last) . ' bis ' . date('H:i', $now)
                . '). Fällige WT/KT wurden höchstens einmal nachgeholt.');
            return $gap;
        }
        return null;
    }

    /** Aktuelle Zustände (für Admin-Seite/Health). */
    public static function state(): array
    {
        return Settings::getJson('alert_state') ?? [];
    }

    public static function channels(): array
    {
        $mails = array_values(array_filter(array_map('trim', explode(',', (string)Settings::get('alert_emails', ''))),
            fn($m) => filter_var($m, FILTER_VALIDATE_EMAIL)));
        $hook = trim((string)Settings::get('alert_webhook', ''));
        return ['emails' => $mails, 'webhook' => self::validWebhook($hook) ? $hook : ''];
    }

    public static function validWebhook(string $url): bool
    {
        return $url !== '' && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Meldung an alle Kanäle. Gibt den Text zurück (null, wenn kein Kanal eingerichtet ist).
     * Fehler beim Versand werden gesammelt in $errors.
     */
    public static function notify(string $subject, string $text, ?array &$errors = null): ?string
    {
        $errors = [];
        $ch = self::channels();
        if (!$ch['emails'] && $ch['webhook'] === '') return null;
        $site = Settings::get('site_url', '') ?: '';
        $body = $text . "\n\n" . date('d.m.Y H:i') . ($site ? "\n" . rtrim($site, '/') . '/admin/ops' : '');

        if ($ch['emails']) {
            if (!Mailer::enabled()) {
                $errors[] = 'E-Mail: Mailversand ist nicht eingerichtet';
            } else {
                foreach ($ch['emails'] as $to) {
                    try {
                        if (!Mailer::sendNow($to, $subject, $body)) $errors[] = "E-Mail an {$to}: Versand fehlgeschlagen (in Warteschlange)";
                    } catch (\Throwable $e) {
                        $errors[] = "E-Mail an {$to}: " . $e->getMessage();
                    }
                }
            }
        }
        if ($ch['webhook'] !== '') {
            $err = self::postWebhook($ch['webhook'], "**{$subject}**\n{$body}");
            if ($err) $errors[] = 'Webhook: ' . $err;
        }
        return $subject . ': ' . $text;
    }

    /** JSON-POST an einen Discord-kompatiblen Webhook. null = ok, sonst Fehlertext. */
    private static function postWebhook(string $url, string $content): ?string
    {
        $json = json_encode(['content' => mb_substr($content, 0, 1900), 'username' => 'Die Ewigen'], JSON_UNESCAPED_UNICODE);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\nUser-Agent: DieEwigen-Alerts\r\n",
            'content' => $json, 'timeout' => 6, 'ignore_errors' => true,
        ]]);
        $res = @file_get_contents($url, false, $ctx);
        $code = 0;
        foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int)$m[1];
        if ($res === false && !$code) return 'nicht erreichbar';
        return $code >= 200 && $code < 300 ? null : "HTTP {$code}";
    }

    /** Antwort für GET /health (ohne Session). Details nur mit gültigem Token. */
    public static function health(?string $token): array
    {
        $cronAge = time() - (int)Settings::get('cron_last_run', '0');
        $state   = self::state();
        $ok      = $cronAge <= self::CRON_GAP_MIN * 60 && !$state;
        $out     = ['status' => $ok ? 'ok' : 'degraded', 'cron_age_s' => $cronAge, 'problems' => count($state)];
        $want    = (string)Settings::get('health_token', '');
        if ($want !== '' && $token !== null && hash_equals($want, $token)) {
            $out['details'] = array_map(fn($s) => ['since' => date('c', (int)$s['since']), 'text' => $s['text']], $state);
            $out['version'] = Updater::currentVersion();
        }
        return $out;
    }

    public static function ago(int $ts): string
    {
        $m = max(0, (int)round((time() - $ts) / 60));
        if ($m < 90) return "{$m} min";
        $h = round($m / 60, 1);
        return $h < 48 ? str_replace('.', ',', (string)$h) . ' h' : round($h / 24) . ' Tagen';
    }
}
