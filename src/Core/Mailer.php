<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Mailer – E-Mail-Versand für das Portal (Opt-In, Passwort vergessen, Newsletter).
 *
 * Einstellungen kommen aus portal_settings (Admin → E-Mail & Newsletter) und können
 * in config/portal.local.php unter 'mail' => [...] überschrieben werden (z. B. damit
 * das SMTP-Passwort nicht in der Datenbank liegt).
 *
 * Transport: 'off' (kein Versand), 'mail' (PHP mail()), 'smtp' (eigener Client,
 * STARTTLS/SSL, AUTH LOGIN/PLAIN). Nur Text-Mails (UTF-8, base64).
 *
 * Sofortmails (Registrierung, Passwort) werden direkt gesendet und landen bei einem
 * Fehler in der Warteschlange; Rundmails gehen immer über die Warteschlange, die
 * cron.php jede Minute in Portionen (`mail_rate`) abarbeitet.
 */
final class Mailer
{
    public const KEYS = [
        'mail_transport' => 'off',
        'mail_from'      => '',
        'mail_from_name' => 'Die Ewigen',
        'smtp_host'      => '',
        'smtp_port'      => '587',
        'smtp_secure'    => 'tls',
        'smtp_user'      => '',
        'smtp_pass'      => '',
        'mail_rate'      => '60',
        'site_url'       => '',
    ];

    private const MAX_ATTEMPTS = 5;

    /** Wirksame Einstellungen (portal.local.php 'mail' > portal_settings > Default). */
    public static function config(): array
    {
        $cfg   = require ROOT . '/config/portal.php';
        $local = is_array($cfg['mail'] ?? null) ? $cfg['mail'] : [];
        $out   = [];
        foreach (self::KEYS as $k => $def) {
            $short = preg_replace('/^(mail_|smtp_)/', '', $k);
            $out[$k] = (string)($local[$k] ?? $local[$short] ?? Settings::get($k, $def) ?? $def);
        }
        if ($out['site_url'] === '' && !empty($cfg['app']['url'])) $out['site_url'] = (string)$cfg['app']['url'];
        return $out;
    }

    /** Welche Keys sind per portal.local.php festgelegt (im Admin nur Anzeige)? */
    public static function lockedKeys(): array
    {
        $cfg   = require ROOT . '/config/portal.php';
        $local = is_array($cfg['mail'] ?? null) ? $cfg['mail'] : [];
        $out = [];
        foreach (self::KEYS as $k => $_) {
            $short = preg_replace('/^(mail_|smtp_)/', '', $k);
            if (array_key_exists($k, $local) || array_key_exists($short, $local)) $out[] = $k;
        }
        return $out;
    }

    /** Versand möglich? Braucht Transport, Absender und öffentliche Adresse (für Links). */
    public static function enabled(): bool
    {
        $c = self::config();
        if ($c['mail_transport'] === 'off' || $c['mail_from'] === '' || $c['site_url'] === '') return false;
        if ($c['mail_transport'] === 'smtp' && $c['smtp_host'] === '') return false;
        return true;
    }

    /**
     * Absolute URL für Links in Mails. Nutzt bewusst NIE den Host-Header des Requests
     * (sonst könnte ein Angreifer Reset-Links auf seine Domain umbiegen).
     */
    public static function absUrl(string $path): string
    {
        $base = rtrim(self::config()['site_url'], '/');
        return $base . self::path($path);
    }

    /** Pfad inkl. base_path – wie url() aus index.php, aber auch im Cron verfügbar. */
    private static function path(string $path): string
    {
        $cfg = require ROOT . '/config/portal.php';
        return rtrim($cfg['app']['base_path'] ?? '', '/') . '/' . ltrim($path, '/');
    }

    // -------------------------------------------------------------------------
    // Versand
    // -------------------------------------------------------------------------

    /** Fußzeile an jede Mail. */
    public static function wrap(string $body, ?string $unsubscribeUrl = null): string
    {
        $c = self::config();
        $foot = "\n\n-- \n" . ($c['mail_from_name'] ?: 'Die Ewigen') . "\n" . self::absUrl('/');
        if ($unsubscribeUrl) $foot .= "\n\nDu bekommst diese Mail, weil du sie in deinem Konto abonniert hast.\nAbbestellen: " . $unsubscribeUrl;
        $imp = Legal::hasImpressum() ? self::absUrl('/impressum') : null;
        if ($imp) $foot .= "\nImpressum: " . $imp;
        return rtrim($body) . $foot . "\n";
    }

    /** Sofort senden; bei Fehler in die Warteschlange. true = gesendet oder eingereiht. */
    public static function sendNow(string $to, string $subject, string $body, ?int $accountId = null, array $headers = []): bool
    {
        if (!self::enabled()) return false;
        $conn = null;
        $err = self::deliver($to, $subject, $body, $headers, $conn);
        if (is_array($conn)) self::smtpQuit($conn);
        if ($err === null) return true;
        self::queue($to, $subject, $body, $accountId, null, $headers, $err);
        return true;
    }

