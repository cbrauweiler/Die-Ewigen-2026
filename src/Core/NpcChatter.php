<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Hyperfunk der NPCs: kurze Funksprüche passend zu Archetyp und Lage.
 *
 * - Verteidigung: Sektor-Nachricht „Flotte ist unterwegs“ (NpcCommander).
 * - Nach Kämpfen (neue battle_reports): Spott bzw. Vergeltungsansage an das
 *   Opfer, trotziger Kommentar nach einer Niederlage, Dank an die Helfer bzw.
 *   „Sektor gehalten“, Hilferuf an den Sektor nach einem Überfall.
 *
 * Abschaltbar über die Server-Einstellung `npc_chatter`. Die zuletzt
 * verarbeitete Bericht-ID liegt in portal_settings (`npc_chat_report:{slug}`).
 */
final class NpcChatter
{
    private const LINES = [
        'defend' => [
            'default'  => ['Halte durch, {target}! Flotte {slot} ist unterwegs nach {coord}, Ankunft in {eta} KT.',
                           'Verstärkung für {target} ({coord}) gestartet – ETA {eta} KT.',
                           'Niemand greift unseren Sektor an. Meine Flotte ist in {eta} KT bei {target} ({coord}).'],
            'soeldner' => ['Söldnerehre: {target} ({coord}) steht unter meinem Schutz. Flotte {slot} trifft in {eta} KT ein.',
                           '{target} ({coord}), ich bin gleich da. {eta} KT, dann reden die Kanonen.'],
            'turtle'   => ['Schilde hoch, {target}! Ich schicke, was ich entbehren kann – {eta} KT bis {coord}.'],
            'raider'   => ['Endlich Action. Bin in {eta} KT bei {coord}, {target} – lass mir noch was übrig.'],
        ],
        'won_attack' => [
            'default'  => ['Danke für die Kollektoren, {victim}. Es war mir ein Vergnügen.',
                           'Deine Verteidigung war… interessant, {victim}. Bis zum nächsten Mal.',
                           'Nichts Persönliches, {victim}. Nur Geschäft.'],
            'raider'   => ['Schneller rein als raus, {victim}. Schöne Beute!',
                           'Wer nicht aufpasst, wird geraidet. Grüße aus {coord}.'],
            'stratege' => ['Die Berechnungen waren eindeutig, {victim}. Du hattest keine Chance.'],
        ],
        'revenge' => [
            'default'  => ['Das war für deinen Angriff, {victim}. Jetzt sind wir quitt.',
                           'Ich vergesse nicht, {victim}. Rechnung beglichen.'],
        ],
        'lost_attack' => [
            'default'  => ['Glückwunsch zur Verteidigung, {victim}. Ich komme wieder.',
                           'Das lief nicht nach Plan. Wir sehen uns, {victim}.'],
            'raider'   => ['Okay, {victim}, du hast Zähne. Gemerkt.'],
        ],
        'thanks' => [
            'default'  => ['Danke an {helpers} für die Unterstützung! Angriff von {attacker} abgewehrt.',
                           'Ohne {helpers} wäre das böse ausgegangen. Danke, Sektor!'],
            'turtle'   => ['Die Schilde haben gehalten – und {helpers} auch. Danke!'],
        ],
        'held' => [
            'default'  => ['Sektor gehalten! {attacker} ist bei {coord} abgeblitzt.',
                           'Angriff auf {coord} abgewehrt. So machen wir das hier.'],
            'soeldner' => ['Auftrag erledigt: {coord} ist sicher. {attacker} kann es gern nochmal versuchen.'],
        ],
        'raided' => [
            'default'  => ['Wurde gerade von {attacker} ({acoord}) überfallen. Augen auf, Sektor!',
                           'Achtung: {attacker} aus {acoord} plündert hier. Wer kann helfen?'],
            'turtle'   => ['{attacker} ist durch meine Abwehr gebrochen. Ich baue nach – passt auf euch auf.'],
        ],
    ];

    /** @var callable(): ?string */
    private $stateGet;
    /** @var callable(?string): void */
    private $stateSet;

    public function __construct(
        private Database $db,
        private string $slug,
        private array $profiles,
        ?callable $stateGet = null,
        ?callable $stateSet = null
    ) {
        $key = 'npc_chat_report:' . $slug;
        $this->stateGet = $stateGet ?? fn() => Settings::get($key);
        $this->stateSet = $stateSet ?? fn(?string $v) => Settings::set($key, $v);
    }

