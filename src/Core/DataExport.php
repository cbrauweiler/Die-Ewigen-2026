<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * DataExport – Datenauszug (Art. 15/20 DSGVO) für „Mein Konto“.
 *
 * Sammelt alle zum Account gespeicherten Daten aus der Portal-DB und aus jeder
 * Server-DB, auf der der Account spielt, als JSON. Geheimnisse (Passwort-Hash,
 * TOTP-Schlüssel, Wiederherstellungscodes, Session-Inhalte, Tokens) werden nicht
 * ausgegeben, nur ob sie existieren.
 *
 * Neue Tabellen mit personenbezogenen Daten bitte hier ergänzen (SERVER_TABLES).
 */
final class DataExport
{
    /** Server-Tabelle => Spalte(n), über die sie dem Spieler gehört. */
    private const SERVER_TABLES = [
        'systems'           => ['player_id'],
        'resources'         => ['player_id'],
        'collectors'        => ['player_id'],
        'converters'        => ['player_id'],
        'buildings'         => ['player_id'],
        'research'          => ['player_id'],
        'build_queue'       => ['player_id'],
        'ships'             => ['player_id'],
        'defenses'          => ['player_id'],
        'fleets'            => ['player_id'],
        'fleet_xp'          => ['player_id'],
        'player_notes'      => ['owner_id'],   // nur eigene Notizen (Notizen anderer über dich sind deren private Daten)
        'messages'          => ['player_id'],
        'hyperfunk'         => ['sender_id', 'receiver_id'],
        'chat_messages'     => ['player_id'],
        'alliance_members'  => ['player_id'],
        'alliance_requests' => ['player_id'],
        'intel_probes'      => ['player_id'],
        'intel_agents'      => ['player_id'],
        'intel_reports'     => ['owner_id'],
        'intel_missions'    => ['attacker_id'],
        'trade_offers'      => ['player_id'],
        'player_missions'   => ['player_id'],
        'player_progress'   => ['player_id'],
        'player_stats'      => ['player_id'],
        'player_activity'   => ['player_id'],
        'bot_checks'        => ['player_id'],
        'bot_metrics'       => ['player_id'],
        'sector_votes'      => ['voter_player_id'],
        'action_log'        => ['player_id'],
    ];

