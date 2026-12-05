<?php

namespace DieEwigen\Controllers;

use DieEwigen\Core\Database;

class AllianceController extends GameController
{
    // ─── Hilfsmethoden ──────────────────────────────────────────────────────────

    private function myAlliance(Database $db, int $playerId): ?array
    {
        return $db->fetchOne(
            "SELECT a.*, am.role AS my_role
             FROM alliances a
             JOIN alliance_members am ON am.alliance_id = a.id
             WHERE am.player_id = ?",
            [$playerId]
        );
    }

    private function redirectWithError(string $slug, string $msg, string $tab = ''): never
    {
        $_SESSION['game_error'] = $msg;
        $path = '/game/' . $slug . '/alliance' . ($tab ? '/' . $tab : '');
        header('Location: ' . url($path));
        exit;
    }

    private function redirectWithSuccess(string $slug, string $msg, string $tab = ''): never
    {
        $_SESSION['game_success'] = $msg;
        $path = '/game/' . $slug . '/alliance' . ($tab ? '/' . $tab : '');
        header('Location: ' . url($path));
        exit;
    }

    private function notifyLeaders(Database $db, int $allianceId, string $subject, string $body, ?int $excludePlayerId = null): void
    {
        $leaders = $db->fetchAll(
            "SELECT player_id FROM alliance_members WHERE alliance_id = ? AND role IN ('founder','co_leader')",
            [$allianceId]
        );
        foreach ($leaders as $l) {
            if ($excludePlayerId !== null && (int)$l['player_id'] === $excludePlayerId) continue;
            $db->insert('messages', [
                'player_id' => (int)$l['player_id'],
                'type'      => 'system',
                'subject'   => $subject,
                'body'      => $body,
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function notifyAllMembers(Database $db, int $allianceId, string $subject, string $body, ?int $excludePlayerId = null): void
    {
        $members = $db->fetchAll(
            "SELECT player_id FROM alliance_members WHERE alliance_id = ?",
            [$allianceId]
        );
        foreach ($members as $m) {
            if ($excludePlayerId !== null && (int)$m['player_id'] === $excludePlayerId) continue;
            $db->insert('messages', [
                'player_id' => (int)$m['player_id'],
                'type'      => 'system',
                'subject'   => $subject,
                'body'      => $body,
                'sent_at'   => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function notifyPlayer(Database $db, int $playerId, string $subject, string $body): void
    {
        $db->insert('messages', [
            'player_id' => $playerId,
            'type'      => 'system',
            'subject'   => $subject,
            'body'      => $body,
            'sent_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    // ─── SHOW (Alle Tabs) ───────────────────────────────────────────────────────

    public function show(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $page = 'alliance';
        $tab  = $params['tab'] ?? 'overview';

        $validTabs = ['overview', 'members', 'requests', 'diplomacy', 'fleets', 'join'];
        if (!in_array($tab, $validTabs)) $tab = 'overview';

        $db       = Database::server($this->slug);
        $pid      = $this->player['id'];
        $alliance = $this->myAlliance($db, $pid);

        if (!$alliance && $tab !== 'join') $tab = 'join';
        if ($alliance  && $tab === 'join') $tab = 'overview';

        $error   = $_SESSION['game_error']   ?? null;
        $success = $_SESSION['game_success'] ?? null;
        unset($_SESSION['game_error'], $_SESSION['game_success']);

        $myRole        = $alliance['my_role'] ?? null;
        $memberCount   = $alliance ? (int)$db->fetchValue(
            "SELECT COUNT(*) FROM alliance_members WHERE alliance_id = ?", [$alliance['id']]
        ) : 0;

        // Tab-spezifische Daten laden
        $members        = [];
        $requests       = [];
        $outgoing       = [];
        $incoming       = [];
        $otherAlliances = [];
        $memberFleets   = [];
        $allAlliances   = [];
        $myPendingIds   = [];

        if (!$alliance) {
            $allAlliances = $db->fetchAll(
                "SELECT a.id, a.name, a.tag, a.description,
                        COUNT(am.id) AS member_count
                 FROM alliances a
                 JOIN alliance_members am ON am.alliance_id = a.id
                 GROUP BY a.id
                 ORDER BY member_count DESC, a.name ASC"
            );
            $pending = $db->fetchAll(
                "SELECT alliance_id FROM alliance_requests WHERE player_id = ? AND status = 'pending'",
                [$pid]
            );
            $myPendingIds = array_column($pending, 'alliance_id', 'alliance_id');

        } elseif ($tab === 'members') {
            $members = $db->fetchAll(
                "SELECT am.id AS am_id, am.player_id, am.role, am.joined_at,
                        p.player_name, p.points, p.race, p.last_active,
                        p.vacation_until, p.vacation_started_at, p.deletion_at,
                        sec.number AS sector_num, sys.system_number
                 FROM alliance_members am
                 JOIN players p ON p.id = am.player_id
                 LEFT JOIN systems sys ON sys.player_id = p.id
                 LEFT JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE am.alliance_id = ?
                 ORDER BY FIELD(am.role,'founder','co_leader','fleet_admin','member'), p.points DESC",
                [$alliance['id']]
            );

        } elseif ($tab === 'requests') {
            if (in_array($myRole, ['founder', 'co_leader'])) {
                $requests = $db->fetchAll(
                    "SELECT ar.id, ar.player_id, ar.message, ar.created_at,
                            p.player_name, p.points, p.race
                     FROM alliance_requests ar
                     JOIN players p ON p.id = ar.player_id
                     WHERE ar.alliance_id = ? AND ar.status = 'pending'
                     ORDER BY ar.created_at ASC",
                    [$alliance['id']]
                );
            }

        } elseif ($tab === 'diplomacy') {
            $outgoing = $db->fetchAll(
                "SELECT ad.*, a.name AS target_name, a.tag AS target_tag,
                        p.player_name AS initiator_name
                 FROM alliance_diplomacy ad
                 JOIN alliances a ON a.id = ad.target_alliance_id
                 JOIN players p ON p.id = ad.initiated_by
                 WHERE ad.alliance_id = ?
                 ORDER BY ad.type, ad.accepted, ad.created_at",
                [$alliance['id']]
            );
            $incoming = $db->fetchAll(
                "SELECT ad.*, a.name AS target_name, a.tag AS target_tag,
                        p.player_name AS initiator_name
                 FROM alliance_diplomacy ad
                 JOIN alliances a ON a.id = ad.alliance_id
                 JOIN players p ON p.id = ad.initiated_by
                 WHERE ad.target_alliance_id = ?
                 ORDER BY ad.type, ad.accepted, ad.created_at",
                [$alliance['id']]
            );
            $otherAlliances = $db->fetchAll(
                "SELECT a.id, a.name, a.tag FROM alliances a WHERE a.id != ? ORDER BY a.name",
                [$alliance['id']]
            );

        } elseif ($tab === 'fleets') {
            // Wie im Original (ally_fleet.php): Summen nach Auftrag für alle Mitglieder sichtbar,
            // die Einzelflotten (Heimat, I–III je Mitglied) nur für Leader, Co-Leader und Fleet Commander.
            $fleetDetails = in_array($myRole, ['founder', 'co_leader', 'fleet_admin'], true);
            $members = $db->fetchAll(
                "SELECT p.id, p.player_name, p.race, sec.number AS sector_num, sys.system_number
                 FROM alliance_members am
                 JOIN players p ON p.id = am.player_id
                 LEFT JOIN systems sys ON sys.player_id = p.id
                 LEFT JOIN sectors sec ON sec.id = sys.sector_id
                 WHERE am.alliance_id = ?
                 ORDER BY sec.number, sys.system_number",
                [$alliance['id']]
            );
            $ids = array_map(fn($m) => (int)$m['id'], $members);
            $slots = []; $onMission = [];
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                foreach ($db->fetchAll(
                    "SELECT player_id, slot_number, status, mission, ships_json, arrives_in_ticks, defend_ticks_remaining
                     FROM fleets WHERE player_id IN ({$ph})", $ids
                ) as $f) {
                    $slots[(int)$f['player_id']][(int)$f['slot_number']] = $f;
                }
                // Schiffe auf Missionen (kommen aus der Heimatflotte, Original: Auftrag 4)
                try {
                    foreach ($db->fetchAll(
                        "SELECT player_id, units_json FROM player_missions WHERE status = 'active' AND player_id IN ({$ph})", $ids
                    ) as $pm) {
                        foreach (json_decode($pm['units_json'] ?? '[]', true) ?: [] as $u) {
                            if (($u['type'] ?? '') === 'ship') {
                                $onMission[(int)$pm['player_id']] = ($onMission[(int)$pm['player_id']] ?? 0) + (int)($u['qty'] ?? 0);
                            }
                        }
                    }
                } catch (\Throwable) { /* Missionstabelle noch nicht angelegt */ }
            }
            $fleetTotals = ['attack' => 0, 'defend' => 0, 'return' => 0, 'mission' => 0, 'home' => 0, 'all' => 0];
            $fleetRows   = [];
            foreach ($members as $m) {
                $pid2 = (int)$m['id'];
                $row  = ['member' => $m, 'cells' => [], 'mission' => (int)($onMission[$pid2] ?? 0), 'total' => 0];
                for ($slot = 0; $slot <= 3; $slot++) {
                    $f    = $slots[$pid2][$slot] ?? null;
                    $size = $f ? array_sum(array_map('intval', json_decode($f['ships_json'] ?? '{}', true) ?: [])) : 0;
                    $state = 'home'; $time = null;
                    if ($f && $slot > 0) {
                        if ($f['status'] === 'returning' || $f['mission'] === 'return') { $state = 'return'; $time = $f['arrives_in_ticks']; }
                        elseif ($f['status'] === 'defending') { $state = 'defend'; $time = $f['defend_ticks_remaining']; }
                        elseif ($f['status'] === 'outbound') { $state = $f['mission'] === 'defend' ? 'defend' : 'attack'; $time = $f['arrives_in_ticks']; }
                    }
                    $row['cells'][$slot] = ['size' => $size, 'state' => $state, 'time' => $time];
                    $row['total'] += $size;
                    $fleetTotals[$state] += $size;
                }
                $row['total'] += $row['mission'];
                $fleetTotals['mission'] += $row['mission'];
                $fleetTotals['all'] += $row['total'];
                $fleetRows[] = $row;
            }
        }

        $this->render('alliance', get_defined_vars());
    }

    // ─── CREATE ─────────────────────────────────────────────────────────────────

    public function create(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        if ($this->myAlliance($db, $pid)) {
            $this->redirectWithError($this->slug, 'Du bist bereits Mitglied einer Allianz.');
        }

        $name = trim($_POST['name'] ?? '');
        $tag  = strtoupper(trim($_POST['tag'] ?? ''));
        $desc = trim($_POST['description'] ?? '');

        if (mb_strlen($name) < 3 || mb_strlen($name) > 64) {
            $this->redirectWithError($this->slug, 'Allianzname muss 3–64 Zeichen lang sein.');
        }
        if (mb_strlen($tag) < 2 || mb_strlen($tag) > 6) {
            $this->redirectWithError($this->slug, 'TAG muss 2–6 Zeichen lang sein.');
        }
        if (!preg_match('/^[A-Z0-9]+$/u', $tag)) {
            $this->redirectWithError($this->slug, 'TAG darf nur Großbuchstaben und Ziffern enthalten.');
        }

        $existing = $db->fetchValue(
            "SELECT id FROM alliances WHERE name = ? OR tag = ?", [$name, $tag]
        );
        if ($existing) {
            $this->redirectWithError($this->slug, 'Name oder TAG bereits vergeben.');
        }

        $db->beginTransaction();
        try {
            $aid = $db->insert('alliances', [
                'name'        => $name,
                'tag'         => $tag,
                'founder_id'  => $pid,
                'description' => $desc ?: null,
            ]);
            $db->insert('alliance_members', [
                'alliance_id' => $aid,
                'player_id'   => $pid,
                'role'        => 'founder',
            ]);
            $db->commit();
        } catch (\Throwable) {
            $db->rollback();
            $this->redirectWithError($this->slug, 'Fehler beim Erstellen der Allianz.');
        }

        $this->redirectWithSuccess($this->slug, "Allianz [{$tag}] {$name} gegründet!");
    }

    // ─── APPLY ──────────────────────────────────────────────────────────────────

    public function apply(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        if ($this->myAlliance($db, $pid)) {
            $this->redirectWithError($this->slug, 'Du bist bereits Mitglied einer Allianz.');
        }

        $allianceId = (int)($params['id'] ?? 0);
        $message    = mb_substr(trim($_POST['message'] ?? ''), 0, 255);

        $alliance = $db->fetchOne("SELECT id, name FROM alliances WHERE id = ?", [$allianceId]);
        if (!$alliance) {
            $this->redirectWithError($this->slug, 'Allianz nicht gefunden.');
        }

        $existing = $db->fetchOne(
            "SELECT id, status FROM alliance_requests WHERE alliance_id = ? AND player_id = ?",
            [$allianceId, $pid]
        );
        if ($existing) {
            if ($existing['status'] === 'pending') {
                $this->redirectWithError($this->slug, 'Du hast bereits eine ausstehende Anfrage gesendet.');
            }
            // Abgelehnte Anfrage: alten Eintrag ersetzen
            $db->execute(
                "DELETE FROM alliance_requests WHERE alliance_id = ? AND player_id = ?",
                [$allianceId, $pid]
            );
        }

        $db->insert('alliance_requests', [
            'alliance_id' => $allianceId,
            'player_id'   => $pid,
            'message'     => $message ?: null,
        ]);

        $applicantName = $this->player['player_name'];
        $this->notifyLeaders(
            $db, $allianceId,
            '◈ Neue Beitrittsanfrage',
            "{$applicantName} hat eine Beitrittsanfrage an eure Allianz [{$alliance['name']}] gestellt."
            . ($message ? "\n\nNachricht: {$message}" : '')
        );

        $this->redirectWithSuccess($this->slug, "Beitrittsanfrage an [{$alliance['name']}] gesendet.");
    }

    // ─── APPLY-ACTION (annehmen / ablehnen) ─────────────────────────────────────

    public function applyAction(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'requests');
        }

        $requestId = (int)($_POST['request_id'] ?? 0);
        $action    = $_POST['action'] ?? '';

        $request = $db->fetchOne(
            "SELECT * FROM alliance_requests WHERE id = ? AND alliance_id = ? AND status = 'pending'",
            [$requestId, $alliance['id']]
        );
        if (!$request) {
            $this->redirectWithError($this->slug, 'Anfrage nicht gefunden.', 'requests');
        }

        if ($action === 'accept') {
            $alreadyMember = $db->fetchValue(
                "SELECT id FROM alliance_members WHERE player_id = ?", [$request['player_id']]
            );
            if ($alreadyMember) {
                $db->execute("UPDATE alliance_requests SET status='rejected' WHERE id=?", [$requestId]);
                $this->redirectWithError($this->slug, 'Spieler ist bereits in einer Allianz.', 'requests');
            }
            $db->beginTransaction();
            try {
                $db->insert('alliance_members', [
                    'alliance_id' => $alliance['id'],
                    'player_id'   => $request['player_id'],
                    'role'        => 'member',
                ]);
                $db->execute("UPDATE alliance_requests SET status='accepted' WHERE id=?", [$requestId]);
                $db->execute(
                    "UPDATE alliance_requests SET status='rejected'
                     WHERE player_id=? AND status='pending' AND id!=?",
                    [$request['player_id'], $requestId]
                );
                $db->commit();
            } catch (\Throwable) {
                $db->rollback();
                $this->redirectWithError($this->slug, 'Fehler beim Aufnehmen.', 'requests');
            }
            $this->notifyPlayer(
                $db, (int)$request['player_id'],
                '◈ Aufnahme in Allianz',
                "Deine Beitrittsanfrage bei [{$alliance['tag']}] {$alliance['name']} wurde angenommen. Willkommen!"
            );
            $this->redirectWithSuccess($this->slug, 'Mitglied aufgenommen.', 'requests');
        }

        // Ablehnen – optional den Bewerber informieren
        $this->notifyPlayer(
            $db, (int)$request['player_id'],
            '◈ Beitrittsanfrage abgelehnt',
            "Deine Beitrittsanfrage bei [{$alliance['tag']}] {$alliance['name']} wurde abgelehnt."
        );
        $db->execute("UPDATE alliance_requests SET status='rejected' WHERE id=?", [$requestId]);
        $this->redirectWithSuccess($this->slug, 'Anfrage abgelehnt.', 'requests');
    }

    // ─── LEAVE ──────────────────────────────────────────────────────────────────

    public function leave(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance) {
            header('Location: ' . url('/game/' . $this->slug . '/alliance'));
            exit;
        }
        if ($alliance['my_role'] === 'founder') {
            $this->redirectWithError($this->slug, 'Leader kann die Allianz nicht verlassen. Verwende "Auflösen".');
        }

        $db->execute("DELETE FROM alliance_members WHERE player_id = ?", [$pid]);
        $this->redirectWithSuccess($this->slug, 'Du hast die Allianz verlassen.');
    }

    // ─── KICK ───────────────────────────────────────────────────────────────────

    public function kick(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'members');
        }

        $targetId = (int)($params['id'] ?? 0);
        if ($targetId === $pid) {
            $this->redirectWithError($this->slug, 'Du kannst dich nicht selbst kicken.', 'members');
        }

        $target = $db->fetchOne(
            "SELECT am.role, p.player_name FROM alliance_members am
             JOIN players p ON p.id = am.player_id
             WHERE am.player_id = ? AND am.alliance_id = ?",
            [$targetId, $alliance['id']]
        );
        if (!$target) {
            $this->redirectWithError($this->slug, 'Mitglied nicht gefunden.', 'members');
        }
        if ($alliance['my_role'] === 'co_leader' && in_array($target['role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Co-Leader kann keine Co-Leader oder den Leader entfernen.', 'members');
        }

        $db->execute(
            "DELETE FROM alliance_members WHERE player_id = ? AND alliance_id = ?",
            [$targetId, $alliance['id']]
        );
        $this->redirectWithSuccess(
            $this->slug,
            htmlspecialchars($target['player_name']) . ' wurde aus der Allianz entfernt.',
            'members'
        );
    }

    // ─── ROLLE SETZEN ───────────────────────────────────────────────────────────

    public function setRole(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'members');
        }

        $targetId = (int)($params['id'] ?? 0);
        $newRole  = $_POST['role'] ?? '';

        if (!in_array($newRole, ['co_leader', 'fleet_admin', 'member'])) {
            $this->redirectWithError($this->slug, 'Ungültige Rolle.', 'members');
        }
        if ($alliance['my_role'] === 'co_leader' && $newRole === 'co_leader') {
            $this->redirectWithError($this->slug, 'Co-Leader darf keine weiteren Co-Leader ernennen.', 'members');
        }

        $target = $db->fetchOne(
            "SELECT am.role, p.player_name FROM alliance_members am
             JOIN players p ON p.id = am.player_id
             WHERE am.player_id = ? AND am.alliance_id = ?",
            [$targetId, $alliance['id']]
        );
        if (!$target || $target['role'] === 'founder') {
            $this->redirectWithError($this->slug, 'Member nicht gefunden oder Leader-Rolle unveränderbar.', 'members');
        }
        if ($alliance['my_role'] === 'co_leader' && $target['role'] === 'co_leader') {
            $this->redirectWithError($this->slug, 'Co-Leader kann Rolle anderer Co-Leader nicht ändern.', 'members');
        }

        $db->update('alliance_members', ['role' => $newRole], 'player_id = ? AND alliance_id = ?', [$targetId, $alliance['id']]);

        $roleLabels = ['co_leader' => 'Co-Leader', 'fleet_admin' => 'Fleet Commander', 'member' => 'Member'];
        $this->redirectWithSuccess(
            $this->slug,
            htmlspecialchars($target['player_name']) . ' ist jetzt ' . ($roleLabels[$newRole] ?? $newRole) . '.',
            'members'
        );
    }

    // ─── INFO BEARBEITEN ────────────────────────────────────────────────────────

    public function editInfo(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.');
        }

        $desc = mb_substr(trim($_POST['description'] ?? ''), 0, 1000);
        $db->update('alliances', ['description' => $desc ?: null], 'id = ?', [$alliance['id']]);

        $this->redirectWithSuccess($this->slug, 'Beschreibung gespeichert.');
    }

    // ─── BÜNDNIS VORSCHLAGEN ────────────────────────────────────────────────────

    public function proposeTreaty(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'diplomacy');
        }

        $targetId = (int)($params['id'] ?? 0);
        if ($targetId === $alliance['id']) {
            $this->redirectWithError($this->slug, 'Ungültige Ziel-Allianz.', 'diplomacy');
        }

        $target = $db->fetchOne("SELECT id, name FROM alliances WHERE id = ?", [$targetId]);
        if (!$target) {
            $this->redirectWithError($this->slug, 'Allianz nicht gefunden.', 'diplomacy');
        }

        $existing = $db->fetchValue(
            "SELECT id FROM alliance_diplomacy
             WHERE (alliance_id=? AND target_alliance_id=?) OR (alliance_id=? AND target_alliance_id=?)",
            [$alliance['id'], $targetId, $targetId, $alliance['id']]
        );
        if ($existing) {
            $this->redirectWithError($this->slug, 'Diplomatische Beziehung existiert bereits.', 'diplomacy');
        }

        $db->insert('alliance_diplomacy', [
            'alliance_id'        => $alliance['id'],
            'target_alliance_id' => $targetId,
            'type'               => 'treaty',
            'initiated_by'       => $pid,
            'accepted'           => 0,
        ]);

        $this->notifyLeaders(
            $db, $targetId,
            '⚖ Bündnisanfrage erhalten',
            "Allianz [{$alliance['tag']}] {$alliance['name']} schlägt euch ein Bündnis vor.\n"
            . "Ihr könnt die Anfrage in eurem Diplomatie-Tab annehmen oder ablehnen."
        );

        $this->redirectWithSuccess($this->slug, "Bündnisanfrage an [{$target['name']}] gesendet.", 'diplomacy');
    }

    // ─── BÜNDNIS ANNEHMEN ───────────────────────────────────────────────────────

    public function acceptTreaty(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'diplomacy');
        }

