<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Mobile App-Leiste: vier frei wählbare Plätze (2 links, 2 rechts), in der Mitte
 * immer der runde Menü-Knopf. Gespeichert pro Account in accounts.appbar_items
 * (Portal-DB, überdauert Runden und gilt auf allen Servern), kommagetrennte Keys.
 *
 * Wählbar sind alle Spielmenüpunkte (Keys aus partials/nav.php → $navItems)
 * sowie die Aktionen „chat“ und „reload“.
 */
final class AppBar
{
    public const SLOTS   = 4;
    public const DEFAULT = ['overview', 'military', 'sectorstatus', 'chat'];
    public const ACTIONS = [
        'chat'   => ['icon' => '💬', 'label' => 'Chat'],
        'reload' => ['icon' => '↻',  'label' => 'Neu laden'],
    ];

    /**
     * Alle wählbaren Einträge: Menüpunkte + Aktionen (Chat nur, wenn aktiv).
     * @param array<string, array> $navItems
     * @return array<string, array{icon:string,label:string,badge?:mixed,action?:bool}>
     */
    public static function catalog(array $navItems, bool $chatOn): array
    {
        $cat = [];
        foreach ($navItems as $k => $it) {
            $cat[$k] = ['icon' => $it['icon'], 'label' => $it['label'], 'badge' => $it['badge'] ?? null];
        }
        foreach (self::ACTIONS as $k => $it) {
            if ($k === 'chat' && !$chatOn) continue;
            $cat[$k] = $it + ['action' => true];
        }
        return $cat;
    }

    /** Alle Menü-Keys aus partials/nav.php (bei neuen Menüpunkten ergänzen). */
    public const NAV_KEYS = ['overview', 'hyperfunk', 'messages', 'buildings', 'research', 'resources', 'trade',
        'production', 'defense', 'military', 'intel', 'sector', 'sectorstatus', 'missions', 'politics',
        'alliance', 'ranking', 'statistics', 'options'];

    /** Katalog aller möglichen Keys (zum Prüfen beim Speichern). */
    public static function allKeys(): array
    {
        return array_fill_keys(array_merge(self::NAV_KEYS, array_keys(self::ACTIONS)), true);
    }

    /** Gespeicherte Auswahl des Accounts (null = Standard). */
    public static function stored(int $accountId): ?string
    {
        try {
            $v = Database::portal()->fetchValue("SELECT appbar_items FROM accounts WHERE id = ?", [$accountId]);
            return $v === null || $v === false ? null : (string)$v;
        } catch (\Throwable) {
            return null; // Spalte fehlt noch (Migration nicht gelaufen)
        }
    }

    /**
     * Bereinigt eine Auswahl gegen den Katalog: nur bekannte Keys, keine Doppelten,
     * genau SLOTS Einträge – Lücken werden mit Standard-/Katalogeinträgen aufgefüllt.
     * @param string[]|string|null $items
     * @return string[]
     */
    public static function resolve(array|string|null $items, array $catalog): array
    {
        if (is_string($items)) $items = explode(',', $items);
        $out = [];
        foreach ((array)$items as $k) {
            $k = trim((string)$k);
            if ($k !== '' && isset($catalog[$k]) && !in_array($k, $out, true)) $out[] = $k;
            if (count($out) === self::SLOTS) return $out;
        }
        foreach (array_merge(self::DEFAULT, array_keys($catalog)) as $k) {
            if (count($out) === self::SLOTS) break;
            if (isset($catalog[$k]) && !in_array($k, $out, true)) $out[] = $k;
        }
        return $out;
    }

    /** Speichert die Auswahl (bereinigt); Standard wird als NULL gespeichert. */
    public static function save(int $accountId, array $items, array $catalog): void
    {
        $clean = self::resolve($items, $catalog);
        $val   = $clean === self::DEFAULT ? null : implode(',', $clean);
        $db    = Database::portal();
        try {
            $db->execute("UPDATE accounts SET appbar_items = ? WHERE id = ?", [$val, $accountId]);
        } catch (\Throwable) {
            $db->execute("ALTER TABLE accounts ADD COLUMN IF NOT EXISTS appbar_items VARCHAR(255) NULL DEFAULT NULL");
            $db->execute("UPDATE accounts SET appbar_items = ? WHERE id = ?", [$val, $accountId]);
        }
    }
}
