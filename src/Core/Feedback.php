<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Feedback-Formular (Bug-Report, Feature-Wunsch, Sonstiges) – Portal-DB `feedback`.
 *
 * Spieler: /feedback (Formular + eigene Meldungen mit Status und Antwort), aus dem Portal
 * (Benutzermenü) und aus dem Spielmenü (dann mit Server + Seite vorbelegt).
 * Admin:   /admin/feedback – Super-Admins sehen alles, Server-Admins die Meldungen ihrer
 * Server. Status setzen und antworten; die Antwort sieht der Spieler unter /feedback.
 * Löschen des Accounts entfernt seine Meldungen (FOREIGN KEY … ON DELETE CASCADE).
 */
final class Feedback
{
    public const TYPES = [
        'bug'     => ['🐞', 'Bug-Report'],
        'feature' => ['💡', 'Feature-Wunsch'],
        'other'   => ['💬', 'Sonstiges'],
    ];
    public const STATUS = [
        'new'      => 'Neu',
        'open'     => 'In Bearbeitung',
        'done'     => 'Erledigt',
        'declined' => 'Abgelehnt',
    ];
    public const MAX_SUBJECT = 120;
    public const MAX_TEXT    = 4000;
    public const PER_HOUR    = 5;

    private static bool $ready = false;

