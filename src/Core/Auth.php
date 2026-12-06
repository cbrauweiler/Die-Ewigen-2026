<?php

namespace DieEwigen\Core;

/**
 * Auth – Registrierung, Login, Session, Rollen
 */
class Auth
{
    private Database $db;
    private array    $cfg;

    public function __construct()
    {
        $this->db  = Database::portal();
        $this->cfg = require ROOT . '/config/portal.php';
        $this->startSession();
    }

    // -------------------------------------------------------------------------
    // Session
    // -------------------------------------------------------------------------

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $s = $this->cfg['session'];

        // DB-basierter Session-Handler: Lebensdauer wird durch expires_at in der
        // sessions-Tabelle gesteuert, nicht durch PHP's gc_maxlifetime (Default 24 min).
        $handler = new DbSessionHandler($this->db, (int)$s['lifetime']);
        session_set_save_handler($handler, true);

        // gc_maxlifetime auf cookie_lifetime ziehen, damit PHP nicht selber löscht
        // bevor unser Handler dran ist. Strict-Mode verhindert Session-Fixation.
        ini_set('session.gc_maxlifetime',  (string)$s['lifetime']);
        ini_set('session.gc_probability',  '1');
        ini_set('session.gc_divisor',      '100');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.lazy_write',      '1');

