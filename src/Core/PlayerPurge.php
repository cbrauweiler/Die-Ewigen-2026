<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Spieler endgültig von einem Server entfernen.
 *
 * Gemeinsam genutzt vom WT-Cron (Löschmodus Stufe 2) und von der Account-Löschung
 * im Portal. Fehlende Tabellen (ältere Server) werden übersprungen.
 */
final class PlayerPurge
{
    /** Tabellen mit Spalte player_id, die komplett geleert werden. */
    private const PLAYER_TABLES = [
        'systems', 'fleets', 'ships', 'defenses', 'buildings', 'research',
        'collectors', 'resources', 'messages', 'erhabener', 'intel_agents',
        'intel_probes', 'intel_reports', 'build_queue', 'converters',
        'alliance_members', 'alliance_requests', 'trade_offers',
        'trade_ship_deliveries', 'player_missions', 'player_progress', 'npc_profiles',
        'player_stats', 'player_activity', 'bot_checks', 'bot_metrics', 'fleet_xp',
    ];

    /** Tabellen, in denen der Spieler auf einer von zwei Seiten stehen kann. */
    private const PAIR_TABLES = [
        'intel_probe_history' => ['owner_id', 'target_id'],
        'intel_target_status' => ['owner_id', 'target_id'],
        'player_notes'        => ['owner_id', 'target_id'],
        'intel_sabotage'      => ['attacker_id', 'target_id'],
        'intel_missions'      => ['attacker_id', 'target_id'],
        'hyperfunk'           => ['sender_id', 'receiver_id'],
        'battle_reports'      => ['attacker_id', 'defender_id'],
        'sector_votes'        => ['voter_player_id', 'candidate_player_id'],
    ];

    public static function purge(Database $db, int $pid): void
    {
        $try = static function (callable $f): void { try { $f(); } catch (\Throwable) {} };

        // Sektorzähler
        $secId = $db->fetchValue("SELECT sector_id FROM systems WHERE player_id = ?", [$pid]);
        if ($secId) {
            $db->execute("UPDATE sectors SET player_count = IF(player_count > 0, player_count - 1, 0) WHERE id = ?", [(int)$secId]);
        }
        // Sektorkommandant freigeben
        $try(fn() => $db->execute(
            "UPDATE sectors SET commander_id = NULL WHERE commander_id = ?", [$pid]
        ));
        $try(fn() => $db->execute(
            "UPDATE sectors SET base_commander_id = NULL WHERE base_commander_id = ?", [$pid]
        ));
        // Fremde Flotten, die auf den Spieler zufliegen oder ihn verteidigen, kehren um
        $try(fn() => $db->execute(
            "UPDATE fleets SET status='returning', mission='return', target_player_id=NULL,
                    arrives_in_ticks=GREATEST(1, COALESCE(ticks_total, 1) - COALESCE(arrives_in_ticks, 0))
             WHERE target_player_id = ? AND player_id <> ? AND status IN ('outbound','defending')",
            [$pid, $pid]
        ));
        // Allianz: als Leader → an das nächste Mitglied übergeben, sonst auflösen
        $try(function () use ($db, $pid): void {
            foreach ($db->fetchAll("SELECT id FROM alliances WHERE founder_id = ?", [$pid]) as $a) {
                $aid  = (int)$a['id'];
                $next = $db->fetchOne(
                    "SELECT player_id FROM alliance_members WHERE alliance_id = ? AND player_id <> ?
                     ORDER BY FIELD(role,'co_leader','fleet_admin','member'), joined_at, player_id LIMIT 1",
                    [$aid, $pid]
                );
                if ($next) {
                    $db->execute("UPDATE alliances SET founder_id = ? WHERE id = ?", [(int)$next['player_id'], $aid]);
                    $db->execute("UPDATE alliance_members SET role = 'founder' WHERE alliance_id = ? AND player_id = ?",
                        [$aid, (int)$next['player_id']]);
                } else {
                    foreach (['alliance_requests', 'alliance_members', 'alliance_projects', 'alliance_history'] as $t) {
                        try { $db->execute("DELETE FROM {$t} WHERE alliance_id = ?", [$aid]); } catch (\Throwable) {}
                    }
                    try { $db->execute("DELETE FROM alliance_diplomacy WHERE alliance_id = ? OR target_alliance_id = ?", [$aid, $aid]); } catch (\Throwable) {}
                    $db->execute("DELETE FROM alliances WHERE id = ?", [$aid]);
                }
            }
        });

        foreach (self::PLAYER_TABLES as $t) {
            $try(fn() => $db->execute("DELETE FROM {$t} WHERE player_id = ?", [$pid]));
        }
        foreach (self::PAIR_TABLES as $t => [$c1, $c2]) {
            $try(fn() => $db->execute("DELETE FROM {$t} WHERE {$c1} = ? OR {$c2} = ?", [$pid, $pid]));
        }

        $db->execute("DELETE FROM players WHERE id = ?", [$pid]);
    }
}
