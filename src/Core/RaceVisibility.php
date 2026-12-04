<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Wer darf die Rasse eines anderen Spielers sehen?
 *
 *  - sich selbst: immer
 *  - Mitglieder der eigenen Allianz: immer
 *  - Spieler im eigenen Sektor: ja – außer in Sektor 1 (Startsektor), sonst
 *    kennte man bei Rundenbeginn die Rasse jedes Gegners
 *  - alle anderen: nur mit Geheimdienstbericht (intel_reports: Sonde oder gelungener Agenteneinsatz)
 *
 * Nutzung: einmal mit dem Betrachter anlegen, preload() mit allen IDs der Seite
 * aufrufen (eine Abfrage je Datenart), dann race($id, $echteRasse) je Zeile.
 */
final class RaceVisibility
{
    private ?int $myAlliance = null;
    private int $mySectorNum = 0;
    /** @var array<int,?int> player_id => alliance_id */
    private array $alliance = [];
    /** @var array<int,int> player_id => Sektornummer */
    private array $sectorNum = [];
    /** @var array<int,string> player_id => per Sonde bekannte Rasse */
    private array $probe = [];

    public function __construct(private Database $db, private int $viewerId)
    {
        $this->myAlliance  = ($a = $db->fetchValue("SELECT alliance_id FROM alliance_members WHERE player_id = ?", [$viewerId])) ? (int)$a : null;
        $this->mySectorNum = (int)($db->fetchValue(
            "SELECT sec.number FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id = ?", [$viewerId]
        ) ?? 0);
    }

    /** Allianz, Sektor und Sondenberichte für diese Spieler auf einmal laden. */
    public function preload(array $playerIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $playerIds))));
        $ids = array_values(array_diff($ids, array_keys($this->sectorNum)));
        if (!$ids) return;
        $ph = implode(',', array_fill(0, count($ids), '?'));

        foreach ($ids as $id) { $this->alliance[$id] = null; $this->sectorNum[$id] = 0; }
        foreach ($this->db->fetchAll("SELECT player_id, alliance_id FROM alliance_members WHERE player_id IN ($ph)", $ids) as $r) {
            $this->alliance[(int)$r['player_id']] = (int)$r['alliance_id'];
        }
        foreach ($this->db->fetchAll(
            "SELECT sys.player_id, sec.number FROM systems sys JOIN sectors sec ON sec.id = sys.sector_id WHERE sys.player_id IN ($ph)", $ids
        ) as $r) {
            $this->sectorNum[(int)$r['player_id']] = (int)$r['number'];
        }
        foreach ($this->db->fetchAll(
            "SELECT target_id, data FROM intel_reports WHERE owner_id = ? AND target_id IN ($ph) ORDER BY type = 'probe' DESC",
            array_merge([$this->viewerId], $ids)
        ) as $r) {
            $race = json_decode($r['data'] ?? '{}', true)['race'] ?? null;
            if ($race && !isset($this->probe[(int)$r['target_id']])) $this->probe[(int)$r['target_id']] = $race;
        }
    }

    /** Die für den Betrachter sichtbare Rasse oder null („?“). */
    public function race(int $playerId, ?string $actualRace): ?string
    {
        if ($playerId === $this->viewerId) return $actualRace;
        if (!isset($this->sectorNum[$playerId])) $this->preload([$playerId]);

        if ($this->myAlliance !== null && ($this->alliance[$playerId] ?? null) === $this->myAlliance) {
            return $actualRace;
        }
        $sec = $this->sectorNum[$playerId] ?? 0;
        if ($sec > 1 && $sec === $this->mySectorNum) return $actualRace;

        return $this->probe[$playerId] ?? null;
    }
}
