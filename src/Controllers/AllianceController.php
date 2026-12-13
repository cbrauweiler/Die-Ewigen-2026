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

        $validTabs = ['overview', 'members', 'requests', 'diplomacy', 'fleets', 'projects', 'treasury', 'history', 'join'];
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
            $slots = [];
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                foreach ($db->fetchAll(
                    "SELECT player_id, slot_number, status, mission, ships_json, arrives_in_ticks, defend_ticks_remaining
                     FROM fleets WHERE player_id IN ({$ph})", $ids
                ) as $f) {
                    $slots[(int)$f['player_id']][(int)$f['slot_number']] = $f;
                }
            }
            $fleetTotals = ['attack' => 0, 'defend' => 0, 'return' => 0, 'mission' => 0, 'home' => 0, 'all' => 0];
            $fleetRows   = [];
            foreach ($members as $m) {
                $pid2 = (int)$m['id'];
                $row  = ['member' => $m, 'cells' => [], 'total' => 0];
                for ($slot = 0; $slot <= 3; $slot++) {
                    $f    = $slots[$pid2][$slot] ?? null;
                    $size = $f ? array_sum(array_map('intval', json_decode($f['ships_json'] ?? '{}', true) ?: [])) : 0;
                    $state = 'home'; $time = null;
                    if ($f && $slot > 0) {
                        if ($f['status'] === 'returning' || $f['mission'] === 'return') { $state = 'return'; $time = $f['arrives_in_ticks']; }
                        elseif ($f['status'] === 'defending') { $state = 'defend'; $time = $f['defend_ticks_remaining']; }
                        elseif ($f['status'] === 'mission') { $state = 'mission'; $time = $f['arrives_in_ticks']; }
                        elseif ($f['status'] === 'outbound') { $state = $f['mission'] === 'defend' ? 'defend' : 'attack'; $time = $f['arrives_in_ticks']; }
                    }
                    $row['cells'][$slot] = ['size' => $size, 'state' => $state, 'time' => $time];
                    $row['total'] += $size;
                    $fleetTotals[$state] += $size;
                }
                $fleetTotals['all'] += $row['total'];
                $fleetRows[] = $row;
            }
        }

        // Allianzprojekte, Kasse, Aufgabe, Geschenk, Chronik (Core\AllianceProjects)
        $apOn = $alliance && \DieEwigen\Core\AllianceProjects::enabled($this->serverCfg);
        if (!$apOn && in_array($tab, ['projects', 'treasury', 'history'], true)) $tab = 'overview';
        $apLevels = []; $apJob = null; $apGift = null; $apTreasury = []; $apHistory = []; $apRes = [];
        if ($apOn) {
            $AP = \DieEwigen\Core\AllianceProjects::class;
            $apLevels = $AP::levels($db, (int)$alliance['id']);
            if ($tab === 'overview') {
                if (isset($AP::JOBS[$alliance['job_type'] ?? ''])) {
                    $apJob = $AP::JOBS[$alliance['job_type']] + [
                        'type' => $alliance['job_type'], 'goal' => (int)$alliance['job_goal'],
                        'progress' => $AP::jobProgress($db, $alliance), 'left' => (int)$alliance['job_wt_left'],
                    ];
                }
                $tier = $AP::giftTier((int)$alliance['relevance']);
                $apGift = ['tier' => $tier, 'content' => $AP::giftContent($tier),
                           'available' => $AP::giftAvailable($this->player)];
            } elseif ($tab === 'treasury') {
                $apTreasury = $db->fetchAll(
                    "SELECT am.player_id, am.tronic_paid, am.role, p.player_name
                     FROM alliance_members am JOIN players p ON p.id = am.player_id
                     WHERE am.alliance_id = ? ORDER BY am.tronic_paid DESC, p.player_name", [$alliance['id']]);
                $apRes = $db->fetchOne("SELECT tronic FROM resources WHERE player_id = ?", [$pid]) ?: ['tronic' => 0];
            } elseif ($tab === 'projects') {
                $apRes = $db->fetchOne("SELECT multiplex, dyharra, iradium, eternium FROM resources WHERE player_id = ?", [$pid]) ?: [];
            } elseif ($tab === 'history') {
                $apHistory = $AP::historyList($db, (int)$alliance['id'], 200);
            }
        }

        $this->render('alliance', get_defined_vars());
    }

    // ─── ALLIANZPROJEKTE / KASSE / GESCHENK ─────────────────────────────────────

    /** Gemeinsamer Einstieg: init, CSRF, Allianz, Schalter. Gibt [db, allianz] zurück. */
    private function apStart(array $params, string $tab, bool $leaders = false): array
    {
        if (!$this->init($params['slug'])) exit;
        \DieEwigen\Core\Csrf::verifyOrFail();
        $db = Database::server($this->slug);
        $alliance = $this->myAlliance($db, (int)$this->player['id']);
        if (!$alliance) $this->redirectWithError($this->slug, 'Du bist in keiner Allianz.');
        if (!\DieEwigen\Core\AllianceProjects::enabled($this->serverCfg)) $this->redirectWithError($this->slug, 'Allianzprojekte sind auf diesem Server abgeschaltet.');
        if ($leaders && !in_array($alliance['my_role'], ['founder', 'co_leader'], true)) $this->redirectWithError($this->slug, 'Keine Berechtigung.', $tab);
        return [$db, $alliance];
    }

    public function deposit(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'treasury');
        $amount = (int)($_POST['amount'] ?? 0);
        $r = \DieEwigen\Core\AllianceProjects::deposit($db, (int)$this->player['id'], (int)$a['id'], $amount);
        if (!$r['ok']) $this->redirectWithError($this->slug, $r['error'], 'treasury');
        $this->redirectWithSuccess($this->slug, number_format($amount, 0, ',', '.') . ' Tronic eingezahlt.', 'treasury');
    }

    public function treasuryGoal(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'treasury', true);
        $goal = max(0, min(99999999, (int)($_POST['goal'] ?? 0)));
        $db->execute("UPDATE alliances SET tronic_goal = ? WHERE id = ?", [$goal, $a['id']]);
        $this->redirectWithSuccess($this->slug, 'Zahlungsziel gespeichert.', 'treasury');
    }

    public function treasuryRemind(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'treasury', true);
        $target = $db->fetchOne(
            "SELECT am.tronic_paid, p.player_name FROM alliance_members am JOIN players p ON p.id = am.player_id
             WHERE am.player_id = ? AND am.alliance_id = ?", [(int)($params['id'] ?? 0), $a['id']]);
        if (!$target) $this->redirectWithError($this->slug, 'Mitglied nicht gefunden.', 'treasury');
        $goal = (int)$a['tronic_goal'];
        if ((int)$target['tronic_paid'] >= $goal) $this->redirectWithError($this->slug, 'Dieses Mitglied hat das Zahlungsziel erreicht.', 'treasury');
        $this->notifyPlayer($db, (int)$params['id'], '💰 Mahnung der Allianzkasse',
            "{$this->player['player_name']} erinnert dich an das Zahlungsziel der Allianz [{$a['tag']}]: "
            . number_format($goal, 0, ',', '.') . " Tronic je Mitglied, eingezahlt hast du "
            . number_format((int)$target['tronic_paid'], 0, ',', '.') . ".");
        $this->redirectWithSuccess($this->slug, "{$target['player_name']} wurde gemahnt.", 'treasury');
    }

    public function buildProject(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'projects', true);
        $r = \DieEwigen\Core\AllianceProjects::build($db, (int)$a['id'], (string)($params['key'] ?? ''), (string)$this->player['player_name']);
        if (!$r['ok']) $this->redirectWithError($this->slug, $r['error'], 'projects');
        $name = \DieEwigen\Core\AllianceProjects::PROJECTS[$params['key']]['name'];
        $this->redirectWithSuccess($this->slug, "{$name} auf Stufe {$r['level']} ausgebaut.", 'projects');
    }

    public function convert(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'projects');
        $r = \DieEwigen\Core\AllianceProjects::convert($db, (int)$this->player['id'], (int)$a['id'],
            (string)($_POST['src'] ?? ''), (string)($_POST['tgt'] ?? ''), (int)($_POST['pay'] ?? 0));
        if (!$r['ok']) $this->redirectWithError($this->slug, $r['error'], 'projects');
        $N = \DieEwigen\Core\AllianceProjects::RES_NAMES;
        $this->redirectWithSuccess($this->slug, 'Umgewandelt: ' . number_format($r['pay'], 0, ',', '.') . ' ' . $N[$_POST['src']]
            . ' → ' . number_format($r['get'], 0, ',', '.') . ' ' . $N[$_POST['tgt']] . " (Verlust {$r['loss']} %).", 'projects');
    }

    public function claimGift(array $params): void
    {
        [$db, $a] = $this->apStart($params, 'overview');
        $r = \DieEwigen\Core\AllianceProjects::claimGift($db, (int)$this->player['id'], (int)$a['id']);
        if (!$r['ok']) $this->redirectWithError($this->slug, $r['error']);
        $this->redirectWithSuccess($this->slug, "Allianzgeschenk erhalten: {$r['tronic']} Tronic, {$r['war_artifacts']} Kriegsartefakt, "
            . number_format($r['defense_xp'], 0, ',', '.') . " Turmerfahrung, {$r['artifacts']} Allianzartefakt(e) für die Allianz.");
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

        \DieEwigen\Core\AllianceProjects::history($db, (int)$aid, 'member', "{$this->player['player_name']} gründet die Allianz.");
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
            $newName = (string)$db->fetchValue("SELECT player_name FROM players WHERE id = ?", [(int)$request['player_id']]);
            \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'member', "{$newName} tritt der Allianz bei.");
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
        \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'member', "{$this->player['player_name']} verlässt die Allianz.");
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
        \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'member', "{$target['player_name']} wird von {$this->player['player_name']} entfernt.");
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

        \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'diplomacy', "Bündnis mit [{$initiator['tag']}] {$initiator['name']} geschlossen.");
        \DieEwigen\Core\AllianceProjects::history($db, $initiatorId, 'diplomacy', "Bündnis mit [{$alliance['tag']}] {$alliance['name']} geschlossen.");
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

        \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'diplomacy', "Krieg gegen [{$target['tag']}] {$target['name']} erklärt.");
        \DieEwigen\Core\AllianceProjects::history($db, $targetId, 'diplomacy', "[{$alliance['tag']}] {$alliance['name']} erklärt uns den Krieg.");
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
            \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'diplomacy', "Bündnis mit [{$other['tag']}] {$other['name']} beendet.");
            \DieEwigen\Core\AllianceProjects::history($db, $otherId, 'diplomacy', "[{$alliance['tag']}] {$alliance['name']} beendet das Bündnis.");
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
            \DieEwigen\Core\AllianceProjects::history($db, (int)$alliance['id'], 'diplomacy', "Frieden mit [{$other['tag']}] {$other['name']} geschlossen.");
            \DieEwigen\Core\AllianceProjects::history($db, $otherId, 'diplomacy', "Frieden mit [{$alliance['tag']}] {$alliance['name']} geschlossen.");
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
            try {
                $db->execute("DELETE FROM alliance_projects WHERE alliance_id=?", [$aid]);
                $db->execute("DELETE FROM alliance_history  WHERE alliance_id=?", [$aid]);
            } catch (\Throwable) {}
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
