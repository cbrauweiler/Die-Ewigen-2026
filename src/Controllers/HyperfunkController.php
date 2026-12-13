<?php
namespace DieEwigen\Controllers;

use DieEwigen\Core\ActionLog;
use DieEwigen\Core\Database;

class HyperfunkController extends GameController
{
    public function index(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db     = Database::server($this->slug);
        $pid    = $this->player['id'];
        $folder = $params['folder'] ?? 'inbox';
        if (!in_array($folder, ['inbox','outbox','sector','alliance'])) $folder = 'inbox';

        $msgs = $this->getMessages($db, $folder, $pid);

        // Als gelesen markieren (alle außer Ausgang)
        if ($folder !== 'outbox') {
            if ($folder === 'sector') {
                // Sektor-Nachrichten: alle an mich adressierten als gelesen markieren
                $db->execute("UPDATE hyperfunk SET is_read=1 WHERE receiver_id=? AND folder='sector' AND is_read=0", [$pid]);
            } else {
                $db->execute("UPDATE hyperfunk SET is_read=1 WHERE receiver_id=? AND folder=? AND is_read=0", [$pid, $folder]);
            }
        }

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $this->render('hyperfunk', compact('msgs','folder','error','success'));
    }

    public function read(array $params): void
    {
        $this->view($params);
    }

    public function view(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $mid = (int)$params['id'];

        $msg = $db->fetchOne(
            "SELECT h.*, sp.player_name AS sender_name, h.sender_sector, sys_s.system_number AS sender_sys
             FROM hyperfunk h
             JOIN players sp ON sp.id = h.sender_id
             LEFT JOIN systems sys_s ON sys_s.player_id = sp.id
             WHERE h.id = ? AND (h.receiver_id = ? OR h.sender_id = ?)
               AND h.deleted_at IS NULL",
            [$mid, $pid, $pid]
        );

        if (!$msg) {
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk')); exit;
        }

        if ($msg['receiver_id'] == $pid && !$msg['is_read']) {
            $db->execute("UPDATE hyperfunk SET is_read=1 WHERE id=?", [$mid]);
        }

        // Thread laden falls vorhanden
        $thread = [];
        if ($msg['thread_id']) {
            $thread = $db->fetchAll(
                "SELECT h.*, sp.player_name AS sender_name
                 FROM hyperfunk h JOIN players sp ON sp.id = h.sender_id
                 WHERE (h.thread_id = ? OR h.id = ?)
                   AND h.deleted_at IS NULL
                 ORDER BY h.sent_at ASC",
                [$msg['thread_id'], $msg['thread_id']]
            );
        }

        $this->render('hyperfunk_view', compact('msg','thread'));
    }

    public function compose(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        // Vorausgefüllte Koordinate aus Sektoransicht ?target=X:Y
        $targetCoord  = $_GET['target'] ?? '';
        [$prefillSec, $prefillSys] = array_pad(explode(':', $targetCoord, 2), 2, '');

        $replyTo = null;
        if (!empty($_GET['reply'])) {
            $replyTo = $db->fetchOne(
                "SELECT h.*, sp.player_name AS sender_name,
                        h.sender_sector,
                        COALESCE(sys_s.system_number, h.sender_system) AS sender_sys
                 FROM hyperfunk h
                 JOIN players sp ON sp.id = h.sender_id
                 LEFT JOIN systems sys_s ON sys_s.player_id = sp.id
                 WHERE h.id = ? AND h.receiver_id = ?
                   AND h.deleted_at IS NULL",
                [(int)$_GET['reply'], $pid]
            );
            if ($replyTo) {
                $prefillSec = $replyTo['sender_sector'];
                $prefillSys = $replyTo['sender_sys'];
                $db->execute("UPDATE hyperfunk SET is_read=1 WHERE id=?", [(int)$_GET['reply']]);
            }
        }

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $alliance    = $this->playerModel->alliance($pid);
        $prefillType = 'player';

        $this->render('hyperfunk_compose', compact(
            'prefillSec','prefillSys','replyTo','error','success','alliance','prefillType'
        ));
    }

