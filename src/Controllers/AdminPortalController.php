<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\Legal;
use DieEwigen\Core\Mailer;
use DieEwigen\Core\Settings;

/**
 * Admin → E-Mail & Newsletter und Admin → Rechtliches (nur Super-Admin).
 */
class AdminPortalController
{
    /** Zielgruppen für Rundmails. */
    public const KINDS = [
        'round'      => ['label' => 'Erinnerung: neue Runde', 'column' => 'notify_round'],
        'newsletter' => ['label' => 'Newsletter',             'column' => 'notify_newsletter'],
        'service'    => ['label' => 'Wichtige Service-Info an ALLE (ohne Abo)', 'column' => null],
    ];

    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    private function guardPost(): void
    {
        $this->auth->requireSuperAdmin();
        Csrf::verifyOrFail();
    }

    private function back(string $path, ?string $error = null, ?string $success = null): never
    {
        if ($error !== null)   $_SESSION['ap_error']   = $error;
        if ($success !== null) $_SESSION['ap_success'] = $success;
        header('Location: ' . url($path));
        exit;
    }

    private function flashes(): array
    {
        $f = [$_SESSION['ap_error'] ?? null, $_SESSION['ap_success'] ?? null];
        unset($_SESSION['ap_error'], $_SESSION['ap_success']);
        return $f;
    }

    // -------------------------------------------------------------------------
    // E-Mail & Newsletter
    // -------------------------------------------------------------------------

    /** Empfänger einer Rundmail (bestätigt, kein NPC, nicht gesperrt). */
    public static function recipients(string $kind, ?int $serverId): array
    {
        if (!isset(self::KINDS[$kind])) return [];
        $col = self::KINDS[$kind]['column'];
        $sql = "SELECT a.id, a.username, a.email FROM accounts a";
        $params = [];
        if ($serverId) {
            $sql .= " JOIN server_members sm ON sm.account_id = a.id AND sm.server_id = ?";
            $params[] = $serverId;
        }
        $sql .= " WHERE a.email_verified_at IS NOT NULL AND a.is_npc = 0 AND a.is_banned = 0 AND a.email NOT LIKE '%@npc.internal'";
        if ($col) $sql .= " AND a.`$col` = 1";
        return Database::portal()->fetchAll($sql . " ORDER BY a.id", $params);
    }

