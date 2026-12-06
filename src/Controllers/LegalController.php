<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Auth;
use DieEwigen\Core\Database;
use DieEwigen\Core\Legal;
use DieEwigen\Core\Mailer;

/**
 * Öffentliche Seiten ohne Login: Impressum, Datenschutz, Newsletter-Abmeldung.
 */
class LegalController
{
    public function impressum(array $params): void   { $this->page('impressum'); }
    public function datenschutz(array $params): void { $this->page('datenschutz'); }

    private function page(string $page): void
    {
        $auth  = new Auth();   // Session für Kopfzeile (angemeldet ja/nein)
        $title = Legal::PAGES[$page]['title'];
        $text  = Legal::text($page);
        $html  = $text !== '' ? Legal::render($text) : '';
        $isSuperAdmin = $auth->isLoggedIn() && $auth->isSuperAdmin();
        if ($html === '') http_response_code(404);
        $pageTitle = $title;
        require ROOT . '/src/Views/legal/page.php';
    }

    /** Abmeldelink aus Rundmails: signiert, funktioniert ohne Login. */
    public function unsubscribe(array $params): void
    {
        new Auth();
        $id   = (int)($_GET['a'] ?? 0);
        $kind = (string)($_GET['k'] ?? '');
        $sig  = (string)($_GET['s'] ?? '');
        $col  = ['newsletter' => 'notify_newsletter', 'round' => 'notify_round'][$kind] ?? null;
        $ok   = $id > 0 && $col && Mailer::verifyUnsubscribe($id, $kind, $sig);
        if ($ok) {
            Database::portal()->execute("UPDATE accounts SET $col = 0 WHERE id = ?", [$id]);
            ActionLog::account('unsubscribe', $id, ['kind' => $kind]);
        }
        $pageTitle = 'Abmeldung';
        $title = $ok ? 'Abgemeldet' : 'Link ungültig';
        $kind_ = $ok ? 'success' : 'error';
        $text  = $ok
            ? ($kind === 'round' ? 'Du bekommst keine Erinnerungen an neue Runden mehr.' : 'Du bekommst keinen Newsletter mehr.')
              . "\nDu kannst das jederzeit unter „Mein Konto“ wieder einschalten."
            : 'Dieser Abmeldelink ist ungültig. Du kannst deine Benachrichtigungen auch unter „Mein Konto“ einstellen.';
        $kind = $kind_;
        $link = [url('/portal/account#notify'), 'Zu „Mein Konto“'];
        require ROOT . '/src/Views/auth/message.php';
    }
}
