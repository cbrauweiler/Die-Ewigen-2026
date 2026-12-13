<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\AccountMail;
use DieEwigen\Core\ActionLog;
use DieEwigen\Core\AttackNotify;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\DataExport;
use DieEwigen\Core\Mailer;
use DieEwigen\Core\PlayerPurge;
use DieEwigen\Core\Totp;
use DieEwigen\Core\WebAuthn;
use DieEwigen\Core\WebPush;

/**
 * Portal → Mein Konto: Benutzername, E-Mail, Passwort, Benachrichtigungen,
 * Zwei-Faktor (TOTP), Passkeys, Datenauszug und Account löschen.
 * Sicherheitsrelevante Änderungen verlangen das aktuelle Passwort.
 */
class AccountController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function show(array $params): void
    {
        $this->auth->requireLogin();
        $account   = $this->auth->account();
        $auth      = $this->auth;
        $isStaff   = $this->auth->isAdminLevel() || $this->auth->isAnySupporter();
        $servers   = $this->memberServers();
        $success   = $_SESSION['account_success'] ?? null;
        $error     = $_SESSION['account_error']   ?? null;
        $recoveryCodes = $_SESSION['recovery_codes_show'] ?? null;
        unset($_SESSION['account_success'], $_SESSION['account_error'], $_SESSION['recovery_codes_show']);

        $db = Database::portal();
        $full = $db->fetchOne("SELECT totp_enabled, totp_recovery FROM accounts WHERE id = ?", [$account['id']]) ?? [];
        $mailOn        = Mailer::enabled();
        $mfaEnabled    = !empty($full['totp_enabled']);
        $recoveryLeft  = count(json_decode((string)($full['totp_recovery'] ?? ''), true) ?: []);
        $totpSetup     = !$mfaEnabled && !empty($_SESSION['totp_setup']) ? $_SESSION['totp_setup'] : null;
        $totpUri       = $totpSetup ? Totp::otpauthUri($totpSetup, $account['username']) : null;
        $passkeysOn    = WebAuthn::available();
        $passkeys      = $db->fetchAll("SELECT id, name, created_at, last_used_at FROM passkeys WHERE account_id = ? ORDER BY id", [$account['id']]);
        $pendingEmail  = $db->fetchValue(
            "SELECT payload FROM account_tokens WHERE account_id = ? AND type = 'email_change' AND used_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1",
            [$account['id'], date('Y-m-d H:i:s')]
        );
        // Angriffswarnungen (Migration 2026-12-24_attack_notify; fehlt sie, entfällt die Karte)
        try {
            $attack   = $db->fetchOne("SELECT notify_attack_mail, notify_attack_push, notify_attack_offline, notify_discord_webhook
                                         FROM accounts WHERE id = ?", [$account['id']]);
            // Weitere Push-Arten (Migration 2026-12-29_push_kinds; fehlt sie, entfallen die Haken)
            try {
                $cols = implode(', ', array_map(fn($k) => '`' . $k['col'] . '`', AttackNotify::PUSH_KINDS));
                $attack += $db->fetchOne("SELECT {$cols} FROM accounts WHERE id = ?", [$account['id']]) ?: [];
                $pushKinds = AttackNotify::PUSH_KINDS;
            } catch (\Throwable) {
                $pushKinds = [];
            }
            $pushSubs = $db->fetchAll("SELECT id, user_agent, created_at, last_used_at, last_error FROM push_subscriptions
                                        WHERE account_id = ? ORDER BY id", [$account['id']]);
        } catch (\Throwable) {
            $attack = null; $pushSubs = []; $pushKinds = [];
        }
        $pushKey = null;
        if ($attack && WebPush::available()) {
            try { $pushKey = WebPush::publicKey(); } catch (\Throwable) {}
        }
        require ROOT . '/src/Views/portal/account.php';
    }

    // -------------------------------------------------------------------------
    // Angriffswarnungen (Mail / Browser-Push / Discord)
    // -------------------------------------------------------------------------

    public function attackSave(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $hook = trim((string)($_POST['discord_webhook'] ?? ''));
        if ($hook !== '' && !AttackNotify::validDiscord($hook)) {
            $this->back('Das ist keine Discord-Webhook-Adresse (https://discord.com/api/webhooks/…).', null, '#attack');
        }
        $vals = [
            'notify_attack_mail'     => !empty($_POST['attack_mail']) ? 1 : 0,
            'notify_attack_push'     => !empty($_POST['attack_push']) ? 1 : 0,
            'notify_attack_offline'  => !empty($_POST['attack_offline']) ? 1 : 0,
            'notify_discord_webhook' => $hook !== '' ? $hook : null,
        ];
        Database::portal()->update('accounts', $vals, 'id = ?', [$this->auth->accountId()]);
        // Weitere Push-Arten einzeln (eigenes Update – fehlt die Migration, bleibt der Rest gespeichert)
        $kinds = [];
        foreach (AttackNotify::PUSH_KINDS as $kind => $k) $kinds[$k['col']] = !empty($_POST['push_' . $kind]) ? 1 : 0;
        try {
            Database::portal()->update('accounts', $kinds, 'id = ?', [$this->auth->accountId()]);
            $vals += $kinds;
        } catch (\Throwable) {
        }
        ActionLog::account('notify_attack', (int)$this->auth->accountId(),
            ['discord_webhook' => $hook !== ''] + array_diff_key($vals, ['notify_discord_webhook' => 1]));
        $this->back(null, 'Benachrichtigungen gespeichert.', '#attack');
    }

    /** JSON: Push-Abo dieses Browsers speichern (payload = PushSubscription.toJSON()). */
    public function pushSubscribe(array $params): void
    {
        $this->pushGuard();
        $sub  = json_decode((string)($_POST['payload'] ?? ''), true);
        $ep   = (string)($sub['endpoint'] ?? '');
        $p256 = (string)($sub['keys']['p256dh'] ?? '');
        $auth = (string)($sub['keys']['auth'] ?? '');
        if (!preg_match('~^https://~', $ep) || strlen($ep) > 700 || !filter_var($ep, FILTER_VALIDATE_URL)
            || strlen(WebPush::b64uDecode($p256)) !== 65 || strlen(WebPush::b64uDecode($auth)) !== 16) {
            $this->json(['ok' => false, 'error' => 'Ungültiges Push-Abo.']);
        }
        $db  = Database::portal();
        $acc = (int)$this->auth->accountId();
        $hash = hash('sha256', $ep);
        $db->execute("DELETE FROM push_subscriptions WHERE endpoint_hash = ?", [$hash]); // ggf. von anderem Account
        if ((int)$db->fetchValue("SELECT COUNT(*) FROM push_subscriptions WHERE account_id = ?", [$acc]) >= 10) {
            $this->json(['ok' => false, 'error' => 'Maximal 10 Geräte – bitte erst ein altes entfernen.']);
        }
        $db->insert('push_subscriptions', [
            'account_id' => $acc, 'endpoint' => $ep, 'endpoint_hash' => $hash, 'p256dh' => $p256, 'auth' => $auth,
            'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->update('accounts', ['notify_attack_push' => 1], 'id = ?', [$acc]);
        ActionLog::account('push_subscribe', $acc, []);
        $this->json(['ok' => true]);
    }

    /** JSON: Push-Abo dieses Browsers entfernen. */
    public function pushUnsubscribe(array $params): void
    {
        $this->pushGuard();
        $ep = (string)($_POST['endpoint'] ?? '');
        Database::portal()->execute("DELETE FROM push_subscriptions WHERE account_id = ? AND endpoint_hash = ?",
            [(int)$this->auth->accountId(), hash('sha256', $ep)]);
        $this->json(['ok' => true]);
    }

    public function pushDelete(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        Database::portal()->execute("DELETE FROM push_subscriptions WHERE id = ? AND account_id = ?",
            [(int)($params['id'] ?? 0), (int)$this->auth->accountId()]);
        $this->back(null, 'Gerät entfernt.', '#attack');
    }

    /** Testwarnung sofort über alle eingeschalteten Kanäle. */
    public function attackTest(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $db  = Database::portal();
        $acc = $db->fetchOne("SELECT id, email, email_verified_at, notify_attack_mail, notify_attack_push, notify_discord_webhook
                                FROM accounts WHERE id = ?", [(int)$this->auth->accountId()]);
        if (!$acc || !AttackNotify::wantsAny($acc)) {
            $this->back('Schalte zuerst mindestens einen Kanal ein und speichere.', null, '#attack');
        }
        $last = $_SESSION['attack_test_at'] ?? 0;
        if (time() - $last < 30) $this->back('Bitte warte kurz vor dem nächsten Test.', null, '#attack');
        $_SESSION['attack_test_at'] = time();
        $res = AttackNotify::deliver($db, $acc, [
            'title' => '⚔ Testwarnung', 'body' => "So sieht eine Angriffswarnung aus.\nSchiffe: 1.234 · Einschlag in 4 KT (ca. " . date('H:i', time() + 720) . ' Uhr)',
            'url' => '/portal/account', 'tag' => 'attack-test',
        ]);
        $this->back(null, 'Testwarnung gesendet: ' . $res . '.', '#attack');
    }

    private function pushGuard(): void
    {
        if (!$this->auth->isLoggedIn()) $this->json(['ok' => false, 'error' => 'Nicht angemeldet.'], 401);
        if (!Csrf::verify($_POST['_csrf'] ?? null)) $this->json(['ok' => false, 'error' => 'Sitzung abgelaufen – bitte Seite neu laden.'], 419);
        if (!WebPush::available()) $this->json(['ok' => false, 'error' => 'Push wird von diesem Server nicht unterstützt (openssl fehlt).']);
    }

    public function update(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        if (!$this->auth->verifyPassword((string)($_POST['current_password'] ?? ''))) {
            $this->back('Das aktuelle Passwort ist falsch.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'username') {
            $r = $this->auth->changeUsername((string)($_POST['username'] ?? ''));
            $ok = 'Benutzername geändert.';
        } elseif ($action === 'email') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            if (Mailer::enabled()) {
                // Neue Adresse erst nach Klick auf den Bestätigungslink übernehmen
                $r = $this->auth->checkEmailAvailable($email);
                if ($r['success']) {
                    $acc = $this->auth->account();
                    AccountMail::sendEmailChange((int)$acc['id'], $acc['username'], $email);
                }
                $ok = "Wir haben einen Bestätigungslink an $email geschickt. Bis zur Bestätigung bleibt die bisherige Adresse aktiv.";
            } else {
                $r = $this->auth->changeEmail($email);
                $ok = 'E-Mail-Adresse geändert.';
            }
        } elseif ($action === 'password') {
            $new = (string)($_POST['new_password'] ?? '');
            if ($new !== (string)($_POST['new_password_confirm'] ?? '')) {
                $this->back('Die beiden neuen Passwörter stimmen nicht überein.');
            }
            $r = $this->auth->changePassword($new);
            $ok = 'Passwort geändert. Andere angemeldete Geräte wurden abgemeldet.';
        } else {
            $this->back('Unbekannte Aktion.');
        }
        $r['success'] ? $this->back(null, $ok) : $this->back($r['error'] ?? 'Fehler.');
    }

    // -------------------------------------------------------------------------
    // Benachrichtigungen
    // -------------------------------------------------------------------------

    public function notify(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $vals = [
            'notify_newsletter' => !empty($_POST['notify_newsletter']) ? 1 : 0,
            'notify_round'      => !empty($_POST['notify_round']) ? 1 : 0,
        ];
        Database::portal()->update('accounts', $vals, 'id = ?', [$this->auth->accountId()]);
        ActionLog::account('notify_settings', (int)$this->auth->accountId(), $vals);
        $this->back(null, 'Benachrichtigungen gespeichert.');
    }

    // -------------------------------------------------------------------------
    // Zwei-Faktor (Authenticator-App)
    // -------------------------------------------------------------------------

    private function requirePassword(): void
    {
        if (!$this->auth->verifyPassword((string)($_POST['current_password'] ?? ''))) {
            $this->back('Das aktuelle Passwort ist falsch.');
        }
    }

    /** Einrichtung starten: neuen Schlüssel erzeugen (erst nach Code-Bestätigung aktiv). */
    public function mfaSetup(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $this->requirePassword();
        $_SESSION['totp_setup'] = Totp::newSecret();
        $this->back(null, null, '#mfa');
    }

    public function mfaCancel(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        unset($_SESSION['totp_setup']);
        $this->back(null, null, '#mfa');
    }

    public function mfaEnable(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $secret = $_SESSION['totp_setup'] ?? null;
        if (!$secret) $this->back('Bitte die Einrichtung neu starten.', null, '#mfa');
        $step = Totp::verify($secret, (string)($_POST['code'] ?? ''));
        if ($step === null) $this->back('Der Code stimmt nicht. Prüfe die Uhrzeit deines Handys und versuche es erneut.', null, '#mfa');
        [$plain, $json] = Totp::newRecoveryCodes();
        Database::portal()->update('accounts', [
            'totp_secret' => $secret, 'totp_enabled' => 1, 'totp_last_step' => $step, 'totp_recovery' => $json,
        ], 'id = ?', [$this->auth->accountId()]);
        unset($_SESSION['totp_setup']);
        $_SESSION['recovery_codes_show'] = $plain;
        ActionLog::account('mfa_enabled', (int)$this->auth->accountId());
        $this->back(null, 'Zwei-Faktor-Anmeldung aktiviert.', '#mfa');
    }

    public function mfaDisable(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $this->requirePassword();
        Database::portal()->update('accounts', [
            'totp_secret' => null, 'totp_enabled' => 0, 'totp_last_step' => 0, 'totp_recovery' => null,
        ], 'id = ?', [$this->auth->accountId()]);
        ActionLog::account('mfa_disabled', (int)$this->auth->accountId());
        $this->back(null, 'Zwei-Faktor-Anmeldung deaktiviert.', '#mfa');
    }

    public function mfaRecovery(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $this->requirePassword();
        [$plain, $json] = Totp::newRecoveryCodes();
        Database::portal()->execute("UPDATE accounts SET totp_recovery = ? WHERE id = ? AND totp_enabled = 1", [$json, $this->auth->accountId()]);
        $_SESSION['recovery_codes_show'] = $plain;
        ActionLog::account('mfa_recovery_renewed', (int)$this->auth->accountId());
        $this->back(null, 'Neue Wiederherstellungscodes erzeugt – die alten gelten nicht mehr.', '#mfa');
    }

    // -------------------------------------------------------------------------
    // Passkeys
    // -------------------------------------------------------------------------

    private function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function jsonGuard(): void
    {
        if (!$this->auth->isLoggedIn()) $this->json(['ok' => false, 'error' => 'Nicht angemeldet.'], 401);
        if (!Csrf::verify($_POST['_csrf'] ?? null)) $this->json(['ok' => false, 'error' => 'Sitzung abgelaufen – bitte Seite neu laden.'], 419);
        if (!WebAuthn::available()) $this->json(['ok' => false, 'error' => 'Passkeys brauchen HTTPS und eine eingetragene öffentliche Adresse.']);
    }

    public function passkeyOptions(array $params): void
    {
        $this->jsonGuard();
        $acc = $this->auth->account();
        $ids = array_column(Database::portal()->fetchAll("SELECT credential_id FROM passkeys WHERE account_id = ?", [$acc['id']]), 'credential_id');
        if (count($ids) >= 10) $this->json(['ok' => false, 'error' => 'Maximal 10 Passkeys pro Account.']);
        $this->json(['ok' => true, 'options' => WebAuthn::registrationOptions($acc, $ids)]);
    }

    public function passkeyRegister(array $params): void
    {
        $this->jsonGuard();
        $resp = json_decode((string)($_POST['payload'] ?? ''), true);
        if (!is_array($resp)) $this->json(['ok' => false, 'error' => 'Ungültige Anfrage.']);
        try {
            $key = WebAuthn::verifyRegistration($resp);
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        $db = Database::portal();
        if ($db->fetchOne("SELECT id FROM passkeys WHERE credential_id = ?", [$key['credential_id']])) {
            $this->json(['ok' => false, 'error' => 'Dieser Passkey ist bereits registriert.']);
        }
        $name = trim(preg_replace('/[\x00-\x1f]/u', '', (string)($resp['name'] ?? ''))) ?: 'Passkey';
        $db->insert('passkeys', [
            'account_id'    => $this->auth->accountId(),
            'credential_id' => $key['credential_id'],
            'public_key'    => $key['public_key'],
            'sign_count'    => $key['sign_count'],
            'name'          => mb_substr($name, 0, 64),
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        ActionLog::account('passkey_added', (int)$this->auth->accountId(), ['name' => $name]);
        $_SESSION['account_success'] = 'Passkey „' . $name . '“ hinzugefügt.';
        $this->json(['ok' => true]);
    }

    public function passkeyDelete(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $n = Database::portal()->execute("DELETE FROM passkeys WHERE id = ? AND account_id = ?", [(int)$params['id'], $this->auth->accountId()]);
        if ($n) ActionLog::account('passkey_removed', (int)$this->auth->accountId(), ['id' => (int)$params['id']]);
        $this->back(null, 'Passkey entfernt.', '#passkeys');
    }

    // -------------------------------------------------------------------------
    // Datenauszug
    // -------------------------------------------------------------------------

    public function export(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        $this->requirePassword();
        $id = (int)$this->auth->accountId();
        ActionLog::account('data_export', $id);
        $json = json_encode(DataExport::build($id), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $file = 'die-ewigen-datenauszug-' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$this->auth->username()) . '-' . date('Y-m-d') . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Cache-Control: no-store');
        header('Content-Length: ' . strlen($json));
        echo $json;
        exit;
    }

    /** Account endgültig löschen: Spieler auf allen Servern entfernen, dann den Account selbst. */
    public function delete(array $params): void
    {
        $this->auth->requireLogin();
        Csrf::verifyOrFail();
        if ($this->auth->isAdminLevel() || $this->auth->isAnySupporter()) {
            $this->back('Accounts mit Admin- oder Supporterrechten können nicht selbst gelöscht werden. Bitte die Rechte zuerst abgeben.');
        }
        if (!$this->auth->verifyPassword((string)($_POST['current_password'] ?? ''))) {
            $this->back('Das aktuelle Passwort ist falsch.');
        }
        if (trim((string)($_POST['confirm'] ?? '')) !== 'LÖSCHEN') {
            $this->back('Zur Bestätigung bitte LÖSCHEN eintippen.');
        }

        $accountId = (int)$this->auth->accountId();
        $failed = [];
        foreach ($this->memberServers() as $srv) {
            try {
                $sdb = Database::named($srv['db_name']);
                $pid = $sdb->fetchValue("SELECT id FROM players WHERE account_id = ?", [$accountId]);
                if ($pid) {
                    PlayerPurge::purge($sdb, (int)$pid);
                    ActionLog::player($srv['slug'], (int)$pid, 'account_deleted', []);
                }
            } catch (\Throwable $e) {
                $failed[] = $srv['name'];
            }
        }
        if ($failed) {
            $this->back('Löschen auf folgenden Servern fehlgeschlagen: ' . implode(', ', $failed) . '. Der Account bleibt bestehen – bitte später erneut versuchen.');
        }

        ActionLog::account('account_deleted', $accountId);
        // sessions, server_members und admin_roles hängen per ON DELETE CASCADE am Account
        Database::portal()->execute("DELETE FROM accounts WHERE id = ?", [$accountId]);
        $_SESSION = [];
        session_destroy();
        header('Location: ' . url('/auth/login?notice=account_deleted'));
        exit;
    }

    /** Server, auf denen der Account spielt (mit existierender Datenbank). */
    private function memberServers(): array
    {
        return Database::portal()->fetchAll(
            "SELECT s.id, s.name, s.slug, s.db_name FROM server_members sm JOIN servers s ON s.id = sm.server_id
             WHERE sm.account_id = ? ORDER BY s.name",
            [$this->auth->accountId()]
        );
    }

    private function back(?string $error, ?string $success = null, string $anchor = ''): never
    {
        if ($error !== null) $_SESSION['account_error'] = $error;
        if ($success !== null) $_SESSION['account_success'] = $success;
        header('Location: ' . url('/portal/account') . $anchor);
        exit;
    }
}