    public function mail(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $auth = $this->auth;
        [$error, $success] = $this->flashes();
        $db = Database::portal();

        $cfg      = Mailer::config();
        $locked   = Mailer::lockedKeys();
        $enabled  = Mailer::enabled();
        $servers  = $db->fetchAll("SELECT id, name, slug, next_round_start_at FROM servers ORDER BY name");
        $counts   = [];
        foreach (array_keys(self::KINDS) as $k) $counts[$k] = count(self::recipients($k, null));
        $queue    = $db->fetchOne(
            "SELECT SUM(sent_at IS NULL AND attempts < 5) AS pending,
                    SUM(sent_at IS NULL AND attempts >= 5) AS failed,
                    SUM(sent_at >= ?) AS sent24
             FROM mail_queue", [date('Y-m-d H:i:s', time() - 86400)]
        ) ?? [];
        $lastErrors = $db->fetchAll("SELECT to_email, subject, last_error, attempts, created_at FROM mail_queue
                                     WHERE sent_at IS NULL AND last_error IS NOT NULL ORDER BY id DESC LIMIT 5");
        $batches  = $db->fetchAll(
            "SELECT b.*, s.name AS server_name, a.username AS author,
                    (SELECT COUNT(*) FROM mail_queue q WHERE q.batch_id = b.id AND q.sent_at IS NOT NULL) AS sent
             FROM mail_batches b LEFT JOIN servers s ON s.id = b.server_id LEFT JOIN accounts a ON a.id = b.created_by
             ORDER BY b.id DESC LIMIT 15"
        );
        $draft = $_SESSION['ap_draft'] ?? [];
        unset($_SESSION['ap_draft']);
        $myEmail = (string)$db->fetchValue("SELECT email FROM accounts WHERE id = ?", [$this->auth->accountId()]);
        $suggestUrl = (( !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
        $kinds = self::KINDS;
        require ROOT . '/src/Views/admin/mail.php';
    }

    public function mailSettings(array $params): void
    {
        $this->guardPost();
        $locked = Mailer::lockedKeys();
        foreach (array_keys(Mailer::KEYS) as $k) {
            if (in_array($k, $locked, true) || !array_key_exists($k, $_POST)) continue;
            $v = trim((string)$_POST[$k]);
            if ($k === 'smtp_pass' && $v === '') continue;          // leer = unverändert
            if ($k === 'site_url') $v = rtrim($v, '/');
            if ($k === 'mail_transport' && !in_array($v, ['off', 'mail', 'smtp'], true)) $v = 'off';
            if ($k === 'smtp_secure' && !in_array($v, ['tls', 'ssl', 'none'], true)) $v = 'tls';
            if (in_array($k, ['smtp_port', 'mail_rate'], true)) $v = (string)max(1, (int)$v);
            if ($k === 'mail_from' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $this->back('/admin/mail', 'Ungültige Absenderadresse.');
            }
            if ($k === 'site_url' && $v !== '' && !preg_match('#^https?://[^/\s]+$#', $v)) {
                $this->back('/admin/mail', 'Öffentliche Adresse bitte als https://domain.tld angeben (ohne Pfad – der Unterordner kommt aus base_path).');
            }
            Settings::set($k, $v);
        }
        if (!empty($_POST['smtp_pass_clear'])) Settings::set('smtp_pass', '');
        ActionLog::account('admin_mail_settings', (int)$this->auth->accountId());
        $this->back('/admin/mail', null, 'E-Mail-Einstellungen gespeichert.' . (Mailer::enabled() ? '' : ' Versand ist noch nicht aktiv (Transport, Absender und öffentliche Adresse nötig).'));
    }

    public function mailTest(array $params): void
    {
        $this->guardPost();
        if (!Mailer::enabled()) $this->back('/admin/mail', 'Versand ist nicht aktiv – erst Transport, Absender und öffentliche Adresse speichern.');
        $to = trim((string)($_POST['to'] ?? ''));
        $conn = null;
        $err = Mailer::deliver($to, 'Die Ewigen – Testmail',
            Mailer::wrap("Hallo,\n\ndiese Testmail bestätigt, dass der Mailversand funktioniert.\nGesendet am " . date('d.m.Y H:i:s') . '.'), [], $conn);
        $this->back('/admin/mail', $err !== null ? 'Testmail fehlgeschlagen: ' . $err : null, $err === null ? "Testmail an $to gesendet." : null);
    }

    public function mailSend(array $params): void
    {
        $this->guardPost();
        $kind     = (string)($_POST['kind'] ?? '');
        $serverId = (int)($_POST['server_id'] ?? 0) ?: null;
        $subject  = trim((string)($_POST['subject'] ?? ''));
        $body     = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
        $_SESSION['ap_draft'] = compact('kind', 'serverId', 'subject', 'body');
        if (!mb_check_encoding($subject, 'UTF-8') || !mb_check_encoding($body, 'UTF-8')) {
            unset($_SESSION['ap_draft']);
            $this->back('/admin/mail#compose', 'Ungültige Zeichenkodierung im Text.');
        }

        if (!isset(self::KINDS[$kind])) $this->back('/admin/mail#compose', 'Bitte eine Zielgruppe wählen.');
        if ($subject === '' || $body === '') $this->back('/admin/mail#compose', 'Betreff und Text dürfen nicht leer sein.');
        if (mb_strlen($subject) > 150) $this->back('/admin/mail#compose', 'Betreff ist zu lang (max. 150 Zeichen).');
        if (!Mailer::enabled()) $this->back('/admin/mail#compose', 'Versand ist nicht aktiv.');
        if ($kind === 'service' && trim((string)($_POST['confirm_service'] ?? '')) !== 'ALLE') {
            $this->back('/admin/mail#compose', 'Service-Mails an alle bitte mit „ALLE“ bestätigen.');
        }

        $list = self::recipients($kind, $serverId);
        if (!$list) $this->back('/admin/mail#compose', 'Keine Empfänger für diese Auswahl.');

        $db = Database::portal();
        $batchId = (int)$db->insert('mail_batches', [
            'kind'       => $kind,
            'subject'    => $subject,
            'body'       => $body,
            'server_id'  => $serverId,
            'recipients' => count($list),
            'created_by' => $this->auth->accountId(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        foreach ($list as $r) {
            $unsub   = $kind !== 'service' ? Mailer::unsubscribeUrl((int)$r['id'], $kind) : null;
            $text    = str_replace(['{name}', '{username}'], $r['username'], $body);
            $headers = $unsub ? ['List-Unsubscribe' => '<' . $unsub . '>'] : [];
            Mailer::queue($r['email'], str_replace(['{name}', '{username}'], $r['username'], $subject),
                Mailer::wrap($text, $unsub), (int)$r['id'], $batchId, $headers);
        }
        unset($_SESSION['ap_draft']);
        ActionLog::account('admin_mail_batch', (int)$this->auth->accountId(), ['batch' => $batchId, 'kind' => $kind, 'n' => count($list)]);
        $rate = max(1, (int)Mailer::config()['mail_rate']);
        $this->back('/admin/mail', null, count($list) . ' Mails eingereiht. Der Cron verschickt ' . $rate . ' pro Minute (≈ ' . max(1, (int)ceil(count($list) / $rate)) . ' min).');
    }

    public function mailRetry(array $params): void
    {
        $this->guardPost();
        $n = Database::portal()->execute("UPDATE mail_queue SET attempts = 0, send_after = ? WHERE sent_at IS NULL AND attempts >= 5", [date('Y-m-d H:i:s')]);
        $this->back('/admin/mail', null, "$n fehlgeschlagene Mails werden erneut versucht.");
    }

    public function mailDiscard(array $params): void
    {
        $this->guardPost();
        $n = Database::portal()->execute("DELETE FROM mail_queue WHERE sent_at IS NULL");
        $this->back('/admin/mail', null, "$n wartende Mails verworfen.");
    }

    // -------------------------------------------------------------------------
    // Rechtliches
    // -------------------------------------------------------------------------

    public function legal(array $params): void
    {
        $this->auth->requireSuperAdmin();
        $auth = $this->auth;
        [$error, $success] = $this->flashes();
        $texts = [];
        foreach (Legal::PAGES as $page => $def) $texts[$page] = Legal::text($page);
        $templates = ['impressum' => Legal::templateImpressum(), 'datenschutz' => Legal::templatePrivacy()];
        $retention = (int)Settings::get('log_retention_days', '90');
        require ROOT . '/src/Views/admin/legal.php';
    }

    public function legalSave(array $params): void
    {
        $this->guardPost();
        foreach (Legal::PAGES as $page => $def) {
            if (!array_key_exists($page, $_POST)) continue;
            $t = trim(str_replace("\r\n", "\n", (string)$_POST[$page]));
            if (mb_strlen($t) > 60000) $this->back('/admin/legal', 'Text ist zu lang.');
            Settings::set($def['key'], $t);
        }
        if (isset($_POST['log_retention_days'])) {
            Settings::set('log_retention_days', (string)max(0, min(3650, (int)$_POST['log_retention_days'])));
        }
        ActionLog::account('admin_legal_saved', (int)$this->auth->accountId());
        $this->back('/admin/legal', null, 'Gespeichert.');
    }
}