    public static function ensureTable(Database $portal): void
    {
        if (self::$ready) return;
        $portal->execute("CREATE TABLE IF NOT EXISTS `feedback` (
            `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `account_id` INT UNSIGNED NOT NULL,
            `server_id`  INT UNSIGNED NULL,
            `type`       VARCHAR(10)  NOT NULL DEFAULT 'bug',
            `subject`    VARCHAR(120) NOT NULL,
            `message`    TEXT         NOT NULL,
            `page`       VARCHAR(255) NULL,
            `user_agent` VARCHAR(255) NULL,
            `status`     VARCHAR(10)  NOT NULL DEFAULT 'new',
            `reply`      TEXT         NULL,
            `replied_by` INT UNSIGNED NULL,
            `replied_at` DATETIME     NULL,
            `created_at` DATETIME     NOT NULL,
            `updated_at` DATETIME     NULL,
            PRIMARY KEY (`id`),
            KEY `idx_feedback_account` (`account_id`, `created_at`),
            KEY `idx_feedback_status` (`status`, `created_at`),
            CONSTRAINT `fk_feedback_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$ready = true;
    }

    /** @return array{ok:bool, error?:string, id?:int} */
    public static function submit(Database $portal, int $accountId, array $in): array
    {
        self::ensureTable($portal);
        $type    = isset(self::TYPES[$in['type'] ?? '']) ? $in['type'] : 'other';
        $subject = self::clean((string)($in['subject'] ?? ''), self::MAX_SUBJECT, true);
        $text    = self::clean((string)($in['message'] ?? ''), self::MAX_TEXT, false);
        if (mb_strlen($subject) < 3) return ['ok' => false, 'error' => 'Bitte einen kurzen Betreff angeben.'];
        if (mb_strlen($text) < 10)   return ['ok' => false, 'error' => 'Bitte beschreibe dein Anliegen etwas genauer (mind. 10 Zeichen).'];

        $recent = (int)$portal->fetchValue(
            "SELECT COUNT(*) FROM feedback WHERE account_id = ? AND created_at > ?",
            [$accountId, date('Y-m-d H:i:s', time() - 3600)]
        );
        if ($recent >= self::PER_HOUR) return ['ok' => false, 'error' => 'Du hast in der letzten Stunde schon ' . self::PER_HOUR . ' Meldungen geschickt – bitte später wieder.'];

        // Server nur, wenn der Account dort Mitglied ist
        $serverId = (int)($in['server_id'] ?? 0);
        if ($serverId > 0 && !$portal->fetchValue(
            "SELECT 1 FROM server_members WHERE server_id = ? AND account_id = ?", [$serverId, $accountId]
        )) {
            $serverId = 0;
        }
        $page = (string)($in['page'] ?? '');
        $page = str_starts_with($page, '/') ? mb_substr($page, 0, 255) : null;

        $id = (int)$portal->insert('feedback', [
            'account_id' => $accountId,
            'server_id'  => $serverId ?: null,
            'type'       => $type,
            'subject'    => $subject,
            'message'    => $text,
            'page'       => $page,
            'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['ok' => true, 'id' => $id];
    }

    public static function mine(Database $portal, int $accountId): array
    {
        self::ensureTable($portal);
        return $portal->fetchAll(
            "SELECT f.*, s.name AS server_name FROM feedback f LEFT JOIN servers s ON s.id = f.server_id
              WHERE f.account_id = ? ORDER BY f.id DESC LIMIT 50", [$accountId]);
    }

    /**
     * Liste für den Admin. $serverIds = null → alle (Super-Admin), sonst nur diese Server.
     */
    public static function adminList(Database $portal, ?array $serverIds, string $status = '', string $type = ''): array
    {
        self::ensureTable($portal);
        $where = []; $params = [];
        if ($serverIds !== null) {
            if (!$serverIds) return [];
            $where[] = 'f.server_id IN (' . implode(',', array_fill(0, count($serverIds), '?')) . ')';
            array_push($params, ...$serverIds);
        }
        if ($status === 'active') { $where[] = "f.status IN ('new','open')"; }
        elseif (isset(self::STATUS[$status])) { $where[] = 'f.status = ?'; $params[] = $status; }
        if (isset(self::TYPES[$type])) { $where[] = 'f.type = ?'; $params[] = $type; }
        $sql = "SELECT f.*, a.username, s.name AS server_name, r.username AS replied_name
                  FROM feedback f
                  JOIN accounts a ON a.id = f.account_id
             LEFT JOIN servers s ON s.id = f.server_id
             LEFT JOIN accounts r ON r.id = f.replied_by"
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY FIELD(f.status, 'new', 'open', 'done', 'declined'), f.id DESC LIMIT 300";
        return $portal->fetchAll($sql, $params);
    }

    public static function counts(Database $portal, ?array $serverIds): array
    {
        self::ensureTable($portal);
        $where = ''; $params = [];
        if ($serverIds !== null) {
            if (!$serverIds) return [];
            $where = ' WHERE server_id IN (' . implode(',', array_fill(0, count($serverIds), '?')) . ')';
            $params = $serverIds;
        }
        $out = [];
        foreach ($portal->fetchAll("SELECT status, COUNT(*) AS n FROM feedback{$where} GROUP BY status", $params) as $r) {
            $out[$r['status']] = (int)$r['n'];
        }
        return $out;
    }

    public static function find(Database $portal, int $id): ?array
    {
        self::ensureTable($portal);
        return $portal->fetchOne("SELECT * FROM feedback WHERE id = ?", [$id]) ?: null;
    }

    public static function update(Database $portal, int $id, int $adminId, string $status, string $reply): void
    {
        $status = isset(self::STATUS[$status]) ? $status : 'open';
        $reply  = self::clean($reply, self::MAX_TEXT, false);
        $row = self::find($portal, $id);
        if (!$row) return;
        $changedReply = $reply !== (string)($row['reply'] ?? '');
        $portal->execute(
            "UPDATE feedback SET status = ?, reply = ?, updated_at = ?,
                    replied_by = IF(?, ?, replied_by), replied_at = IF(?, ?, replied_at)
              WHERE id = ?",
            [$status, $reply !== '' ? $reply : null, date('Y-m-d H:i:s'),
             $changedReply ? 1 : 0, $adminId, $changedReply ? 1 : 0, date('Y-m-d H:i:s'), $id]
        );
    }

    private static function clean(string $s, int $max, bool $oneLine): string
    {
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        if ($oneLine) $s = preg_replace('/\s+/u', ' ', $s) ?? '';
        $s = trim(str_replace("\r\n", "\n", $s));
        return mb_substr($s, 0, $max);
    }
}
