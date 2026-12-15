<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Späteinsteigerbonus (Original rpc.php) – EINZIGE Stelle für die Regeln.
 *
 * Wer einer laufenden Runde beitritt, erhält einmalig einen Teil des planetaren Grundertrags
 * (base_income_*) für jeden bereits gelaufenen WT: Grundertrag × (WT − 1) × late_join_pct %.
 * Original: ein Fünftel (20 %), höchstens 40.000 WT. Gutschrift + Systemnachricht beim Beitritt
 * (GameController::joinPost), also nur für Menschen. 0 % = aus.
 */
final class LateJoin
{
    public const RES = ['multiplex' => 'Multiplex', 'dyharra' => 'Dyharra', 'iradium' => 'Iradium', 'eternium' => 'Eternium'];

    /** Gelaufene WT der Runde. */
    public static function currentWt(Database $db): int
    {
        try {
            return (int)($db->fetchValue("SELECT COALESCE(MAX(tick_number), 0) FROM tick_log WHERE type = 'wt'") ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Bonus je Rohstoff (nur Werte > 0): ['multiplex' => n, …]. */
    public static function bonus(array $cfg, int $wt): array
    {
        $pct = max(0.0, (float)($cfg['late_join_pct'] ?? 20));
        $max = max(0, (int)($cfg['late_join_max_wt'] ?? 40000));
        if ($max > 0) $wt = min($wt, $max);
        if ($pct <= 0 || $wt <= 1) return [];
        $out = [];
        foreach (array_keys(self::RES) as $r) {
            $n = (int)round(max(0.0, (float)($cfg["base_income_{$r}"] ?? 0)) * ($wt - 1) * $pct / 100);
            if ($n > 0) $out[$r] = $n;
        }
        return $out;
    }

    /** „4.272.200 Multiplex und 1.068.050 Dyharra“ */
    public static function text(array $bonus): string
    {
        $parts = [];
        foreach ($bonus as $r => $n) $parts[] = number_format($n, 0, ',', '.') . ' ' . self::RES[$r];
        $last = (string)array_pop($parts);
        return $parts ? implode(', ', $parts) . ' und ' . $last : $last;
    }

    /** Bonus gutschreiben und Nachricht hinterlegen. Fehler verhindern nie den Beitritt. */
    public static function grant(Database $db, int $pid, array $cfg): array
    {
        try {
            $wt    = self::currentWt($db);
            $bonus = self::bonus($cfg, $wt);
            if (!$bonus) return [];
            $db->beginTransaction();
            try {
                $set = implode(', ', array_map(fn($r) => "`{$r}` = `{$r}` + ?", array_keys($bonus)));
                $db->execute("UPDATE resources SET {$set} WHERE player_id = ?", [...array_values($bonus), $pid]);
                $db->insert('messages', [
                    'player_id' => $pid, 'type' => 'system', 'subject' => '🎁 Späteinsteigerbonus',
                    'body'      => 'Da die aktuelle Runde bereits seit ' . number_format($wt, 0, ',', '.')
                                 . ' Wirtschaftsticks läuft, erhältst du ' . self::text($bonus) . ' als Späteinsteigerbonus.',
                    'sent_at'   => date('Y-m-d H:i:s'),
                ]);
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollback();
                throw $e;
            }
            return $bonus;
        } catch (\Throwable $e) {
            error_log('LateJoin: ' . $e->getMessage());
            return [];
        }
    }
}
