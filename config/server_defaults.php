<?php
/**
 * DIE EWIGEN – Standard-Server-Konfiguration
 */

return [

    // -------------------------------------------------------------------------
    // Wirtschaftstick (WT) – Kollektoren, Wandler, Forschung, Bau, Tronics
    // -------------------------------------------------------------------------
    'wt_interval'               => 3,     // Minuten

    // -------------------------------------------------------------------------
    // Kampftick (KT) – Flottenbewegungen, Kampf
    // -------------------------------------------------------------------------
    'kt_interval'               => 12,    // Minuten

    // -------------------------------------------------------------------------
    // Geschwindigkeitsfaktor (gilt für beide Ticks und Bauzeiten)
    // -------------------------------------------------------------------------
    'speed_factor'              => 1.0,

    // -------------------------------------------------------------------------
    // Sektor-Struktur
    // Gesamtspieler = sector_count × systems_per_sector (automatisch)
    // -------------------------------------------------------------------------
    'sector_count'              => 25,
    'systems_per_sector'        => 3,
    'sector_promotion_points'   => 200000,

    // -------------------------------------------------------------------------
    // Unendlichkeitssphäre (Core\Sphere): eigene Sektoren gründen / per Code beitreten.
    // Sphärensektoren liegen hinter den Spielsektoren (start … start + max − 1).
    // Obergrenzen in Core\ServerLimits (200 Sektoren, 10 Systeme je Sektor).
    // -------------------------------------------------------------------------
    'sphere_enabled'            => 0,     // Funktion aus (zusätzlich muss das Gebäude im Techtree aktiv sein)
    'sphere_sector_start'       => 250,   // erste Sektornummer für Sphärensektoren
    'sphere_sector_max'         => 50,    // so viele Sphärensektoren gibt es höchstens
    'sphere_players_per_sector' => 5,     // Systeme je Sphärensektor (max. 10)
    'sphere_once_per_round'     => 1,     // jeder Spieler springt höchstens einmal pro Runde
    'sphere_cooldown_hours'     => 48,    // Abklingzeit zwischen zwei Sprüngen (nur ohne „einmal pro Runde“)

    // -------------------------------------------------------------------------
    // Startressourcen
    // -------------------------------------------------------------------------
    'start_multiplex'           => 10000,
    'start_dyharra'             => 4000,
    'start_iradium'             => 0,
    'start_eternium'            => 0,
    'start_tronic'              => 0,
    // Späteinsteigerbonus (Original): Grundertrag × gelaufene WT × %, Core/LateJoin
    'late_join_pct'             => 20,    // 0 = aus
    'late_join_max_wt'          => 40000, // mehr WT zählen nicht (0 = ohne Grenze)

    // -------------------------------------------------------------------------
    // Kollektoren
    // Produzieren Energie pro WT → direkt an Wandler
    // Baukosten in Multiplex + Dyharra, exponentiell steigend
    // Formel: floor(base_cost * exponent^anzahl_vorhandener)
    // -------------------------------------------------------------------------
    // Kollektor-Kosten wie im Original: Basis + floor(n²/Teiler·Faktor), n = Bestand + im Bau
    'collector_base_cost_m'     => 1000,
    'collector_base_cost_d'     => 100,
    'collector_cost_factor_m'   => 150,
    'collector_cost_factor_d'   => 20,
    'collector_cost_divisor'    => 20,
    'collector_max'             => 500,   // Max. baubare Kollektoren (0=unbegrenzt)
    'collector_energy_per_wt'   => 100,   // Energie pro Kollektor pro WT
    'collector_build_wt'        => 4,     // Bauzeit Kollektor in Wirtschaftsticks

    // Kriegsartefakte (Original: Erfahrung aus Kampfverlusten, liefern Energie wie Kollektoren)
    'war_artifact_energy_per_wt'   => 100,     // Energie je Kriegsartefakt pro WT (0 = aus)
    'war_artifact_points_attacker' => 500000,  // verlorene Punkte je Artefakt als Angreifer (0 = keine)
    'war_artifact_points_defender' => 450000,  // verlorene Punkte je Artefakt als Verteidiger (Türme zählen mit)

    // -------------------------------------------------------------------------
    // Wandler – Energiekosten pro 1 Einheit Ressource
    // Energie fließt direkt vom Kollektor, ist kein lagerbarer Rohstoff
    // -------------------------------------------------------------------------
    'converter_ratio_multiplex'     => 2,
    'converter_ratio_dyharra'       => 4,
    'converter_ratio_iradium'       => 6,
    'converter_ratio_eternium'      => 8,

    // Erweiterter Wandler
    'converter_adv_ratio_multiplex' => 1,
    'converter_adv_ratio_dyharra'   => 2,
    'converter_adv_ratio_iradium'   => 3,
    'converter_adv_ratio_eternium'  => 4,

    // -------------------------------------------------------------------------
    // Kampf – Schiffe haben HP, Überlebende kehren zurück
    // -------------------------------------------------------------------------

    // Wirkungsgrad (Original): bis zu dieser Zahl Jagdboote ist kein Support nötig.
    // Support-Werte je Großkampfschiff und Rasse stehen im Techtree
    // (support_carries = Jagdboote je Schiff, support_needs = Jäger je Kreuzer/Schlachtschiff).
    'wg_uanz'                   => 500,

    // -------------------------------------------------------------------------
    // Grundertrag pro WT (unabhängig von Gebäuden)
    'base_income_multiplex'  => 1000,
    'base_income_dyharra'    => 250,
    'base_income_iradium'    => 0,
    'base_income_eternium'   => 0,
    // Bonus mit Planetarer Börse
    'trade_bonus_boerse_multiplex' => 1000,
    'trade_bonus_boerse_dyharra'   => 250,
    'trade_bonus_boerse_iradium'   => 125,
    'trade_bonus_boerse_eternium'  => 75,
    // Bonus mit Weltraumhandelsgilde (überschreibt Börse)
    'trade_bonus_gilde_multiplex'  => 2000,
    'trade_bonus_gilde_dyharra'    => 500,
    'trade_bonus_gilde_iradium'    => 125,
    'trade_bonus_gilde_eternium'   => 75,

    // Kampf
    'unit_template'        => '',      // Schiffs-/Turmwerte: unit_templates.id (leer = Vorlage „Standard“), Admin → Schiffe & Verteidigung
    'combat_fire_mode'     => 'chain', // Feuerverteilung: chain = Original (Zielreihenfolge), spread = anteilig auf alle Ziele
    'battle_replay'        => 1,       // Kampfbericht: Knopf „Kampf abspielen“ (Ablauf der EMP-/Feuerphase), 0 = aus
    'defense_bonus'        => 0,    // % HP-Bonus für Verteidiger (gibt es im Original nicht)
    'planetary_shield_pct'     => 10,   // Planetarer Schild: −% Turmverluste (Original 10)
    'planetary_shield_ext_pct' => 5,    // Planetare Schilderweiterung: −% EMP-Wirkung des Angreifers (Original 5)
    'collector_steal_pct'  => 15,   // Max % der Kollektoren die gestohlen werden
    'recyclotron_rate'     => 30,   // Recyclotron: % der eigenen Verluste (Baukosten, ohne Tronic), die das angegriffene Ziel zurückerhält

    // Missionen (Gebäude Missionszentrale, Katalog unter Admin → Missionen)
    'missions_enabled'     => 1,    // Menüpunkt „Missionen“ an/aus
    'mission_max_active'   => 2,    // gleichzeitig laufende Missionen pro Spieler
    'mission_scale_wt'     => 500,  // Rundenalter-Skalierung: Faktor = 1 + pct/100 · log2(1 + WT/scale_wt)
    'mission_scale_pct'    => 100,  //   → bei 100 %: WT 500 = ×2, WT 1500 = ×3, WT 3500 = ×4
    'mission_scale_max'    => 8,    //   Obergrenze des Faktors
    'mission_reward_pct'   => 100,  // Belohnungen in % (Balancing)
    'attack_point_limit'   => 0.4,  // Min. Punkte-Anteil des Ziels an eigenen Punkten (0.4 = 40%)

    // NPCs
    'npc_enabled'        => 0,     // 1 = NPCs werden gespawnt + getickt, 0 = aus
    'npc_count'          => 25,    // Anzahl NPCs
    'npc_schedule'       => 1,     // 1 = Tagesrhythmus (NPCs nur in ihren Online-Fenstern aktiv), 0 = immer aktiv
    'npc_activity'       => 100,   // Länge der Online-Fenster in % (50 = halb so lang, 200 = doppelt)
    'npc_difficulty'     => 'normal', // easy | normal | hard (NpcProfile::DIFFICULTY)
    'npc_attack_players' => 0,     // 1 = NPCs dürfen menschliche Spieler angreifen
    'npc_attack_npcs'    => 0,     // 1 = NPCs dürfen andere NPCs angreifen
    'npc_attack_max_per_target_day' => 2,  // Max. NPC-Angriffe pro menschlichem Spieler in 24 h (0 = unbegrenzt)
    'npc_newbie_protection_hours'   => 48, // So lange nach Beitritt greifen NPCs einen Spieler nicht an
    'npc_chatter'        => 1,     // 1 = NPCs funken im Hyperfunk (Verteidigung, Spott, Dank, Hilferufe)
    'npc_max_ship_queue' => 5,     // Max. parallele Schiffs-Bauaufträge pro NPC und Tick
    'npc_max_def_queue'  => 3,     // Max. parallele Verteidigungs-Bauaufträge pro NPC und Tick

    // Siegbedingung
    'victory_mode'          => 'points',  // 'points' oder 'ticks'
    'victory_value'         => 666666666,         // Punkte-Grenze ODER Anzahl WT (0=deaktiviert)
    'victory_erhabener_pts' => 0,         // Punkte die der Erhabene haben muss (0=victory_value)
    'victory_erhabener_kts' => 1440,        // WT, die der Erhabene die Führung halten muss (Key-Name historisch)

    // Punktesystem
    // -------------------------------------------------------------------------
    'points_per_collector'      => 10000,
    'points_agent_cap'          => 50000,  // Agenten geben Punkte bis zu dieser Anzahl
    'points_per_agent'          => 250,

    // -------------------------------------------------------------------------
    // Geheimdienst
    // -------------------------------------------------------------------------
    // Sonden + Agenten: Kosten/Bauzeit kommen aus dem Techtree
    // (intel/sonde, intel/agent).
    // Sonden-Entdeckungschance ergibt sich aus den Scanner-Gebäuden des Ziels:
    // Weltraumscanner 15 %, Tachyonscanner 30 %, Neutronenscanner 45 %.
    // Geheimdienst nach dem Original (Core\Intel): Erfolg = eigene/Ziel-Agenten × (100 + Rassenmod.) %
    'intel_success_cap'         => 98,    // max. Erfolgschance in %
    'intel_block_sector1'       => 1,     // Sektor 1 (Startsektor) für Sonden/Agenten gesperrt
    'sab_collector_duration'    => 20,    // Sabotage Kollektoren: Wirkungsdauer (WT)
    'sab_collector_cooldown'    => 96,    //   erneut gegen dasselbe Ziel erst nach (WT)
    'sab_collector_malus'       => 6,     //   Energie weniger je Kollektor
    'sab_shipyard_duration'     => 12,    // Sabotage Raumwerft: keine neuen Schiffe (WT)
    'sab_shipyard_cooldown'     => 96,
    'sab_missions_duration'     => 20,    // Sabotage Missionssystem: neue Missionen länger (WT)
    'sab_missions_cooldown'     => 96,
    'sab_missions_pct'          => 10,    //   Missionsdauer + %

    // -------------------------------------------------------------------------
    // Tronics (Zufallsvergabe pro Spieler pro WT)
    // -------------------------------------------------------------------------
    // Tronic-Menge skaliert log10(WT+10)*2.3, gekappt zwischen min und 10.
    // tronic_max ist Legacy/Admin-Anzeige — die effektive Obergrenze ergibt sich aus dem Rundenalter.
    'tronic_chance'             => 0.05,
    'tronic_min'                => 1,
    'tronic_max'                => 10,

    // Zusätzliche Zufallsgeschenke (unabhängige Rolls pro Spieler pro WT)
    'gift_collector_chance'     => 0.01,   // 1% Chance auf Gratis-Kollektor pro WT
    'gift_collector_min'        => 1,
    'gift_collector_max'        => 2,
    'gift_agent_chance'         => 0.005,  // 0.5% Chance auf Gratis-Agent pro WT
    'gift_agent_min'            => 1,
    'gift_agent_max'            => 1,
    'inactivity_days'           => 14,    // Inaktive Accounts (kein Login seit X Tagen) → Urlaubsmodus + Sektor 1, 0 = aus; nie NPCs
    'chat_enabled'              => 1,     // Live-Chat (Sektor, Allianz, Server, serverübergreifend)
    'alliance_projects_enabled' => 1,     // Allianzkasse, -projekte, -aufgaben, -geschenk (Core\AllianceProjects)
    'alliance_artifact_interval_wt' => 96, // jede Allianz erhält alle X WT ein Allianzartefakt, 0 = nie
    'round_purge_inactive_days' => 30,    // Rundenreset: Spieler ohne Login seit X Tagen (oder im Inaktivitäts-Urlaub) nicht übernehmen, 0 = alle übernehmen
    'round_purge_warn_days'     => 3,     // so viele Tage vor einem geplanten Reset Vorwarnung (Nachricht + Portal-Hinweis), 0 = keine

    // Sektorartefakte (springen zwischen Sektoren)
    'artifact_enabled'              => 0,     // 1 = aktiviert, 0 = aus
    'artifact_min_round_age'        => 100,   // ab welchem WT die Artefakte spawnen
    'artifact_min_ticks_in_sector'  => 20,    // Mindestaufenthalt vor Sprungchance
    'artifact_jump_chance_per_tick' => 0.03,  // wächst linear pro Tick nach Mindestaufenthalt

    // -------------------------------------------------------------------------
    // Sektorpolitik – Sektorraumschiffe und Sektor-Sonden
    // Schiffe und Sonden werden aus dem Sektorlager gebaut (BK-Privileg).
    // -------------------------------------------------------------------------
    'sector_ship_cost_multiplex'  => 5000,
    'sector_ship_cost_dyharra'    => 5000,
    'sector_ship_cost_iradium'    => 1000,
    'sector_ship_cost_eternium'   => 2000,
    'sector_ship_cost_tronic'     => 2,
    'sector_ship_build_wt'        => 8,
    'sector_ship_travel_kt'       => 12,    // immer 12 KT (siehe Spec)

    'sector_probe_cost_multiplex' => 1000,
    'sector_probe_cost_dyharra'   => 1000,
    'sector_probe_cost_iradium'   => 0,
    'sector_probe_cost_eternium'  => 0,
    'sector_probe_cost_tronic'    => 0,
    'sector_probe_build_wt'       => 2,
    'sector_probe_detect_chance'  => 1.00,  // wie Spieler-Sonde

    // -------------------------------------------------------------------------
    // Handel
    // -------------------------------------------------------------------------
    'trade_enabled'                => 1,        // 0 = Handel komplett deaktiviert (Menüpunkt versteckt)
    'trade_tax_pct'                => 5,        // Standard-Umsatzsteuer in % (an Sektorlager)
    // Hinweis: Sektorkommandanten können die Steuer pro Sektor auf 1–10% setzen,
    // wenn 'sektor_handelszentrum' im Sektor gebaut ist (siehe sectors.tax_pct).
    'trade_max_deviation_pct'      => 5,        // max. Abweichung vom Marktwert in %
    'trade_min_value_pts'          => 100,      // Mindest-Tauschwert in Punkten
    'trade_max_volume_pct'         => 25,       // max. % der Bestände in Summe aller offenen Anbote
    'trade_min_duration_wt'        => 60,       // Mindestlaufzeit (Anti-Verstecken über Nacht)
    'trade_max_duration_wt'        => 120,      // Auto-Expire nach X WT
    'trade_cancel_penalty_pct'     => 10,       // Strafgebühr beim Abbruch (% des Trade-Wertes, an Sektorlager)
    'trade_ship_delivery_mode'     => 'half',   // half | equal | double  (gekoppelt an Bauzeit)

    // Tauschwerte für Marktpreis-Berechnung (Punkte pro 1 Einheit Ressource)
    // Schiffe = Σ Baukosten × Tauschwert je Ressource (rassenspezifisch)
    'trade_value_multiplex'        => 1,
    'trade_value_dyharra'          => 2,
    'trade_value_iradium'          => 3,
    'trade_value_eternium'         => 4,

    // -------------------------------------------------------------------------
    // Battleround – Werte werden pro Spieler vergeben wenn die Battleround
    // gestartet wird (manuell oder automatisch nach Rundenende). Im Server-
    // Edit unter "Battleround & Reset" überschreibbar — was dort eingegeben
    // wird, persistiert sticky in server_config und greift auch beim Auto-
    // Trigger durch den Cron.
    // -------------------------------------------------------------------------
    'battleround_multiplex'        => 10_000_000_000,
    'battleround_dyharra'          => 2_500_000_000,
    'battleround_iradium'          => 750_000_000,
    'battleround_eternium'         => 500_000_000,
    'battleround_tronic'           => 10_000,
    'battleround_collectors'       => 5000,
    'battleround_include_npc'      => 0,
    'battleround_include_sector1'  => 0,

    // -------------------------------------------------------------------------
    // Botschutz (Core\BotGuard): Captcha nur bei Verdacht, Übersicht unter
    // Admin → Server → Botschutz.
    // -------------------------------------------------------------------------
    'bot_protection'         => 1,    // 1 = an
    'bot_rate_per_min'       => 60,   // mehr Seitenaufrufe pro Minute → Prüfung (0 = aus)
    'bot_rhythm_check'       => 1,    // gleichmäßiger Takt (Uhrwerk) → Prüfung
    'bot_max_active_hours'   => 20,   // aktive Stunden je Tag, ab denen ein Tag auffällig ist (0 = aus)
    'bot_suspicious_days'    => 2,    // so viele auffällige Tage in 7 Tagen → Prüfung (höchstens alle 12 h)
    'bot_check_interval_min' => 0,    // zusätzlich regelmäßig alle X Minuten aktiver Nutzung prüfen (0 = aus)
    'bot_max_failures'       => 5,    // falsche Eingaben bis zur Sperre
    'bot_lock_minutes'       => 15,   // Sperre nach zu vielen Fehlversuchen

];
