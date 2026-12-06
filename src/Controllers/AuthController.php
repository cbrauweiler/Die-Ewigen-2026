<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\AccountMail;
use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;
use DieEwigen\Core\Legal;
use DieEwigen\Core\Mailer;
use DieEwigen\Core\Totp;
use DieEwigen\Core\WebAuthn;

/**
 * Anmeldung, Registrierung (Opt-In), Passwort vergessen, Zwei-Faktor, Passkey-Login.
 */
class AuthController
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    private function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }

    private function redirectIfLoggedIn(): void
    {
        if ($this->auth->isLoggedIn()) $this->redirect('/portal');
    }

    // -------------------------------------------------------------------------
    // Login
    // -------------------------------------------------------------------------

    public function loginForm(array $params): void
    {
        $this->redirectIfLoggedIn();
        $error = $_SESSION['auth_error'] ?? null;
        unset($_SESSION['auth_error']);
        $mailOn           = Mailer::enabled();
        $passkeysOn       = WebAuthn::available();
        $registrationOpen = $this->auth->registrationOpen();
        require ROOT . '/src/Views/auth/login.php';
    }

    public function loginPost(array $params): void
    {
        Csrf::verifyOrFail();
        $result = $this->auth->login($_POST['username'] ?? '', $_POST['password'] ?? '');
        if (!$result['success']) {
            $_SESSION['auth_error'] = $result['error'];
            $this->redirect('/auth/login');
        }
        $this->redirect(!empty($result['mfa']) ? '/auth/mfa' : '/portal');
    }

    public function mfaForm(array $params): void
    {
        $this->redirectIfLoggedIn();
        if (!$this->auth->mfaPendingAccount()) $this->redirect('/auth/login?notice=mfa_expired');
        $error = $_SESSION['auth_error'] ?? null;
        unset($_SESSION['auth_error']);
        require ROOT . '/src/Views/auth/mfa.php';
    }

    public function mfaPost(array $params): void
    {
        Csrf::verifyOrFail();
        $acc = $this->auth->mfaPendingAccount();
        if (!$acc) $this->redirect('/auth/login?notice=mfa_expired');

        $db = Database::portal();
        $ok = false;
        $recovery = trim((string)($_POST['recovery'] ?? ''));
        if ($recovery !== '') {
            $new = Totp::useRecoveryCode($acc['totp_recovery'], $recovery);
            if ($new !== null) {
                $db->update('accounts', ['totp_recovery' => $new], 'id = ?', [$acc['id']]);
                ActionLog::account('mfa_recovery_used', (int)$acc['id'], ['left' => count(json_decode($new, true))]);
                $ok = true;
            }
        } else {
            $step = Totp::verify((string)$acc['totp_secret'], (string)($_POST['code'] ?? ''), (int)$acc['totp_last_step']);
            if ($step !== null) {
                $db->update('accounts', ['totp_last_step' => $step], 'id = ?', [$acc['id']]);
                $ok = true;
            }
        }

        if (!$ok) {
            $_SESSION['mfa_pending']['tries'] = (int)($_SESSION['mfa_pending']['tries'] ?? 0) + 1;
            ActionLog::account('mfa_failed', (int)$acc['id']);
            if ($_SESSION['mfa_pending']['tries'] >= 5) {
                unset($_SESSION['mfa_pending']);
                $_SESSION['auth_error'] = 'Zu viele falsche Codes. Bitte erneut anmelden.';
                $this->redirect('/auth/login');
            }
            $_SESSION['auth_error'] = 'Der Code stimmt nicht.';
            $this->redirect('/auth/mfa');
        }
        $this->auth->completeLogin($acc, $recovery !== '' ? 'recovery_code' : 'totp');
        $this->redirect('/portal');
    }

    // -------------------------------------------------------------------------
    // Passkey-Login (JSON)
    // -------------------------------------------------------------------------

    private function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function jsonCsrf(): void
    {
        if (!Csrf::verify($_POST['_csrf'] ?? null)) $this->json(['ok' => false, 'error' => 'Sitzung abgelaufen – bitte Seite neu laden.'], 419);
    }

    public function passkeyOptions(array $params): void
    {
        $this->jsonCsrf();
        if (!WebAuthn::available()) $this->json(['ok' => false, 'error' => 'Passkeys sind auf dieser Installation nicht verfügbar.']);
        $this->json(['ok' => true, 'options' => WebAuthn::loginOptions()]);
    }

    public function passkeyLogin(array $params): void
    {
        $this->jsonCsrf();
        $resp = json_decode((string)($_POST['payload'] ?? ''), true);
        if (!is_array($resp)) $this->json(['ok' => false, 'error' => 'Ungültige Anfrage.']);
        $db = Database::portal();
        try {
            $row = WebAuthn::verifyLogin($resp, fn(string $id) => $db->fetchOne("SELECT * FROM passkeys WHERE credential_id = ?", [$id]));
        } catch (\Throwable $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        }
        $acc = $db->fetchOne("SELECT * FROM accounts WHERE id = ?", [$row['account_id']]);
        if (!$acc) $this->json(['ok' => false, 'error' => 'Account nicht gefunden.']);
        if ($err = $this->auth->loginBlocked($acc)) $this->json(['ok' => false, 'error' => $err]);
        $db->execute("UPDATE passkeys SET sign_count = ?, last_used_at = ? WHERE id = ?", [$row['new_sign_count'], date('Y-m-d H:i:s'), $row['id']]);
        $this->auth->completeLogin($acc, 'passkey');
        $this->json(['ok' => true, 'redirect' => url('/portal')]);
    }

    // -------------------------------------------------------------------------
    // Registrierung
    // -------------------------------------------------------------------------

    public function registerForm(array $params): void
    {
        $this->redirectIfLoggedIn();
        $error = $_SESSION['auth_error'] ?? null;
        $old   = $_SESSION['auth_old'] ?? [];
        unset($_SESSION['auth_error'], $_SESSION['auth_old']);
        $optIn            = Mailer::enabled();
        $registrationOpen = $this->auth->registrationOpen();
        require ROOT . '/src/Views/auth/register.php';
    }

    public function registerPost(array $params): void
    {
        Csrf::verifyOrFail();
        $username = (string)($_POST['username'] ?? '');
        $email    = (string)($_POST['email'] ?? '');
        $extra = [
            'notify_newsletter' => !empty($_POST['notify_newsletter']) ? 1 : 0,
            'notify_round'      => !empty($_POST['notify_round']) ? 1 : 0,
        ];
        $back = function (string $error) use ($username, $email, $extra): never {
            $_SESSION['auth_error'] = $error;
            $_SESSION['auth_old']   = ['username' => $username, 'email' => $email] + $extra;
            $this->redirect('/auth/register');
        };
        if (Legal::hasPrivacy()) {
            if (empty($_POST['privacy'])) $back('Bitte bestätige, dass du die Datenschutzerklärung gelesen hast.');
            $extra['privacy_accepted_at'] = date('Y-m-d H:i:s');
        }

        if (Mailer::enabled()) {
            $result = $this->auth->registerOptIn($username, $email, $extra);
            if (!$result['success']) $back($result['error']);
            $pageTitle = 'Fast geschafft';
            $title = 'Fast geschafft!';
            $text  = "Wir haben dir eine E-Mail an " . strtolower(trim($email)) . " geschickt.\n"
                   . "Bitte klicke auf den Bestätigungslink darin – danach bekommst du dein Passwort per Mail.\n\n"
                   . "Keine Mail bekommen? Schau im Spam-Ordner nach. Der Link ist 48 Stunden gültig.";
            require ROOT . '/src/Views/auth/message.php';
            exit;
        }

        // Ohne E-Mail-Versand: Passwort selbst wählen, direkt anmelden
        $result = $this->auth->register($username, $email, (string)($_POST['password'] ?? ''),
            array_diff_key($extra, ['notify_newsletter' => 1, 'notify_round' => 1]));
        if (!$result['success']) $back($result['error']);
        $this->auth->login($username, (string)$_POST['password']);
        $this->redirect('/portal');
    }

    public function confirm(array $params): void
    {
        $acc = AccountMail::confirmRegistration((string)($_GET['t'] ?? ''), $this->auth);
        if (!$acc) {
            $pageTitle = 'Link ungültig';
            $title = 'Link ungültig';
            $kind  = 'error';
            $text  = "Dieser Bestätigungslink ist ungültig, schon benutzt oder abgelaufen.\n"
                   . "Wurde deine Adresse bereits bestätigt, kannst du dich anmelden. Sonst registriere dich einfach erneut.";
            require ROOT . '/src/Views/auth/message.php';
            exit;
        }
        if ($this->auth->isLoggedIn()) $this->auth->logout();
        $this->redirect('/auth/login?notice=confirmed');
    }

    public function emailConfirm(array $params): void
    {
        $err = AccountMail::confirmEmailChange((string)($_GET['t'] ?? ''));
        if ($err !== null) {
            $pageTitle = 'Link ungültig';
            $title = 'Link ungültig';
            $kind  = 'error';
            $text  = $err;
            require ROOT . '/src/Views/auth/message.php';
            exit;
        }
        if ($this->auth->isLoggedIn()) {
            $_SESSION['account_success'] = 'Neue E-Mail-Adresse bestätigt.';
            $this->redirect('/portal/account');
        }
        $this->redirect('/auth/login?notice=email_changed');
    }

    // -------------------------------------------------------------------------
    // Passwort vergessen
    // -------------------------------------------------------------------------

    public function forgotForm(array $params): void
    {
        if (!Mailer::enabled()) $this->redirect('/auth/login');
        $sent = !empty($_SESSION['forgot_sent']);
        unset($_SESSION['forgot_sent']);
        require ROOT . '/src/Views/auth/forgot.php';
    }

    public function forgotPost(array $params): void
    {
        Csrf::verifyOrFail();
        if (Mailer::enabled()) AccountMail::requestReset((string)($_POST['login'] ?? ''));
        $_SESSION['forgot_sent'] = true;
        $this->redirect('/auth/forgot');
    }

    public function resetForm(array $params): void
    {
        $token  = (string)($_GET['t'] ?? $_SESSION['reset_token'] ?? '');
        unset($_SESSION['reset_token']);
        $valid  = AccountMail::findToken($token, 'reset') !== null;
        $minLen = $this->auth->minPasswordLength();
        $error  = $_SESSION['auth_error'] ?? null;
        unset($_SESSION['auth_error']);
        require ROOT . '/src/Views/auth/reset.php';
    }

    public function resetPost(array $params): void
    {
        Csrf::verifyOrFail();
        $token = (string)($_POST['t'] ?? '');
        $pw    = (string)($_POST['password'] ?? '');
        if ($pw !== (string)($_POST['password_confirm'] ?? '')) {
            $err = 'Die beiden Passwörter stimmen nicht überein.';
        } else {
            $err = AccountMail::resetPassword($token, $pw, $this->auth);
        }
        if ($err !== null) {
            $_SESSION['auth_error']  = $err;
            $_SESSION['reset_token'] = $token;   // Token nicht in die URL der Fehlerseite
            $this->redirect('/auth/reset');
        }
        if ($this->auth->isLoggedIn()) $this->auth->logout();
        $this->redirect('/auth/login?notice=password_reset');
    }

    public function logout(array $params): void
    {
        $this->auth->logout();
        $this->redirect('/auth/login');
    }
}