    public static function queue(string $to, string $subject, string $body, ?int $accountId = null,
                                 ?int $batchId = null, array $headers = [], ?string $error = null): void
    {
        Database::portal()->insert('mail_queue', [
            'batch_id'   => $batchId,
            'account_id' => $accountId,
            'to_email'   => $to,
            'subject'    => mb_substr($subject, 0, 200),
            'body'       => $body,
            'headers'    => $headers ? json_encode($headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'attempts'   => $error !== null ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
            'last_error' => $error !== null ? mb_substr($error, 0, 255) : null,
            'send_after' => date('Y-m-d H:i:s', time() + ($error !== null ? 120 : 0)),
        ]);
    }

    /** Warteschlange abarbeiten (cron.php). @return array{sent:int, failed:int} */
    public static function processQueue(?int $limit = null): array
    {
        $stats = ['sent' => 0, 'failed' => 0];
        if (!self::enabled()) return $stats;
        $limit ??= max(1, (int)self::config()['mail_rate']);
        $db = Database::portal();
        $rows = $db->fetchAll(
            "SELECT * FROM mail_queue WHERE sent_at IS NULL AND attempts < ? AND send_after <= ? ORDER BY id LIMIT " . (int)$limit,
            [self::MAX_ATTEMPTS, date('Y-m-d H:i:s')]
        );
        $smtp = null;
        foreach ($rows as $r) {
            $headers = $r['headers'] ? (json_decode($r['headers'], true) ?: []) : [];
            $err = self::deliver($r['to_email'], $r['subject'], $r['body'], $headers, $smtp);
            if ($err === null) {
                $db->execute("UPDATE mail_queue SET sent_at = ?, attempts = attempts + 1, last_error = NULL WHERE id = ?", [date('Y-m-d H:i:s'), $r['id']]);
                $stats['sent']++;
            } else {
                // Backoff: 2, 4, 8, 16 min
                $wait = 60 * (2 ** min(4, (int)$r['attempts'] + 1));
                $db->execute("UPDATE mail_queue SET attempts = attempts + 1, last_error = ?, send_after = ? WHERE id = ?",
                    [mb_substr($err, 0, 255), date('Y-m-d H:i:s', time() + $wait), $r['id']]);
                $stats['failed']++;
                // Verbindungsfehler → Rest erst beim nächsten Lauf
                if ($smtp === false) break;
            }
        }
        if (is_array($smtp)) self::smtpQuit($smtp);
        // Alte, erledigte Einträge nach 30 Tagen entfernen (Datensparsamkeit)
        if (random_int(1, 50) === 1) {
            $cut = date('Y-m-d H:i:s', time() - 30 * 86400);
            $db->execute("DELETE FROM mail_queue WHERE (sent_at IS NOT NULL AND sent_at < ?)
                          OR (sent_at IS NULL AND attempts >= ? AND created_at < ?)", [$cut, self::MAX_ATTEMPTS, $cut]);
        }
        return $stats;
    }

    /**
     * Eine Mail ausliefern. @return string|null Fehlertext oder null bei Erfolg.
     * $conn (nur SMTP): wird über mehrere Mails wiederverwendet; false = Verbindung gescheitert.
     */
    public static function deliver(string $to, string $subject, string $body, array $headers = [], mixed &$conn = null): ?string
    {
        $c = self::config();
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return 'Ungültige Empfängeradresse';
        $from = $c['mail_from'];
        $fromHeader = self::encodeHeader($c['mail_from_name'] ?: 'Die Ewigen') . ' <' . $from . '>';
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);

        $h = [
            'Date'                      => date('r'),
            'From'                      => $fromHeader,
            'Message-ID'                => '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version'              => '1.0',
            'Content-Type'              => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
        ];
        foreach ($headers as $k => $v) $h[$k] = str_replace(["\r", "\n"], '', (string)$v);
        $encSubject = self::encodeHeader($subject);
        $encBody    = rtrim(chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $body)), 76, "\r\n"));

        try {
            if ($c['mail_transport'] === 'mail') {
                $hdr = '';
                foreach ($h as $k => $v) $hdr .= "$k: $v\r\n";
                $ok = @mail($to, $encSubject, $encBody, rtrim($hdr), '-f' . escapeshellarg($from));
                return $ok ? null : 'mail() fehlgeschlagen';
            }
            if ($c['mail_transport'] !== 'smtp') return 'Versand deaktiviert';

            if ($conn === false) return 'SMTP-Verbindung nicht verfügbar';
            if (!is_array($conn)) {
                $conn = self::smtpConnect($c);
                if (is_string($conn)) { $e = $conn; $conn = false; return $e; }
            }
            $data = "To: <$to>\r\nSubject: $encSubject\r\n";
            foreach ($h as $k => $v) $data .= "$k: $v\r\n";
            $data .= "\r\n" . $encBody . "\r\n";

            self::smtpCmd($conn, 'MAIL FROM:<' . $from . '>', [250]);
            self::smtpCmd($conn, 'RCPT TO:<' . $to . '>', [250, 251]);
            self::smtpCmd($conn, 'DATA', [354]);
            // Dot-Stuffing
            $data = preg_replace('/^\./m', '..', $data);
            self::smtpCmd($conn, $data . '.', [250]);
            return null;
        } catch (\Throwable $e) {
            if (is_array($conn)) {
                // Verbindung nach Fehler sauber zurücksetzen
                try { self::smtpCmd($conn, 'RSET', [250]); } catch (\Throwable) { $conn = null; }
            }
            return $e->getMessage();
        }
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    // -------------------------------------------------------------------------
    // SMTP
    // -------------------------------------------------------------------------

    /** @return array|string Verbindung oder Fehlertext */
    private static function smtpConnect(array $c): array|string
    {
        $host   = $c['smtp_host'];
        $port   = (int)($c['smtp_port'] ?: 587);
        $secure = $c['smtp_secure'];
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) return "SMTP-Verbindung zu $host:$port fehlgeschlagen: $errstr";
        stream_set_timeout($fp, 20);
        $conn = ['fp' => $fp];
        try {
            self::smtpRead($conn, [220]);
            $ehloHost = preg_replace('/[^a-z0-9.\-]/i', '', gethostname() ?: 'localhost') ?: 'localhost';
            $ext = self::smtpCmd($conn, 'EHLO ' . $ehloHost, [250]);
            if ($secure === 'tls') {
                self::smtpCmd($conn, 'STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('STARTTLS fehlgeschlagen (Zertifikat?)');
                }
                $ext = self::smtpCmd($conn, 'EHLO ' . $ehloHost, [250]);
            }
            if ($c['smtp_user'] !== '') {
                if (preg_match('/AUTH[ =][^\n]*PLAIN/i', $ext)) {
                    self::smtpCmd($conn, 'AUTH PLAIN ' . base64_encode("\0" . $c['smtp_user'] . "\0" . $c['smtp_pass']), [235]);
                } else {
                    self::smtpCmd($conn, 'AUTH LOGIN', [334]);
                    self::smtpCmd($conn, base64_encode($c['smtp_user']), [334], 'AUTH');
                    self::smtpCmd($conn, base64_encode($c['smtp_pass']), [235], 'AUTH');
                }
            }
        } catch (\Throwable $e) {
            @fclose($fp);
            return $e->getMessage();
        }
        return $conn;
    }

    /** $label = Name im Fehlertext (nie den Befehl selbst – AUTH-Zeilen enthalten Zugangsdaten). */
    private static function smtpCmd(array $conn, string $cmd, array $expect, ?string $label = null): string
    {
        fwrite($conn['fp'], $cmd . "\r\n");
        $label ??= preg_match('/^(EHLO|STARTTLS|MAIL|RCPT|DATA|RSET|AUTH)\b/', $cmd, $m) ? $m[1] : 'DATA';
        return self::smtpRead($conn, $expect, $label);
    }

    private static function smtpRead(array $conn, array $expect, string $what = 'Begrüßung'): string
    {
        $resp = '';
        while (($line = fgets($conn['fp'], 1024)) !== false) {
            $resp .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, $expect, true)) {
            throw new \RuntimeException('SMTP ' . $what . ': ' . ($resp === '' ? 'keine Antwort' : trim($resp)));
        }
        return $resp;
    }

    private static function smtpQuit(array $conn): void
    {
        try { fwrite($conn['fp'], "QUIT\r\n"); @fclose($conn['fp']); } catch (\Throwable) {}
    }

    // -------------------------------------------------------------------------
    // Abmelde-Links (signiert, ohne Login nutzbar)
    // -------------------------------------------------------------------------

    public static function secret(): string
    {
        $s = Settings::get('app_secret');
        if (!$s) {
            $s = bin2hex(random_bytes(32));
            Settings::set('app_secret', $s);
        }
        return $s;
    }

    public static function unsubscribeUrl(int $accountId, string $kind): string
    {
        $sig = substr(hash_hmac('sha256', "unsub|$accountId|$kind", self::secret()), 0, 32);
        return self::absUrl('/mail/unsubscribe?a=' . $accountId . '&k=' . rawurlencode($kind) . '&s=' . $sig);
    }

    public static function verifyUnsubscribe(int $accountId, string $kind, string $sig): bool
    {
        $exp = substr(hash_hmac('sha256', "unsub|$accountId|$kind", self::secret()), 0, 32);
        return hash_equals($exp, $sig);
    }
}
