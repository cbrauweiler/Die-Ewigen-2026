<?php

namespace DieEwigen\Core;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * DbSessionHandler – Session-Storage in der Portal-DB (Tabelle `sessions`).
 *
 * Vorteile gegenüber dem PHP-Default (Files in /tmp):
 *   - Lebensdauer wird über `expires_at` gesteuert (sliding), nicht über
 *     PHP's `session.gc_maxlifetime` (Default 1440s → Logout nach 24 min).
 *   - Unabhängig von shared /tmp-GC fremder Hosting-Mandanten.
 *   - Audit-Trail (account_id, ip_address, user_agent, updated_at)
 *     direkt im selben Datensatz.
 *
 * Schreibt zusätzlich Metadaten aus $_SESSION und $_SERVER mit, damit der
 * Admin-Bereich aktive Sessions auflisten/terminieren kann.
 */
class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(
        private Database $db,
        private int      $lifetime
    ) {}

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $row = $this->db->fetchOne(
            "SELECT payload FROM sessions WHERE id = ? AND expires_at > NOW()",
            [$id]
        );
        return $row['payload'] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $accountId = isset($_SESSION['account_id']) ? (int)$_SESSION['account_id'] : null;
        $now       = date('Y-m-d H:i:s');
        $expires   = date('Y-m-d H:i:s', time() + $this->lifetime);
        $ip        = substr($_SERVER['REMOTE_ADDR']     ?? '', 0, 45) ?: null;
        $ua        = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255) ?: null;

        $this->db->execute(
            "INSERT INTO sessions (id, account_id, ip_address, user_agent, payload, created_at, updated_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                account_id = VALUES(account_id),
                ip_address = VALUES(ip_address),
                user_agent = VALUES(user_agent),
                payload    = VALUES(payload),
                updated_at = VALUES(updated_at),
                expires_at = VALUES(expires_at)",
            [$id, $accountId, $ip, $ua, $data, $now, $now, $expires]
        );
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->db->execute("DELETE FROM sessions WHERE id = ?", [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        // expires_at ist autoritativ; $max_lifetime ignorieren wir bewusst.
        return $this->db->execute("DELETE FROM sessions WHERE expires_at <= NOW()");
    }

    /** Sliding-Session: bei jedem Request expires_at neu setzen. */
    public function updateTimestamp(string $id, string $data): bool
    {
        $expires = date('Y-m-d H:i:s', time() + $this->lifetime);
        $this->db->execute(
            "UPDATE sessions SET expires_at = ?, updated_at = NOW() WHERE id = ?",
            [$expires, $id]
        );
        return true;
    }

    /** Nur erlauben, was wir wirklich kennen (PHP use_strict_mode). */
    public function validateId(string $id): bool
    {
        $row = $this->db->fetchOne(
            "SELECT 1 AS ok FROM sessions WHERE id = ? AND expires_at > NOW()",
            [$id]
        );
        return $row !== null;
    }
}