    public function send(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db      = Database::server($this->slug);
        $pid     = $this->player['id'];
        $folder  = trim($_POST['folder']  ?? 'inbox');
        $subject = trim($_POST['subject'] ?? '');
        $body    = trim($_POST['body']    ?? '');

        // Betreff ist optional (Anzeige dann „(kein Betreff)“)
        if ($body === '') {
            $_SESSION['game_error'] = 'Bitte eine Nachricht eingeben.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
        }

        // Hyperfunk-Sperre prüfen
        $ban = $db->fetchValue(
            "SELECT hyperfunk_banned_until FROM players WHERE id = ?", [$pid]
        );
        if ($ban && strtotime($ban) > time()) {
            $_SESSION['game_error'] = 'Dein Hyperfunk ist gesperrt bis ' . date('d.m.Y H:i', strtotime($ban)) . '.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
        }

        $sender = $db->fetchOne(
            "SELECT sec.number AS sector_number, sys.system_number
             FROM players p
             LEFT JOIN sectors sec ON sec.id = p.sector_id
             LEFT JOIN systems sys ON sys.player_id = p.id
             WHERE p.id = ?",
            [$pid]
        );
        $threadId = isset($_POST['thread_id']) ? (int)$_POST['thread_id'] : null;

        // ── Sektor-Nachricht ─────────────────────────────────────────────────
        if ($folder === 'sector') {
            $sectorId = (int)($_POST['sector_id'] ?? $this->player['sector_id']);
            $members  = $db->fetchAll(
                "SELECT p.id FROM players p WHERE p.sector_id = ? AND p.id != ?",
                [$sectorId, $pid]
            );
            $allReceivers = array_column($members, 'id');
            $allReceivers[] = $pid; // Sender bekommt auch eine Kopie
            foreach ($allReceivers as $rid) {
                $db->insert('hyperfunk', [
                    'sender_id'     => $pid,
                    'sender_sector' => $sender['sector_number'],
                    'sender_system' => $sender['system_number'],
                    'receiver_id'   => $rid,
                    'subject'       => mb_substr($subject, 0, 128),
                    'body'          => mb_substr($body, 0, 10000),
                    'folder'        => 'sector',
                    'is_read'       => ($rid === $pid) ? 1 : 0, // eigene Kopie direkt als gelesen
                    'sent_at'       => date('Y-m-d H:i:s'),
                ]);
            }
            $this->pushNotify($db, $allReceivers, (int)$pid, 'Sektor-Funkspruch', $subject, $body);
            ActionLog::player($this->slug, $pid, 'hyperfunk_send', [
                'folder'    => 'sector',
                'sector_id' => $sectorId,
                'subject'   => mb_substr($subject, 0, 128),
                'recipients'=> count($allReceivers),
            ]);
            $_SESSION['game_success'] = 'Sektor-Nachricht gesendet.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk')); exit;
        }

        // ── Allianz-Nachricht ────────────────────────────────────────────────
        if ($folder === 'alliance') {
            $alliance = $this->playerModel->alliance($pid);
            if (!$alliance) {
                $_SESSION['game_error'] = 'Du bist in keiner Allianz.';
                header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
            }
            $members = $db->fetchAll(
                "SELECT player_id FROM alliance_members WHERE alliance_id = ?",
                [(int)$alliance['id']]
            );
            $allReceivers = array_column($members, 'player_id');
            // Sender ist als Mitglied bereits enthalten – Kopie für eigene Outbox-Sicht
            if (!in_array($pid, $allReceivers, true)) $allReceivers[] = $pid;
            foreach ($allReceivers as $rid) {
                $db->insert('hyperfunk', [
                    'sender_id'     => $pid,
                    'sender_sector' => $sender['sector_number'],
                    'sender_system' => $sender['system_number'],
                    'receiver_id'   => $rid,
                    'subject'       => mb_substr($subject, 0, 128),
                    'body'          => mb_substr($body, 0, 10000),
                    'folder'        => 'alliance',
                    'is_read'       => ($rid === $pid) ? 1 : 0,
                    'thread_id'     => $threadId,
                    'sent_at'       => date('Y-m-d H:i:s'),
                ]);
            }
            $this->pushNotify($db, $allReceivers, (int)$pid, 'Allianz-Funkspruch', $subject, $body);
            ActionLog::player($this->slug, $pid, 'hyperfunk_send', [
                'folder'      => 'alliance',
                'alliance_id' => (int)$alliance['id'],
                'subject'     => mb_substr($subject, 0, 128),
                'recipients'  => count($allReceivers),
            ]);
            $_SESSION['game_success'] = 'Allianz-Nachricht gesendet.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk')); exit;
        }

        // ── Spieler-Nachricht ────────────────────────────────────────────────
        $toSec = (int)($_POST['to_sector'] ?? 0);
        $toSys = (int)($_POST['to_system'] ?? 0);

        if (!$toSec || !$toSys) {
            $_SESSION['game_error'] = 'Empfänger-Koordinaten ausfüllen.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
        }

        $receiver = $db->fetchOne(
            "SELECT p.id FROM players p
             WHERE p.sector_id = (SELECT id FROM sectors WHERE number=?)
               AND EXISTS (SELECT 1 FROM systems s WHERE s.player_id=p.id AND s.system_number=?)",
            [$toSec, $toSys]
        );

        if (!$receiver) {
            $_SESSION['game_error'] = "Kein Spieler bei {$toSec}:{$toSys} gefunden.";
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
        }
        if ($receiver['id'] == $pid) {
            $_SESSION['game_error'] = 'Du kannst dir nicht selbst schreiben.';
            header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/compose')); exit;
        }

        $db->insert('hyperfunk', [
            'sender_id'       => $pid,
            'sender_sector'   => $sender['sector_number'],
            'sender_system'   => $sender['system_number'],
            'receiver_id'     => $receiver['id'],
            'receiver_sector' => $toSec,
            'receiver_system' => $toSys,
            'subject'         => mb_substr($subject, 0, 128),
            'body'            => mb_substr($body, 0, 10000),
            'folder'          => 'inbox',
            'thread_id'       => $threadId,
            'sent_at'         => date('Y-m-d H:i:s'),
        ]);

        $this->pushNotify($db, [(int)$receiver['id']], (int)$pid, 'Hyperfunk', $subject, $body);
        ActionLog::player($this->slug, $pid, 'hyperfunk_send', [
            'folder'      => 'inbox',
            'receiver_id' => (int)$receiver['id'],
            'to_coord'    => "{$toSec}:{$toSys}",
            'subject'     => mb_substr($subject, 0, 128),
        ]);
        $_SESSION['game_success'] = 'Hyperfunk gesendet.';
        header('Location: ' . url('/game/'.$this->slug.'/hyperfunk')); exit;
    }

    /** Push „Neue Hyperfunk-Nachricht“ an die Empfänger (ohne Absender). */
    private function pushNotify(Database $db, array $receivers, int $pid, string $kind, string $subject, string $body): void
    {
        $name = (string)($this->player['player_name'] ?? '');
        $receivers = array_values(array_filter(array_map('intval', $receivers), fn($r) => $r !== $pid));
        \DieEwigen\Core\AttackNotify::queuePush($db, $this->slug, $receivers, 'hyperfunk', fn(int $r) => [
            'title' => '📡 ' . $kind . ' von ' . $name,
            'body'  => ($subject !== '' ? $subject . "\n" : '') . \DieEwigen\Core\AttackNotify::excerpt($body),
            'url'   => '/game/' . $this->slug . '/hyperfunk',
        ]);
    }

    private function getMessages(Database $db, string $folder, int $pid): array
    {
        if ($folder === 'inbox') {
            return $db->fetchAll(
                "SELECT h.*, sp.player_name AS sender_name,
                        h.sender_sector, sys_s.system_number AS sender_sys
                 FROM hyperfunk h
                 JOIN players sp ON sp.id = h.sender_id
                 LEFT JOIN systems sys_s ON sys_s.player_id = sp.id
                 WHERE h.receiver_id = ? AND (h.folder IS NULL OR h.folder = 'inbox')
                   AND h.deleted_at IS NULL
                 ORDER BY h.sent_at DESC",
                [$pid]
            );
        }
        if ($folder === 'outbox') {
            return $db->fetchAll(
                "SELECT h.*, rp.player_name AS receiver_name,
                        h.receiver_sector, sys_r.system_number AS receiver_sys
                 FROM hyperfunk h
                 JOIN players rp ON rp.id = h.receiver_id
                 LEFT JOIN systems sys_r ON sys_r.player_id = rp.id
                 WHERE h.sender_id = ?
                   AND h.deleted_at IS NULL
                 ORDER BY h.sent_at DESC",
                [$pid]
            );
        }
        if ($folder === 'sector') {
            return $db->fetchAll(
                "SELECT h.*, sp.player_name AS sender_name,
                        h.sender_sector, sys_s.system_number AS sender_sys
                 FROM hyperfunk h
                 JOIN players sp ON sp.id = h.sender_id
                 LEFT JOIN systems sys_s ON sys_s.player_id = sp.id
                 WHERE h.receiver_id = ? AND h.folder = 'sector'
                   AND h.deleted_at IS NULL
                 ORDER BY h.sent_at DESC",
                [$pid]
            );
        }
        if ($folder === 'alliance') {
            // Allianz-Nachrichten werden beim Versand pro Mitglied einzeln einsortiert
            // → einfache receiver-basierte Abfrage (kein Member-Join nötig).
            return $db->fetchAll(
                "SELECT h.*, sp.player_name AS sender_name,
                        h.sender_sector, sys_s.system_number AS sender_sys
                 FROM hyperfunk h
                 JOIN players sp ON sp.id = h.sender_id
                 LEFT JOIN systems sys_s ON sys_s.player_id = sp.id
                 WHERE h.receiver_id = ? AND h.folder = 'alliance'
                   AND h.deleted_at IS NULL
                 ORDER BY h.sent_at DESC LIMIT 100",
                [$pid]
            );
        }
        return [];
    }

    /**
     * Soft-Delete einer Hyperfunk-Nachricht (eigene Inbox, Outbox, Sektor- oder
     * Allianz-Nachricht). Der Datensatz bleibt für Supporter erhalten.
     */
    public function delete(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];
        $mid = (int)($params['id'] ?? 0);

        $db->execute(
            "UPDATE hyperfunk SET deleted_at = NOW()
             WHERE id = ? AND deleted_at IS NULL
               AND (sender_id = ? OR receiver_id = ?)",
            [$mid, $pid, $pid]
        );

        $folder = $_POST['folder'] ?? 'inbox';
        if (!in_array($folder, ['inbox','outbox','sector','alliance'])) $folder = 'inbox';
        header('Location: ' . url('/game/'.$this->slug.'/hyperfunk/'.$folder));
        exit;
    }
}
