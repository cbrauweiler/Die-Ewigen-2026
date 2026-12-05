<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Chat;
use DieEwigen\Core\Csrf;
use DieEwigen\Core\Database;

/**
 * Live-Chat (JSON-Endpunkte für das Chatfenster aus partials/chat.php). Regeln in Core\Chat.
 *   GET  /game/{slug}/chat/poll?s=<id>&g=<id>  neue Nachrichten (0 = Verlauf laden)
 *   POST /game/{slug}/chat/send                Nachricht schreiben (channel, message)
 *   POST /game/{slug}/chat/delete              Moderation (kind, id)
 *   POST /game/{slug}/chat/ignore              Verfasser ignorieren (kind, id) bzw. aufheben (acc, undo=1)
 */
class ChatController extends GameController
{
    public function poll(array $params): void
    {
        if (!$this->start($params)) return;
        // Session freigeben: Abfragen alle paar Sekunden dürfen Seitenaufrufe nicht blockieren
        $accountId = (int)$this->auth->accountId();
        $canMod    = $this->canModerate();
        session_write_close();

        $db     = Database::server($this->slug);
        $portal = Database::portal();
        $s = max(0, (int)($_GET['s'] ?? 0));
        $g = max(0, (int)($_GET['g'] ?? 0));
        $r = Chat::fetch($db, $portal, $this->player, $accountId, $s, $g);

        $out = ['ok' => true, 'messages' => $r['messages'], 's' => $r['last_server'], 'g' => $r['last_global']];
        if ($s === 0 && $g === 0) {
            $ctx = Chat::context($db, (int)$this->player['id']);
            $out['me'] = [
                'alliance' => $ctx['alliance'] > 0,
                'sector'   => $ctx['sector'] > 0,
                'mod'      => $canMod,
                'ignored'  => Chat::ignoreList($portal, $accountId),
            ];
        }
        $this->json($out);
    }

    public function send(array $params): void
    {
        if (!$this->start($params, true)) return;
        $r = Chat::send(
            Database::server($this->slug), Database::portal(), $this->server, $this->player,
            (int)$this->auth->accountId(), (string)($_POST['channel'] ?? ''), (string)($_POST['message'] ?? '')
        );
        $this->json($r);
    }

    public function delete(array $params): void
    {
        if (!$this->start($params, true)) return;
        $kind = ($_POST['kind'] ?? 's') === 'g' ? 'g' : 's';
        if (!$this->canModerate($kind)) $this->json(['ok' => false, 'error' => 'Keine Berechtigung.'], 403);
        $ok = Chat::delete(Database::server($this->slug), Database::portal(), $kind, (int)($_POST['id'] ?? 0));
        $this->json(['ok' => $ok]);
    }

    public function ignore(array $params): void
    {
        if (!$this->start($params, true)) return;
        $acc    = (int)$this->auth->accountId();
        $portal = Database::portal();
        if (!empty($_POST['undo'])) {
            Chat::unignore($portal, $acc, (int)($_POST['acc'] ?? 0));
            $this->json(['ok' => true, 'ignored' => Chat::ignoreList($portal, $acc)]);
        }
        $kind = ($_POST['kind'] ?? 's') === 'g' ? 'g' : 's';
        $name = Chat::ignore(Database::server($this->slug), $portal, $acc, $kind, (int)($_POST['id'] ?? 0));
        $this->json($name === null
            ? ['ok' => false, 'error' => 'Diesen Verfasser kannst du nicht ignorieren.']
            : ['ok' => true, 'name' => $name, 'ignored' => Chat::ignoreList($portal, $acc)]);
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    private function start(array $params, bool $post = false): bool
    {
        if (!$this->init($params['slug'])) return false;
        if ((int)($this->serverCfg['chat_enabled'] ?? 1) !== 1) {
            $this->json(['ok' => false, 'error' => 'Der Chat ist auf diesem Server deaktiviert.'], 403);
        }
        if ($post) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $this->json(['ok' => false, 'error' => 'POST erwartet.'], 405);
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                $this->json(['ok' => false, 'error' => 'Sitzung abgelaufen – bitte Seite neu laden.'], 419);
            }
        }
        Chat::ensureTables(Database::server($this->slug), Database::portal());
        return true;
    }

    /** Server-Chat: Admins dieses Servers und Supporter; Global: Super-Admins. */
    private function canModerate(string $kind = 's'): bool
    {
        if ($this->auth->isSuperAdmin()) return true;
        if ($kind === 'g') return false;
        $sid = (int)$this->server['id'];
        return $this->auth->isServerAdmin($sid) || $this->auth->isSupporter($sid);
    }

    private function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
