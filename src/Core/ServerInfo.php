<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Spielerfreundliche Angaben zu NPCs und Kampfsystem eines Servers – EINZIGE Stelle für die Texte
 * (Portal-Serverkachel und Spielübersicht).
 */
final class ServerInfo
{
    /** ['active', 'count', 'difficulty', 'attacks'] – $count = vorhandene NPCs auf dem Server */
    public static function npcs(array $cfg, int $count): array
    {
        $vsP = (int)($cfg['npc_attack_players'] ?? 0) === 1;
        $vsN = (int)($cfg['npc_attack_npcs'] ?? 0) === 1;
        return [
            'active'     => (int)($cfg['npc_enabled'] ?? 0) === 1,
            'count'      => $count,
            'difficulty' => NpcProfile::difficulty($cfg)['label'],
            'attacks'    => match (true) {
                $vsP && $vsN => 'Spieler und NPCs',
                $vsP         => 'nur Spieler',
                $vsN         => 'nur NPCs',
                default      => 'keine',
            },
        ];
    }

    /** ['mode', 'hint', 'values', 'values_hint'] – Feuerverteilung + Werte-Vorlage */
    public static function combat(array $cfg, int $serverId): array
    {
        $mode = ($cfg['combat_fire_mode'] ?? 'chain') === 'spread' ? 'spread' : 'chain';
        $tpl  = UnitTemplates::forServer($serverId);
        return [
            'mode'        => $mode === 'spread' ? 'Anteilig' : 'Original',
            'hint'        => $mode === 'spread'
                ? 'Das Feuer verteilt sich nach Größe und Wirkung auf alle Ziele, ganz verschont bleibt keine Klasse.'
                : 'Jede Klasse beschießt ihre Ziele der Reihe nach, vordere Klassen schützen die hinteren.',
            'values'      => str_replace(' (Empfehlung)', '', (string)($tpl['name'] ?? 'Standard')),
            'values_hint' => (string)($tpl['description'] ?? ''),
        ];
    }
}