        $diplomacyId = (int)($params['id'] ?? 0);
        $row = $db->fetchOne(
            "SELECT * FROM alliance_diplomacy
             WHERE id=? AND target_alliance_id=? AND type='treaty' AND accepted=0",
            [$diplomacyId, $alliance['id']]
        );
        if (!$row) {
            $this->redirectWithError($this->slug, 'Bündnisanfrage nicht gefunden.', 'diplomacy');
        }

        $db->execute("UPDATE alliance_diplomacy SET accepted=1 WHERE id=?", [$diplomacyId]);

        $initiatorId = (int)$row['alliance_id'];
        $initiator   = $db->fetchOne("SELECT name, tag FROM alliances WHERE id=?", [$initiatorId]);

        $this->notifyAllMembers(
            $db, $alliance['id'],
            '⚖ Bündnis geschlossen',
            "Das Bündnis mit [{$initiator['tag']}] {$initiator['name']} ist jetzt aktiv."
        );
        $this->notifyAllMembers(
            $db, $initiatorId,
            '⚖ Bündnis geschlossen',
            "Allianz [{$alliance['tag']}] {$alliance['name']} hat euren Bündnisvorschlag angenommen. Das Bündnis ist jetzt aktiv."
        );

        $this->redirectWithSuccess($this->slug, 'Bündnis angenommen.', 'diplomacy');
    }

    // ─── KRIEG ERKLÄREN ─────────────────────────────────────────────────────────

    public function declareWar(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'diplomacy');
        }

        $targetId = (int)($params['id'] ?? 0);
        if ($targetId === $alliance['id']) {
            $this->redirectWithError($this->slug, 'Ungültige Ziel-Allianz.', 'diplomacy');
        }

        $target = $db->fetchOne("SELECT id, name, tag FROM alliances WHERE id = ?", [$targetId]);
        if (!$target) {
            $this->redirectWithError($this->slug, 'Allianz nicht gefunden.', 'diplomacy');
        }

        $existingWar = $db->fetchValue(
            "SELECT id FROM alliance_diplomacy WHERE type='war'
             AND ((alliance_id=? AND target_alliance_id=?) OR (alliance_id=? AND target_alliance_id=?))",
            [$alliance['id'], $targetId, $targetId, $alliance['id']]
        );
        if ($existingWar) {
            $this->redirectWithError($this->slug, 'Krieg besteht bereits.', 'diplomacy');
        }

        // Bestehende Bündnisse zwischen diesen Allianzen aufheben
        $db->execute(
            "DELETE FROM alliance_diplomacy WHERE type='treaty'
             AND ((alliance_id=? AND target_alliance_id=?) OR (alliance_id=? AND target_alliance_id=?))",
            [$alliance['id'], $targetId, $targetId, $alliance['id']]
        );

        $db->insert('alliance_diplomacy', [
            'alliance_id'        => $alliance['id'],
            'target_alliance_id' => $targetId,
            'type'               => 'war',
            'initiated_by'       => $pid,
            'accepted'           => 1,
        ]);

        $this->notifyAllMembers(
            $db, $alliance['id'],
            '⚔ Krieg erklärt',
            "Eure Allianz hat [{$target['tag']}] {$target['name']} den Krieg erklärt!"
        );
        $this->notifyAllMembers(
            $db, $targetId,
            '⚔ Kriegserklärung',
            "Allianz [{$alliance['tag']}] {$alliance['name']} hat euch den Krieg erklärt!"
        );

        $this->redirectWithSuccess($this->slug, "Krieg gegen [{$target['tag']}] {$target['name']} erklärt!", 'diplomacy');
    }

    // ─── DIPLOMATIE BEENDEN / FRIEDEN ANBIETEN ──────────────────────────────────

    public function endDiplomacy(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'diplomacy');
        }

        $diplomacyId = (int)($params['id'] ?? 0);
        $row = $db->fetchOne(
            "SELECT * FROM alliance_diplomacy
             WHERE id=? AND (alliance_id=? OR target_alliance_id=?)",
            [$diplomacyId, $alliance['id'], $alliance['id']]
        );
        if (!$row) {
            $this->redirectWithError($this->slug, 'Eintrag nicht gefunden.', 'diplomacy');
        }

        $otherId = ((int)$row['alliance_id'] === $alliance['id'])
            ? (int)$row['target_alliance_id']
            : (int)$row['alliance_id'];
        $other = $db->fetchOne("SELECT name, tag FROM alliances WHERE id=?", [$otherId]);

        if ($row['type'] === 'treaty') {
            $db->execute("DELETE FROM alliance_diplomacy WHERE id=?", [$diplomacyId]);
            $this->notifyAllMembers($db, $alliance['id'], '⚖ Bündnis aufgehoben',
                "Das Bündnis mit [{$other['tag']}] {$other['name']} wurde beendet.");
            $this->notifyAllMembers($db, $otherId, '⚖ Bündnis aufgehoben',
                "Allianz [{$alliance['tag']}] {$alliance['name']} hat das Bündnis beendet.");
            $this->redirectWithSuccess($this->slug, "Bündnis mit [{$other['tag']}] {$other['name']} beendet.", 'diplomacy');
        }

        // Krieg: Friedensprozess
        $peaceBy = $row['peace_requested_by'] ? (int)$row['peace_requested_by'] : null;

        if ($peaceBy === $alliance['id']) {
            $this->redirectWithError($this->slug, 'Ihr habt bereits Frieden angeboten – wartet auf die Antwort.', 'diplomacy');
        }

        if ($peaceBy === $otherId) {
            // Andere Seite hatte Frieden angeboten → jetzt annehmen
            $db->execute("DELETE FROM alliance_diplomacy WHERE id=?", [$diplomacyId]);
            $this->notifyAllMembers($db, $alliance['id'], '🕊 Frieden',
                "Der Krieg mit [{$other['tag']}] {$other['name']} ist beendet. Ihr habt das Friedensangebot angenommen.");
            $this->notifyAllMembers($db, $otherId, '🕊 Frieden',
                "Der Krieg mit [{$alliance['tag']}] {$alliance['name']} ist beendet. Euer Friedensangebot wurde angenommen.");
            $this->redirectWithSuccess($this->slug, "Frieden mit [{$other['tag']}] {$other['name']} geschlossen.", 'diplomacy');
        }

        // Frieden anbieten
        $db->execute("UPDATE alliance_diplomacy SET peace_requested_by=? WHERE id=?", [$alliance['id'], $diplomacyId]);
        $this->notifyLeaders($db, $otherId,
            '🕊 Friedensangebot',
            "Allianz [{$alliance['tag']}] {$alliance['name']} bietet euch Frieden an.\n"
            . "Ihr könnt das Angebot im Diplomatie-Tab annehmen oder ablehnen.");
        $this->redirectWithSuccess($this->slug, "Friedensangebot an [{$other['tag']}] {$other['name']} gesendet.", 'diplomacy');
    }

    // ─── FRIEDEN ABLEHNEN ───────────────────────────────────────────────────────

    public function rejectPeace(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || !in_array($alliance['my_role'], ['founder', 'co_leader'])) {
            $this->redirectWithError($this->slug, 'Keine Berechtigung.', 'diplomacy');
        }

        $diplomacyId = (int)($params['id'] ?? 0);
        $row = $db->fetchOne(
            "SELECT * FROM alliance_diplomacy
             WHERE id=? AND type='war' AND (alliance_id=? OR target_alliance_id=?)",
            [$diplomacyId, $alliance['id'], $alliance['id']]
        );
        $peaceBy = $row ? ($row['peace_requested_by'] ? (int)$row['peace_requested_by'] : null) : null;
        if (!$row || $peaceBy === null || $peaceBy === $alliance['id']) {
            $this->redirectWithError($this->slug, 'Kein eingehendes Friedensangebot gefunden.', 'diplomacy');
        }

        $db->execute("UPDATE alliance_diplomacy SET peace_requested_by=NULL WHERE id=?", [$diplomacyId]);

        $otherId = ((int)$row['alliance_id'] === $alliance['id'])
            ? (int)$row['target_alliance_id']
            : (int)$row['alliance_id'];
        $other = $db->fetchOne("SELECT name, tag FROM alliances WHERE id=?", [$otherId]);

        $this->notifyLeaders($db, $otherId,
            '🕊 Friedensangebot abgelehnt',
            "Allianz [{$alliance['tag']}] {$alliance['name']} hat euer Friedensangebot abgelehnt.");
        $this->redirectWithSuccess($this->slug, "Friedensangebot von [{$other['tag']}] {$other['name']} abgelehnt.", 'diplomacy');
    }

    // ─── AUFLÖSEN ───────────────────────────────────────────────────────────────

    public function dissolve(array $params): void
    {
        if (!$this->init($params['slug'])) return;
        $db  = Database::server($this->slug);
        $pid = $this->player['id'];

        $alliance = $this->myAlliance($db, $pid);
        if (!$alliance || $alliance['my_role'] !== 'founder') {
            $this->redirectWithError($this->slug, 'Nur der Leader kann die Allianz auflösen.');
        }

        $confirm = $_POST['confirm'] ?? '';
        if ($confirm !== $alliance['name']) {
            $this->redirectWithError($this->slug, 'Bestätigung fehlgeschlagen. Bitte den genauen Namen eingeben.');
        }

        $tag  = $alliance['tag'];
        $name = $alliance['name'];
        $aid  = (int)$alliance['id'];

        // Diplomatie-Partner ermitteln (vor dem Löschen), um sie zu benachrichtigen
        $diploPartners = $db->fetchAll(
            "SELECT ad.type,
                    CASE WHEN ad.alliance_id=? THEN ad.target_alliance_id ELSE ad.alliance_id END AS other_id
             FROM alliance_diplomacy ad
             WHERE ad.alliance_id=? OR ad.target_alliance_id=?",
            [$aid, $aid, $aid]
        );

        // Mitglieder über Auflösung informieren (außer dem Leader selbst)
        $this->notifyAllMembers(
            $db, $aid,
            '◈ Allianz aufgelöst',
            "Die Allianz [{$tag}] {$name} wurde vom Leader aufgelöst.",
            $pid
        );

        $db->beginTransaction();
        try {
            $db->execute("DELETE FROM alliance_diplomacy WHERE alliance_id=? OR target_alliance_id=?", [$aid, $aid]);
            $db->execute("DELETE FROM alliance_requests  WHERE alliance_id=?", [$aid]);
            $db->execute("DELETE FROM alliance_members   WHERE alliance_id=?", [$aid]);
            $db->execute("DELETE FROM alliances          WHERE id=?",          [$aid]);
            $db->commit();
        } catch (\Throwable) {
            $db->rollback();
            $this->redirectWithError($this->slug, 'Fehler beim Auflösen der Allianz.');
        }

        // Diplomatie-Partner informieren
        foreach ($diploPartners as $row) {
            $subject = $row['type'] === 'war' ? '⚔ Krieg beendet' : '⚖ Bündnis aufgelöst';
            $body    = $row['type'] === 'war'
                ? "Die gegnerische Allianz [{$tag}] {$name} wurde aufgelöst. Der Krieg ist damit beendet."
                : "Die verbündete Allianz [{$tag}] {$name} wurde aufgelöst. Das Bündnis ist damit beendet.";
            $this->notifyAllMembers($db, (int)$row['other_id'], $subject, $body);
        }

        $this->redirectWithSuccess($this->slug, "Allianz [{$tag}] {$name} wurde aufgelöst.");
    }
}
