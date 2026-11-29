<?php

namespace DieEwigen\Core;

/**
 * ActionLog – Protokollierung supporter-relevanter Ereignisse.
 *
 * Account-Ereignisse (Login, Logout) gehen in die Portal-DB (`account_log`).
 * Spieler-Ereignisse (Hyperfunk, Flotten, Optionen) gehen in die jeweilige
 * Server-DB (`action_log`).
 *
 * Schreibt nie Exceptions an den Aufrufer durch – ein fehlendes Protokoll
 * darf den Spielablauf nicht stören. Die Tabellen werden über
 * `install/portal_schema.sql` (account_log) bzw. `install/server_schema.sql`
 * (action_log) angelegt.
 */
class ActionLog
{
    /** Account-Ereignis (Portal-DB). */
    public static function account(string $action, int $accountId, array $details = []): void
    {
        try {
            Database::portal()->insert('account_log', [
                'account_id' => $accountId,
                'action'     => $action,
                'details'    => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => self::clientIp(),
                'user_agent' => self::clientUserAgent(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Tabelle ggf. noch nicht migriert – stillschweigend ignorieren
        }
    }

    /** Spieler-Ereignis (Server-DB anhand des Slugs). */
    public static function player(string $serverSlug, int $playerId, string $action, array $details = []): void
    {
        try {
            Database::server($serverSlug)->insert('action_log', [
                'player_id'  => $playerId,
                'action'     => $action,
                'details'    => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip_address' => self::clientIp(),
                'user_agent' => self::clientUserAgent(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Tabelle ggf. noch nicht migriert – stillschweigend ignorieren
        }
    }

    private static function clientIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        return $ip ? substr($ip, 0, 45) : null;
    }

    private static function clientUserAgent(): ?string
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;
        return $ua ? substr($ua, 0, 255) : null;
    }
}