    public static function build(int $accountId): array
    {
        $portal = Database::portal();
        $acc = $portal->fetchOne("SELECT * FROM accounts WHERE id = ?", [$accountId]) ?? [];
        $account = $acc;
        unset($account['password_hash'], $account['totp_secret'], $account['totp_recovery'], $account['totp_last_step']);
        $account['zwei_faktor_aktiv']          = !empty($acc['totp_enabled']);
        $account['wiederherstellungscodes_offen'] = count(json_decode((string)($acc['totp_recovery'] ?? ''), true) ?: []);

        $out = [
            'hinweis' => 'Datenauszug deines Accounts bei Die Ewigen. Nicht enthalten sind aus Sicherheitsgründen: '
                       . 'Passwort-Hash, Schlüssel der Authenticator-App, Wiederherstellungscodes, Sitzungsinhalte und Einmal-Links. '
                       . 'Kampfberichte sind ohne Detaildaten aufgeführt (vollständig im Spiel abrufbar).',
            'erstellt_am' => date('c'),
            'account'     => $account,
            'portal'      => [
                'sitzungen'          => self::q($portal, "SELECT ip_address, user_agent, created_at, updated_at, expires_at FROM sessions WHERE account_id = ?", [$accountId]),
                'protokoll'          => self::q($portal, "SELECT action, details, ip_address, user_agent, created_at FROM account_log WHERE account_id = ? ORDER BY id", [$accountId]),
                'servermitgliedschaften' => self::q($portal, "SELECT s.name AS server, s.slug, sm.joined_at, sm.next_player_name, sm.next_race FROM server_members sm JOIN servers s ON s.id = sm.server_id WHERE sm.account_id = ?", [$accountId]),
                'rollen'             => self::q($portal, "SELECT role, server_id, granted_at FROM admin_roles WHERE account_id = ?", [$accountId]),
                'sanktionen'         => self::q($portal, "SELECT server_id, type, reason, starts_at, ends_at, lifted_at, created_at FROM sanctions WHERE account_id = ?", [$accountId]),
                'passkeys'           => self::q($portal, "SELECT name, created_at, last_used_at FROM passkeys WHERE account_id = ?", [$accountId]),
                'push_geraete'       => self::q($portal, "SELECT user_agent, created_at, last_used_at, last_error FROM push_subscriptions WHERE account_id = ?", [$accountId]),
                'ruhmeshalle'        => self::q($portal, "SELECT rh.server_name, rh.round_no, rh.ended_at, rr.player_name, rr.race, rr.rank_no, rr.points, rr.collectors, rr.alliance_tag, rr.is_winner FROM round_results rr JOIN round_history rh ON rh.id = rr.round_id WHERE rr.account_id = ? ORDER BY rh.ended_at", [$accountId]),
                'angriffswarnungen'  => self::q($portal, "SELECT title, body, created_at, sent_at, result FROM notify_queue WHERE account_id = ? ORDER BY id", [$accountId]),
                'globaler_chat'      => self::q($portal, "SELECT server_tag, player_name, message, created_at, deleted_at FROM chat_global WHERE account_id = ? ORDER BY id", [$accountId]),
                'ignoriert'          => self::q($portal, "SELECT ignored_name, created_at FROM chat_ignore WHERE account_id = ?", [$accountId]),
                'e_mails'            => self::q($portal, "SELECT subject, created_at, sent_at FROM mail_queue WHERE account_id = ? ORDER BY id", [$accountId]),
                'feedback'           => self::q($portal, "SELECT type, subject, message, page, user_agent, status, reply, replied_at, created_at FROM feedback WHERE account_id = ? ORDER BY id", [$accountId]),
                'umfrage_stimmen'    => self::q($portal, "SELECT p.question, JSON_UNQUOTE(JSON_EXTRACT(p.options, CONCAT('$[', v.option_idx, ']'))) AS antwort, v.created_at FROM poll_votes v JOIN polls p ON p.id = v.poll_id WHERE v.account_id = ? ORDER BY v.created_at", [$accountId]),
            ],
            'server' => [],
        ];

        $servers = $portal->fetchAll(
            "SELECT s.id, s.name, s.slug, s.db_name FROM server_members sm JOIN servers s ON s.id = sm.server_id WHERE sm.account_id = ?",
            [$accountId]
        );
        foreach ($servers as $srv) {
            try {
                $db = Database::named($srv['db_name']);
                $player = $db->fetchOne("SELECT * FROM players WHERE account_id = ?", [$accountId]);
            } catch (\Throwable) {
                continue;
            }
            if (!$player) continue;
            $pid = (int)$player['id'];
            $data = ['spieler' => $player];
            foreach (self::SERVER_TABLES as $table => $cols) {
                $where = implode(' OR ', array_map(fn($c) => "`$c` = ?", $cols));
                $rows = self::q($db, "SELECT * FROM `$table` WHERE $where ORDER BY 1", array_fill(0, count($cols), $pid));
                if ($rows) $data[$table] = $rows;
            }
            $data['kampfberichte'] = self::q($db,
                "SELECT id, attacker_id, defender_id, winner, happened_at FROM battle_reports WHERE attacker_id = ? OR defender_id = ? ORDER BY id",
                [$pid, $pid]);
            $out['server'][$srv['slug']] = ['name' => $srv['name']] + $data;
        }
        return $out;
    }

    /** Abfrage, die bei fehlender Tabelle/Spalte leer bleibt; JSON-Spalten werden dekodiert. */
    private static function q(Database $db, string $sql, array $params): array
    {
        try {
            $rows = $db->fetchAll($sql, $params);
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows as &$r) {
            foreach ($r as $k => $v) {
                if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
                    $j = json_decode($v, true);
                    if ($j !== null) $r[$k] = $j;
                }
            }
        }
        return $rows;
    }
}
