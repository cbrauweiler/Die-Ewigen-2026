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
 *   POST /game/{slug}/chat/share               Sektorstatus aus dem Allianzchat in Meta teilen (id)
 *   GET  /game/{slug}/chat/names?q=<text>      Namensvorschläge für @Erwähnungen (max. 8)
 */
class ChatController extends GameController
{
    /** Chat-Abfragen laufen im Hintergrund – der Botschutz prüft nur echte Seitenaufrufe. */
    protected bool $botGuard = false;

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
                'partners' => count($ctx['partners']),
                'sector'   => $ctx['sector'] > 0,
                'mod'      => $canMod,
                'name'     => (string)($this->player['player_name'] ?? ''),
                'ignored'  => Chat::ignoreList($portal, $accountId),
            ];
        }
        $this->json($out);
    }

    /** Spielernamen dieses Servers für die @-Vervollständigung (Präfix zuerst, dann enthält). */
    public function names(array $params): void
    {
        if (!$this->start($params)) return;
        $pid = (int)$this->player['id'];
        session_write_close();
        $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 32));
        if ($q === '') $this->json(['ok' => true, 'names' => []]);
        $like = addcslashes($q, '\\%_');
        $rows = Database::server($this->slug)->fetchAll(
            "SELECT player_name FROM players
             WHERE id <> ? AND player_name <> '' AND player_name LIKE ?
             ORDER BY (player_name LIKE ?) DESC, is_npc, player_name
             LIMIT 8",
            [$pid, '%' . $like . '%', $like . '%']
        );
        $this->json(['ok' => true, 'names' => array_column($rows, 'player_name')]);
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

    /**
     * Sektorstatus an die Allianz eines angegriffenen Sektorkollegen posten (Sektorstatus-Seite).
     * Nur für Ziele im eigenen Sektor mit entdeckten eingehenden Flotten; geschrieben wird in
     * den Allianzchat des Ziels (auch wenn man selbst nicht Mitglied ist).
     */
    public function sectorAlert(array $params): void
    {
        if (!$this->start($params, true)) return;
        $db       = Database::server($this->slug);
        $targetId = (int)($_POST['target_id'] ?? 0);
        $target   = $db->fetchOne(
            "SELECT p.id, p.player_name, p.sector_id, sec.number AS sn, sys.system_number AS sy,
                    am.alliance_id, a.tag
             FROM players p
             JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id
             LEFT JOIN alliance_members am ON am.player_id = p.id LEFT JOIN alliances a ON a.id = am.alliance_id
             WHERE p.id = ?", [$targetId]);
        if (!$target || (int)$target['sector_id'] !== (int)$this->player['sector_id']) {
            $this->json(['ok' => false, 'error' => 'Ziel nicht in deinem Sektor.'], 403);
        }
        if (empty($target['alliance_id'])) $this->json(['ok' => false, 'error' => 'Das Ziel ist in keiner Allianz.']);

        $fleets = $db->fetchAll(
            "SELECT f.mission, f.arrives_in_ticks, f.ships_json, p.player_name, p.race, sec.number AS sn, sys.system_number AS sy, a.tag
             FROM fleets f
             JOIN players p ON p.id = f.player_id
             JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id
             LEFT JOIN alliance_members am ON am.player_id = p.id LEFT JOIN alliances a ON a.id = am.alliance_id
             WHERE f.target_player_id = ? AND f.status IN ('outbound','defending') AND f.detected = 1
             ORDER BY f.arrives_in_ticks ASC", [$targetId]);
        if (!$fleets) $this->json(['ok' => false, 'error' => 'Keine eingehenden Flotten mehr.']);

        $parts = [];
        $atk = 0;
        foreach ($fleets as $f) {
            $isAtk = ($f['mission'] ?? '') === 'attack';
            $atk  += $isAtk ? 1 : 0;
            $ships = array_sum(\DieEwigen\Models\Techtree::visibleShips((string)$f['race'], $f['ships_json'], $isAtk));
            $parts[] = ($isAtk ? '⚔ ' : '🛡 ') . $f['player_name'] . ($f['tag'] ? ' [' . $f['tag'] . ']' : '')
                     . ' ' . $f['sn'] . ':' . $f['sy'] . ' · ' . number_format($ships, 0, ',', '.') . ' Schiffe · '
                     . ((int)$f['arrives_in_ticks'] > 0 ? (int)$f['arrives_in_ticks'] . ' KT' : 'vor Ort');
        }
        $head = '🚨 Sektorstatus ' . $target['player_name'] . ' (' . $target['sn'] . ':' . $target['sy'] . '): '
              . $atk . ' Angreifer, ' . (count($fleets) - $atk) . ' Verteidiger – ';
        $text = $head . implode(' | ', $parts);
        if (mb_strlen($text) > Chat::MAX_LENGTH) $text = mb_substr($text, 0, Chat::MAX_LENGTH - 1) . '…';

        $r = Chat::send($db, Database::portal(), $this->server, $this->player, (int)$this->auth->accountId(),
                        'alliance', $text, (int)$target['alliance_id']);
        if ($r['ok']) $r['tag'] = $target['tag'];
        $this->json($r);
    }

    public function share(array $params): void
    {
        if (!$this->start($params, true)) return;
        $this->json(Chat::shareAlert(
            Database::server($this->slug), Database::portal(), $this->server, $this->player,
            (int)$this->auth->accountId(), (int)($_POST['id'] ?? 0)
        ));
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
        // Onlinezeiten: Abfragen im Hintergrund zählen nicht, Schreiben/Moderieren = „nur Chat aktiv“
        $this->activityLevel = $post ? 1 : 0;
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