        session_name($s['name']);
        session_set_cookie_params([
            'lifetime' => $s['lifetime'],
            'path'     => '/',
            'secure'   => $s['secure'],
            'httponly' => $s['httponly'],
            'samesite' => $s['samesite'],
        ]);
        session_start();
    }

    // -------------------------------------------------------------------------
    // Registrierung
    // -------------------------------------------------------------------------

    /** Registrierung offen? */
    public function registrationOpen(): bool
    {
        return (bool)($this->cfg['registration']['open'] ?? true);
    }

    /** Benutzername + E-Mail prüfen (Format + Duplikate). @return string|null Fehler */
    private function validateNew(string $username, string $email): ?string
    {
        if (mb_strlen($username) < 3 || mb_strlen($username) > 32) return 'Benutzername muss 3–32 Zeichen lang sein.';
        if (!preg_match('/^[a-zA-Z0-9_\-äöüÄÖÜ]+$/u', $username)) return 'Benutzername enthält ungültige Zeichen.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Ungültige E-Mail-Adresse.';
        return null;
    }

    /**
     * Neuen Account mit selbst gewähltem Passwort anlegen (nur ohne E-Mail-Versand).
     * @return array{success: bool, error?: string, account_id?: int}
     */
    public function register(string $username, string $email, string $password, array $extra = []): array
    {
        if (!$this->registrationOpen()) {
            return ['success' => false, 'error' => 'Registrierung ist derzeit geschlossen.'];
        }
        $username = trim($username);
        $email    = strtolower(trim($email));
        if ($err = $this->validateNew($username, $email)) return ['success' => false, 'error' => $err];
        $minLen = $this->cfg['password']['min_length'] ?? 8;
        if (strlen($password) < $minLen) {
            return ['success' => false, 'error' => "Passwort muss mindestens $minLen Zeichen lang sein."];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE username = ?", [$username])) {
            return ['success' => false, 'error' => 'Benutzername bereits vergeben.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE email = ?", [$email])) {
            return ['success' => false, 'error' => 'E-Mail-Adresse bereits registriert.'];
        }
        $now = date('Y-m-d H:i:s');
        $accountId = $this->db->insert('accounts', $extra + [
            'username'          => $username,
            'email'             => $email,
            'email_verified_at' => $now,
            'password_hash'     => $this->hashPassword($password),
            'created_at'        => $now,
        ]);
        return ['success' => true, 'account_id' => $accountId];
    }

    /**
     * Opt-In-Registrierung: Account ohne nutzbares Passwort anlegen und Bestätigungslink mailen.
     * Ist die Adresse schon bestätigt registriert, bekommt deren Inhaber stattdessen einen
     * Hinweis per Mail – die Antwort ist in beiden Fällen gleich (keine Adress-Ausspähung).
     * @return array{success: bool, error?: string}
     */
    public function registerOptIn(string $username, string $email, array $extra = []): array
    {
        if (!$this->registrationOpen()) {
            return ['success' => false, 'error' => 'Registrierung ist derzeit geschlossen.'];
        }
        $username = trim($username);
        $email    = strtolower(trim($email));
        if ($err = $this->validateNew($username, $email)) return ['success' => false, 'error' => $err];

        $byMail = $this->db->fetchOne("SELECT id, username, email_verified_at FROM accounts WHERE email = ?", [$email]);
        if ($byMail && $byMail['email_verified_at'] !== null) {
            AccountMail::alreadyRegistered($email, $byMail['username']);
            return ['success' => true];
        }
        $byName = $this->db->fetchOne("SELECT id, email_verified_at, email FROM accounts WHERE username = ?", [$username]);
        if ($byName && !($byName['email_verified_at'] === null && $byMail && (int)$byMail['id'] === (int)$byName['id'])) {
            // Name gehört einem anderen (oder bestätigten) Account
            if ($byName['email_verified_at'] !== null || !$this->staleUnverified((int)$byName['id'])) {
                return ['success' => false, 'error' => 'Benutzername bereits vergeben.'];
            }
            $this->db->execute("DELETE FROM accounts WHERE id = ?", [$byName['id']]);
        }

        if ($byMail) {
            // Unbestätigte Registrierung mit dieser Adresse → aktualisieren und Link neu senden
            $accountId = (int)$byMail['id'];
            $this->db->update('accounts', $extra + ['username' => $username], 'id = ?', [$accountId]);
        } else {
            $accountId = $this->db->insert('accounts', $extra + [
                'username'      => $username,
                'email'         => $email,
                // nicht nutzbarer Hash – das Passwort wird erst nach der Bestätigung erzeugt
                'password_hash' => '!' . bin2hex(random_bytes(16)),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        }
        AccountMail::sendConfirmation($accountId, $username, $email);
        return ['success' => true];
    }

    /** Unbestätigter Account, dessen Link abgelaufen ist (darf überschrieben werden)? */
    private function staleUnverified(int $accountId): bool
    {
        return !$this->db->fetchOne(
            "SELECT id FROM account_tokens WHERE account_id = ? AND type = 'register' AND used_at IS NULL AND expires_at > ?",
            [$accountId, date('Y-m-d H:i:s')]
        );
    }

    public function hashPassword(string $password): string
    {
        return password_hash($password, $this->cfg['password']['algorithm'], ['cost' => $this->cfg['password']['cost']]);
    }

    public function minPasswordLength(): int
    {
        return (int)($this->cfg['password']['min_length'] ?? 8);
    }

    // -------------------------------------------------------------------------
    // Login / Logout
    // -------------------------------------------------------------------------

    /**
     * Passwort-Anmeldung. Bei aktiver Zwei-Faktor-Anmeldung wird nur ein
     * MFA-Zwischenstand gesetzt ($_SESSION['mfa_pending']) → 'mfa' => true.
     * @return array{success: bool, error?: string, mfa?: bool}
     */
    public function login(string $usernameOrEmail, string $password): array
    {
        $usernameOrEmail = trim($usernameOrEmail);

        $account = $this->db->fetchOne(
            "SELECT * FROM accounts WHERE username = ? OR email = ? LIMIT 1",
            [$usernameOrEmail, strtolower($usernameOrEmail)]
        );

        if (!$account || !password_verify($password, $account['password_hash'])) {
            return ['success' => false, 'error' => 'Ungültige Anmeldedaten.'];
        }
        if ($err = $this->loginBlocked($account)) {
            return ['success' => false, 'error' => $err];
        }
        if (!empty($account['totp_enabled'])) {
            session_regenerate_id(true);
            $_SESSION['mfa_pending'] = ['id' => (int)$account['id'], 'at' => time(), 'tries' => 0];
            return ['success' => true, 'mfa' => true];
        }
        $this->completeLogin($account, 'password');
        return ['success' => true];
    }

    /** Darf sich der Account anmelden? @return string|null Fehlertext */
    public function loginBlocked(array $account): ?string
    {
        if (array_key_exists('email_verified_at', $account) && $account['email_verified_at'] === null) {
            return 'Bitte bestätige zuerst deine E-Mail-Adresse über den Link aus der Registrierungs-Mail.';
        }
        if ($account['is_banned']) {
            return 'Account gesperrt: ' . ($account['ban_reason'] ?? 'Kein Grund angegeben.');
        }
        return null;
    }

    /** Anmeldung abschließen (nach Passwort, Passwort + MFA oder Passkey). */
    public function completeLogin(array $account, string $method): void
    {
        // Neue Session-ID, dann account_id/username eintragen. Der DbSessionHandler
        // schreibt den Datensatz inkl. account_id, ip, ua, expires_at beim Script-Ende.
        session_regenerate_id(true);
        unset($_SESSION['mfa_pending'], $_SESSION['webauthn']);
        $_SESSION['account_id'] = $account['id'];
        $_SESSION['username']   = $account['username'];

        $this->db->update('accounts', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$account['id']]);
        ActionLog::account('login', (int)$account['id'], $method !== 'password' ? ['method' => $method] : []);
    }

    /** Account, der gerade auf den zweiten Faktor wartet (max. 5 Minuten). */
    public function mfaPendingAccount(): ?array
    {
        $p = $_SESSION['mfa_pending'] ?? null;
        if (!$p || time() - (int)$p['at'] > 300) {
            unset($_SESSION['mfa_pending']);
            return null;
        }
        return $this->db->fetchOne("SELECT * FROM accounts WHERE id = ?", [(int)$p['id']]);
    }

    public function logout(): void
    {
        $accountId = $this->accountId();
        if ($accountId) {
            ActionLog::account('logout', $accountId);
        }
        $_SESSION = [];
        // session_destroy() ruft DbSessionHandler::destroy() und löscht die Zeile.
        session_destroy();
    }

    // -------------------------------------------------------------------------
    // Prüfungen
    // -------------------------------------------------------------------------

    public function isLoggedIn(): bool
    {
        return !empty($_SESSION['account_id']);
    }

    public function accountId(): ?int
    {
        return $_SESSION['account_id'] ?? null;
    }

    public function username(): ?string
    {
        return $_SESSION['username'] ?? null;
    }

    /** Aktuellen Account aus DB laden */
    public function account(): ?array
    {
        if (!$this->isLoggedIn()) {
            return null;
        }
        return $this->db->fetchOne(
            "SELECT id, username, email, email_verified_at, created_at, last_login, totp_enabled, notify_newsletter, notify_round FROM accounts WHERE id = ?",
            [$this->accountId()]
        );
    }

    // -------------------------------------------------------------------------
    // Account-Daten ändern (Portal → Mein Konto)
    // -------------------------------------------------------------------------

    /** Passwort des eingeloggten Accounts prüfen. */
    public function verifyPassword(string $password): bool
    {
        $row = $this->db->fetchOne("SELECT password_hash FROM accounts WHERE id = ?", [$this->accountId()]);
        return $row && password_verify($password, $row['password_hash']);
    }

    /** @return array{success: bool, error?: string} */
    public function changeUsername(string $username): array
    {
        $username = trim($username);
        if (strlen($username) < 3 || strlen($username) > 32) {
            return ['success' => false, 'error' => 'Benutzername muss 3–32 Zeichen lang sein.'];
        }
        if (!preg_match('/^[a-zA-Z0-9_\-äöüÄÖÜ]+$/', $username)) {
            return ['success' => false, 'error' => 'Benutzername enthält ungültige Zeichen.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE username = ? AND id <> ?", [$username, $this->accountId()])) {
            return ['success' => false, 'error' => 'Benutzername bereits vergeben.'];
        }
        $this->db->update('accounts', ['username' => $username], 'id = ?', [$this->accountId()]);
        $_SESSION['username'] = $username;
        ActionLog::account('change_username', (int)$this->accountId(), ['username' => $username]);
        return ['success' => true];
    }

    /** @return array{success: bool, error?: string} */
    public function changeEmail(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Ungültige E-Mail-Adresse.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE email = ? AND id <> ?", [$email, $this->accountId()])) {
            return ['success' => false, 'error' => 'E-Mail-Adresse bereits registriert.'];
        }
        $this->db->update('accounts', ['email' => $email], 'id = ?', [$this->accountId()]);
        ActionLog::account('change_email', (int)$this->accountId());
        return ['success' => true];
    }

    /** Neue Adresse gültig und frei? (für den Wechsel per Bestätigungslink) */
    public function checkEmailAvailable(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Ungültige E-Mail-Adresse.'];
        }
        $current = (string)$this->db->fetchValue("SELECT email FROM accounts WHERE id = ?", [$this->accountId()]);
        if ($current === $email) {
            return ['success' => false, 'error' => 'Das ist bereits deine E-Mail-Adresse.'];
        }
        if ($this->db->fetchOne("SELECT id FROM accounts WHERE email = ? AND id <> ?", [$email, $this->accountId()])) {
            return ['success' => false, 'error' => 'E-Mail-Adresse bereits registriert.'];
        }
        return ['success' => true];
    }

    /** Neues Passwort setzen; alle anderen Sitzungen des Accounts werden beendet. */
    public function changePassword(string $password): array
    {
        $minLen = $this->cfg['password']['min_length'] ?? 8;
        if (strlen($password) < $minLen) {
            return ['success' => false, 'error' => "Passwort muss mindestens $minLen Zeichen lang sein."];
        }
        $this->db->update('accounts', ['password_hash' => $this->hashPassword($password)], 'id = ?', [$this->accountId()]);
        session_regenerate_id(true);
        try {
            $this->db->execute("DELETE FROM sessions WHERE account_id = ? AND id <> ?", [$this->accountId(), session_id()]);
        } catch (\Throwable) {}
        ActionLog::account('change_password', (int)$this->accountId());
        return ['success' => true];
    }

    // -------------------------------------------------------------------------
    // Rollen
    // -------------------------------------------------------------------------

    public function isSuperAdmin(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'super_admin'",
            [$id]
        );
    }

    public function isServerAdmin(int $serverId, ?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'server_admin' AND server_id = ?",
            [$id, $serverId]
        );
    }

    public function isAnyAdmin(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ?",
            [$id]
        );
    }

    /** Super-Admin oder Server-Admin (kein Supporter) */
    public function isAdminLevel(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role IN ('super_admin','server_admin')",
            [$id]
        );
    }

    /** Hat mindestens eine Supporter-Rolle (oder ist Super-Admin) */
    public function isAnySupporter(?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'supporter'",
            [$id]
        );
    }

    public function isSupporter(int $serverId, ?int $accountId = null): bool
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return false;
        if ($this->isSuperAdmin($id)) return true;
        if ($this->isServerAdmin($serverId, $id)) return true;
        return (bool) $this->db->fetchOne(
            "SELECT id FROM admin_roles WHERE account_id = ? AND role = 'supporter' AND server_id = ?",
            [$id, $serverId]
        );
    }

    /** Alle Server-IDs für die der Account eine Supporter-Rolle hat */
    public function supporterServerIds(?int $accountId = null): array
    {
        $id = $accountId ?? $this->accountId();
        if (!$id) return [];
        $rows = $this->db->fetchAll(
            "SELECT server_id FROM admin_roles WHERE account_id = ? AND role = 'supporter' AND server_id IS NOT NULL",
            [$id]
        );
        return array_column($rows, 'server_id');
    }

    // -------------------------------------------------------------------------
    // Guards (Redirect bei fehlender Berechtigung)
    // -------------------------------------------------------------------------

    public function requireLogin(): void
    {
        if (!$this->isLoggedIn()) {
            header('Location: ' . url('/auth/login'));
            exit;
        }
    }

    public function requireSuperAdmin(): void
    {
        $this->requireLogin();
        if (!$this->isSuperAdmin()) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireServerAdmin(int $serverId): void
    {
        $this->requireLogin();
        if (!$this->isServerAdmin($serverId)) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireSupporter(int $serverId): void
    {
        $this->requireLogin();
        if (!$this->isSupporter($serverId)) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }

    public function requireAdminLevel(): void
    {
        $this->requireLogin();
        if (!$this->isAdminLevel()) {
            header('Location: ' . url('/portal'));
            exit;
        }
    }
}
