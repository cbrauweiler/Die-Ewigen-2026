<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * AccountMail – Einmal-Links (Opt-In, Passwort vergessen, E-Mail-Wechsel) und die
 * zugehörigen Mails. Tokens liegen nur als SHA-256 in `account_tokens`.
 */
final class AccountMail
{
    public const TTL = [
        'register'     => 48 * 3600,
        'reset'        => 3600,
        'email_change' => 24 * 3600,
    ];

    // -------------------------------------------------------------------------
    // Tokens
    // -------------------------------------------------------------------------

    /** Neues Token anlegen (ältere offene desselben Typs verfallen). @return string Klartext-Token */
    public static function createToken(int $accountId, string $type, ?string $payload = null): string
    {
        $db = Database::portal();
        $db->execute("DELETE FROM account_tokens WHERE account_id = ? AND type = ? AND used_at IS NULL", [$accountId, $type]);
        $raw = bin2hex(random_bytes(24));
        $db->insert('account_tokens', [
            'account_id' => $accountId,
            'type'       => $type,
            'token_hash' => hash('sha256', $raw),
            'payload'    => $payload,
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', time() + self::TTL[$type]),
        ]);
        return $raw;
    }

    /** Gültiges (unbenutztes, nicht abgelaufenes) Token finden. */
    public static function findToken(string $raw, string $type): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $raw)) return null;
        return Database::portal()->fetchOne(
            "SELECT * FROM account_tokens WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ?",
            [hash('sha256', $raw), $type, date('Y-m-d H:i:s')]
        );
    }

    public static function markUsed(int $tokenId): void
    {
        Database::portal()->execute("UPDATE account_tokens SET used_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), $tokenId]);
    }

    /** Wie viele Tokens dieses Typs in der letzten Stunde (gegen Mail-Fluten)? */
    private static function recentCount(int $accountId, string $type): int
    {
        return (int)Database::portal()->fetchValue(
            "SELECT COUNT(*) FROM account_log WHERE account_id = ? AND action = ? AND created_at > ?",
            [$accountId, 'mail_' . $type, date('Y-m-d H:i:s', time() - 3600)]
        );
    }

    /** Lesbares Zufallspasswort (ohne verwechselbare Zeichen), z. B. "k7Pm-x3Rt-9qWe". */
    public static function generatePassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            if ($i && $i % 4 === 0) $out .= '-';
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }

    // -------------------------------------------------------------------------
    // Mails
    // -------------------------------------------------------------------------

    public static function sendConfirmation(int $accountId, string $username, string $email): void
    {
        if (self::recentCount($accountId, 'register') >= 3) return;
        $token = self::createToken($accountId, 'register');
        $link  = Mailer::absUrl('/auth/confirm?t=' . $token);
        $body  = "Hallo $username,\n\n"
               . "willkommen bei Die Ewigen! Bitte bestätige deine E-Mail-Adresse mit diesem Link:\n\n$link\n\n"
               . "Danach schicken wir dir dein Passwort in einer zweiten Mail. Der Link ist 48 Stunden gültig.\n\n"
               . "Wenn du dich nicht registriert hast, ignoriere diese Mail einfach – ohne Bestätigung wird der Account nicht aktiviert und nach 48 Stunden gelöscht.";
        Mailer::sendNow($email, 'Die Ewigen – E-Mail-Adresse bestätigen', Mailer::wrap($body), $accountId);
        ActionLog::account('mail_register', $accountId);
    }

    public static function alreadyRegistered(string $email, string $username): void
    {
        $id = (int)Database::portal()->fetchValue("SELECT id FROM accounts WHERE email = ?", [$email]);
        if (!$id || self::recentCount($id, 'already') >= 2) return;
        $body = "Hallo $username,\n\n"
              . "jemand wollte mit deiner E-Mail-Adresse einen neuen Account bei Die Ewigen anlegen. Du hast bereits einen Account (Benutzername: $username).\n\n"
              . "Passwort vergessen? Hier kannst du ein neues setzen:\n" . Mailer::absUrl('/auth/forgot') . "\n\n"
              . "Warst du das nicht, kannst du diese Mail ignorieren.";
        Mailer::sendNow($email, 'Die Ewigen – Du hast bereits einen Account', Mailer::wrap($body), $id);
        ActionLog::account('mail_already', $id);
    }

    /**
     * Opt-In bestätigen: Adresse als bestätigt markieren, Passwort erzeugen und mailen.
     * @return array|null Account oder null bei ungültigem Link
     */
    public static function confirmRegistration(string $raw, Auth $auth): ?array
    {
        $tok = self::findToken($raw, 'register');
        if (!$tok) return null;
        $db = Database::portal();
        $acc = $db->fetchOne("SELECT * FROM accounts WHERE id = ?", [$tok['account_id']]);
        if (!$acc) return null;
        $password = self::generatePassword();
        $db->update('accounts', [
            'email_verified_at' => date('Y-m-d H:i:s'),
            'password_hash'     => $auth->hashPassword($password),
        ], 'id = ?', [$acc['id']]);
        self::markUsed((int)$tok['id']);
        ActionLog::account('email_verified', (int)$acc['id']);

        $body = "Hallo {$acc['username']},\n\n"
              . "deine E-Mail-Adresse ist bestätigt. Deine Zugangsdaten:\n\n"
              . "Benutzername: {$acc['username']}\nPasswort:     $password\n\n"
              . "Anmelden: " . Mailer::absUrl('/auth/login') . "\n\n"
              . "Tipp: Unter „Mein Konto“ kannst du das Passwort ändern und die Anmeldung mit Authenticator-App oder Passkey absichern.";
        Mailer::sendNow($acc['email'], 'Die Ewigen – Dein Passwort', Mailer::wrap($body), (int)$acc['id']);
        return $acc;
    }

    /** Passwort vergessen: Link schicken, falls es den (bestätigten) Account gibt. Antwort immer neutral. */
    public static function requestReset(string $login): void
    {
        $login = trim($login);
        if ($login === '') return;
        $acc = Database::portal()->fetchOne(
            "SELECT id, username, email, is_npc, email_verified_at FROM accounts WHERE email = ? OR username = ? LIMIT 1",
            [strtolower($login), $login]
        );
        if (!$acc || $acc['is_npc'] || $acc['email_verified_at'] === null) return;
        if (self::recentCount((int)$acc['id'], 'reset') >= 3) return;
        $token = self::createToken((int)$acc['id'], 'reset');
        $link  = Mailer::absUrl('/auth/reset?t=' . $token);
        $body  = "Hallo {$acc['username']},\n\n"
               . "für deinen Account wurde ein neues Passwort angefordert. Mit diesem Link kannst du es setzen (1 Stunde gültig):\n\n$link\n\n"
               . "Hast du das nicht angefordert, ignoriere diese Mail – dein bisheriges Passwort bleibt gültig.";
        Mailer::sendNow($acc['email'], 'Die Ewigen – Passwort zurücksetzen', Mailer::wrap($body), (int)$acc['id']);
        ActionLog::account('mail_reset', (int)$acc['id']);
    }

    /** Neues Passwort per Reset-Link setzen; beendet alle Sitzungen. @return string|null Fehler */
    public static function resetPassword(string $raw, string $password, Auth $auth): ?string
    {
        $tok = self::findToken($raw, 'reset');
        if (!$tok) return 'Der Link ist ungültig oder abgelaufen. Bitte fordere einen neuen an.';
        if (strlen($password) < $auth->minPasswordLength()) {
            return 'Passwort muss mindestens ' . $auth->minPasswordLength() . ' Zeichen lang sein.';
        }
        $db = Database::portal();
        $db->update('accounts', ['password_hash' => $auth->hashPassword($password)], 'id = ?', [$tok['account_id']]);
        self::markUsed((int)$tok['id']);
        $db->execute("DELETE FROM sessions WHERE account_id = ?", [$tok['account_id']]);
        ActionLog::account('password_reset', (int)$tok['account_id']);
        return null;
    }

    /** E-Mail-Wechsel: Bestätigungslink an die NEUE Adresse. */
    public static function sendEmailChange(int $accountId, string $username, string $newEmail): void
    {
        $token = self::createToken($accountId, 'email_change', $newEmail);
        $link  = Mailer::absUrl('/auth/email-confirm?t=' . $token);
        $body  = "Hallo $username,\n\n"
               . "bitte bestätige deine neue E-Mail-Adresse für Die Ewigen mit diesem Link (24 Stunden gültig):\n\n$link\n\n"
               . "Bis dahin bleibt deine bisherige Adresse aktiv.";
        Mailer::sendNow($newEmail, 'Die Ewigen – Neue E-Mail-Adresse bestätigen', Mailer::wrap($body), $accountId);
        ActionLog::account('mail_email_change', $accountId);
    }

    /** @return string|null Fehler */
    public static function confirmEmailChange(string $raw): ?string
    {
        $tok = self::findToken($raw, 'email_change');
        if (!$tok || !$tok['payload']) return 'Der Link ist ungültig oder abgelaufen.';
        $db = Database::portal();
        $email = (string)$tok['payload'];
        if ($db->fetchOne("SELECT id FROM accounts WHERE email = ? AND id <> ?", [$email, $tok['account_id']])) {
            return 'Diese E-Mail-Adresse wird inzwischen von einem anderen Account genutzt.';
        }
        $old = (string)$db->fetchValue("SELECT email FROM accounts WHERE id = ?", [$tok['account_id']]);
        $db->update('accounts', ['email' => $email, 'email_verified_at' => date('Y-m-d H:i:s')], 'id = ?', [$tok['account_id']]);
        self::markUsed((int)$tok['id']);
        ActionLog::account('change_email', (int)$tok['account_id']);
        if ($old && $old !== $email) {
            Mailer::sendNow($old, 'Die Ewigen – E-Mail-Adresse geändert',
                Mailer::wrap("Hallo,\n\ndie E-Mail-Adresse deines Accounts wurde soeben geändert. Warst du das nicht, melde dich bitte umgehend bei uns."),
                (int)$tok['account_id']);
        }
        return null;
    }

    /** Aufräumen (cron): abgelaufene Tokens, nie bestätigte Registrierungen nach 48 h. */
    public static function cleanup(): void
    {
        $db = Database::portal();
        $now = date('Y-m-d H:i:s');
        $db->execute("DELETE FROM account_tokens WHERE expires_at < ?", [date('Y-m-d H:i:s', time() - 86400)]);
        $db->execute(
            "DELETE a FROM accounts a
             WHERE a.email_verified_at IS NULL AND a.is_npc = 0 AND a.created_at < ?
               AND a.email NOT LIKE '%@npc.internal'
               AND NOT EXISTS (SELECT 1 FROM account_tokens t WHERE t.account_id = a.id AND t.type = 'register' AND t.expires_at > ?)
               AND NOT EXISTS (SELECT 1 FROM server_members sm WHERE sm.account_id = a.id)
               AND NOT EXISTS (SELECT 1 FROM admin_roles ar WHERE ar.account_id = a.id)",
            [date('Y-m-d H:i:s', time() - 48 * 3600), $now]
        );
    }
}