    // ─── Anlässe ─────────────────────────────────────────────────────────────

    /** NPC hat eine Verteidigungsflotte losgeschickt. */
    public function defending(array $npc, array $target, int $slot, int $eta): void
    {
        $this->toSector($npc, $this->pick('defend', $npc, [
            'target' => $target['player_name'], 'coord' => $target['coord'], 'slot' => $slot, 'eta' => $eta,
        ]), 'Verstärkung unterwegs');
    }

    /** Neue Kampfberichte kommentieren (einmal je Bericht). */
    public function reactToBattles(): int
    {
        $last = ($this->stateGet)();
        $max  = (int)($this->db->fetchValue("SELECT COALESCE(MAX(id), 0) FROM battle_reports") ?? 0);
        if ($last === null) {               // Erstlauf: Geschichte nicht nachträglich kommentieren
            ($this->stateSet)((string)$max);
            return 0;
        }
        if ($max <= (int)$last) return 0;

        $count = 0;
        foreach ($this->db->fetchAll(
            "SELECT id, attacker_id, defender_id, winner, happened_at, result_json FROM battle_reports WHERE id > ? ORDER BY id", [(int)$last]
        ) as $r) {
            $count += $this->react($r);
        }
        ($this->stateSet)((string)$max);
        return $count;
    }

    private function react(array $r): int
    {
        $res       = json_decode($r['result_json'] ?? '{}', true) ?: [];
        $attackers = array_map(fn($a) => (int)($a['player_id'] ?? 0), $res['attackers'] ?? []);
        $attackers = $attackers ?: [(int)$r['attacker_id']];
        $defId     = (int)$r['defender_id'];
        $helpers   = [];
        foreach ($res['defender']['groups'] ?? [] as $g) {
            $hid = (int)($g['player_id'] ?? 0);
            if ($hid && $hid !== $defId) $helpers[$hid] = true;
        }
        $defWon   = $r['winner'] === 'defender';
        $attWon   = $r['winner'] === 'attacker';
        $players  = $this->players(array_merge($attackers, [$defId], array_keys($helpers)));
        $def      = $players[$defId] ?? null;
        $att      = $players[$attackers[0]] ?? null;
        if (!$def || !$att) return 0;
        $sent = 0;

        // Angreifende NPCs: Spott / Vergeltung / Niederlage – per Direktnachricht
        foreach ($attackers as $aid) {
            $npc = $players[$aid] ?? null;
            if (!$npc || !(int)$npc['is_npc'] || !$this->chance($npc, 'aggression')) continue;
            if ($attWon) {
                $revenge = (bool)$this->db->fetchValue(
                    "SELECT 1 FROM battle_reports WHERE attacker_id = ? AND defender_id = ? AND id < ? AND happened_at > ? LIMIT 1",
                    [$defId, $aid, (int)$r['id'], date('Y-m-d H:i:s', strtotime($r['happened_at']) - 72 * 3600)]
                );
                $type = $revenge ? 'revenge' : 'won_attack';
            } else {
                $type = 'lost_attack';
            }
            $this->toPlayer($npc, $def, $this->pick($type, $npc, ['victim' => $def['player_name'], 'coord' => $npc['coord']]));
            $sent++;
        }

        // Verteidigender NPC
        if ((int)$def['is_npc']) {
            if ($defWon && $helpers) {
                $names = implode(', ', array_map(fn($h) => $players[$h]['player_name'] ?? '?', array_keys($helpers)));
                $this->toSector($def, $this->pick('thanks', $def, ['helpers' => $names, 'attacker' => $att['player_name']]), 'Danke!');
                $sent++;
            } elseif ($attWon && $this->chance($def, 'helpfulness')) {
                $this->toSector($def, $this->pick('raided', $def, ['attacker' => $att['player_name'], 'acoord' => $att['coord']]), 'Überfall!');
                $sent++;
            }
        }

        // NPC-Helfer: „Sektor gehalten“ (höchstens einer)
        if ($defWon) {
            foreach (array_keys($helpers) as $hid) {
                $h = $players[$hid] ?? null;
                if ($h && (int)$h['is_npc'] && random_int(1, 100) <= 50) {
                    $this->toSector($h, $this->pick('held', $h, ['attacker' => $att['player_name'], 'coord' => $def['coord']]), 'Sektor gehalten');
                    $sent++;
                    break;
                }
            }
        }
        return $sent;
    }

    // ─── Versand ─────────────────────────────────────────────────────────────

    /** Sektor-Nachricht wie im HyperfunkController (eine Zeile je Empfänger, Kopie an den Absender). */
    private function toSector(array $npc, string $body, string $subject): void
    {
        $receivers = array_map('intval', array_column(
            $this->db->fetchAll("SELECT id FROM players WHERE sector_id = ?", [(int)$npc['sector_id']]), 'id'
        ));
        if (!in_array((int)$npc['id'], $receivers, true)) $receivers[] = (int)$npc['id'];
        foreach ($receivers as $rid) {
            $this->db->insert('hyperfunk', [
                'sender_id'     => $npc['id'],
                'sender_sector' => $npc['sector_num'],
                'sender_system' => $npc['system_num'],
                'receiver_id'   => $rid,
                'subject'       => $subject,
                'body'          => $body,
                'folder'        => 'sector',
                'is_read'       => $rid === (int)$npc['id'] ? 1 : 0,
                'sent_at'       => date('Y-m-d H:i:s'),
            ]);
        }
        $this->push(array_diff($receivers, [(int)$npc['id']]), $npc, 'Sektor-Funkspruch', $subject, $body);
    }

    /** Push „Neue Hyperfunk-Nachricht“ an menschliche Empfänger (AttackNotify filtert NPCs/Einstellungen). */
    private function push(array $receivers, array $npc, string $kind, string $subject, string $body): void
    {
        \DieEwigen\Core\AttackNotify::queuePush($this->db, $this->slug, $receivers, 'hyperfunk', fn(int $r) => [
            'title' => '📡 ' . $kind . ' von ' . (string)($npc['player_name'] ?? 'Unbekannt'),
            'body'  => $subject . "\n" . \DieEwigen\Core\AttackNotify::excerpt($body),
            'url'   => '/game/' . $this->slug . '/hyperfunk',
        ]);
    }

    private function toPlayer(array $npc, array $to, string $body): void
    {
        $this->db->insert('hyperfunk', [
            'sender_id'       => $npc['id'],
            'sender_sector'   => $npc['sector_num'],
            'sender_system'   => $npc['system_num'],
            'receiver_id'     => $to['id'],
            'receiver_sector' => $to['sector_num'],
            'receiver_system' => $to['system_num'],
            'subject'         => 'Funkspruch',
            'body'            => $body,
            'folder'          => 'inbox',
            'is_read'         => 0,
            'sent_at'         => date('Y-m-d H:i:s'),
        ]);
        $this->push([(int)$to['id']], $npc, 'Hyperfunk', 'Funkspruch', $body);
    }

    // ─── Hilfen ──────────────────────────────────────────────────────────────

    private function pick(string $type, array $npc, array $vars): string
    {
        $arch  = $this->profiles[(int)$npc['id']]['archetype'] ?? 'default';
        $pool  = array_merge(self::LINES[$type]['default'] ?? [], self::LINES[$type][$arch] ?? []);
        $line  = $pool[array_rand($pool)];
        foreach ($vars as $k => $v) $line = str_replace('{' . $k . '}', (string)$v, $line);
        return $line;
    }

    /** Würfelt gegen eine Eigenschaft des NPCs (0–100). */
    private function chance(array $npc, string $trait): bool
    {
        return random_int(1, 100) <= (int)($this->profiles[(int)$npc['id']][$trait] ?? 50);
    }

    /** Spielerzeilen inkl. Koordinaten (id => Zeile). */
    private function players(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return [];
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT p.id, p.player_name, p.is_npc, sys.sector_id, sec.number AS sector_num, sys.system_number AS system_num
               FROM players p JOIN systems sys ON sys.player_id = p.id JOIN sectors sec ON sec.id = sys.sector_id
              WHERE p.id IN ($ph)", $ids
        ) as $p) {
            $p['coord'] = $p['sector_num'] . ':' . $p['system_num'];
            $out[(int)$p['id']] = $p;
        }
        return $out;
    }
}
