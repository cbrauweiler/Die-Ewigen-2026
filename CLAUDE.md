# Die Ewigen – Projekt-Zusammenfassung (Stand: 04.05.2026)

## Stack & Deployment
- PHP 8.x (kein Framework), MySQL/MariaDB, Vanilla JS, Custom CSS
- Dev-Pfad: `/volume2/web/Projekte/Die-Ewigen/`
- Datenbanken: Portal-DB (`ewigen_portal`) + Server-DB (z.B. `die_ewigen_srv_sde`)
- Cron: `cron/cron.php` (Master, jede Minute), `cron/kt.php`, `cron/wt.php`, `cron/npc.php`, `cron/relocation.php`

---

## Rassen
`eternal` · `ishtar` · `ktharr` · `ztahara`
- Rassen-Stats in `techtree_items.race_stats` (JSON: hp, attack, defense, speed, score)
- Rassen-Namen in `techtree_items.race_names` (JSON: rassenspezifische Schiffsnamen)
- CSS-Themes: `body.race-eternal` etc.

---

## Datenbank-Struktur (wichtige Tabellen)

### Portal-DB
- `accounts` – Benutzerkonten
- `servers` – Server-Instanzen (slug, name, base_url, status, ticks_enabled)
- `server_members` – Zuordnung Account↔Server (+ `next_player_name`, `next_race` für nächste Runde – `RoundManager::applyNextRoundSettings()` übernimmt sie beim Rundenreset bzw. beim Start einer frischen Runde ohne WT und leert sie danach; belegte Namen werden übersprungen)
- `server_config` – Key-Value Config pro Server
- `techtree_items` – Schiffe, Gebäude, Forschung, Verteidigung (stats, race_stats, race_names JSON; kein max_level-Konzept)
- `announcements` – Admin-Ankündigungen (server_id NULL = global, `is_pinned`)
- `admin_roles` – Rollen: `super_admin`, `server_admin`, `supporter` (supporter ist server-spezifisch)
- `sanctions` – Support-Sanktionen (account_id, server_id, player_id, type, reason, starts_at, ends_at, lifted_at)

### Server-DB
- `players` – Spieler (race, points, rank_label, account_id, hyperfunk_banned_until, vacation_until)
- `systems` – Systeme pro Spieler (sector_id, system_number)
- `sectors` – Sektoren (number, sector_name, commander_id)
- `fleets` – Flotten-Slots 0-3 (status: home/outbound/defending/returning, ships_json, slot_number)
- `ships` – Gesamtbestand Schiffe pro Spieler (ship_type, quantity)
- `defenses` – Verteidigungsanlagen (defense_type, quantity)
- `buildings` – Gebäude (building_type, level) — level ist immer 0 oder 1 (gebaut/nicht gebaut)
- `research` – Forschungen (research_type, level) — level ist immer 0 oder 1
- `collectors` – Kollektoren pro Spieler
- `resources` – Ressourcen (multiplex, dyharra, iradium, eternium, tronic)
- `messages` – Systemnachrichten (type, subject, body, is_read)
- `battle_reports` – Kampfberichte (attacker_id, defender_id, winner, collectors_stolen, result_json)
- `erhabener` – Erhabener-Tracking (player_id, wts_remaining, active)
- `hyperfunk` – Nachrichten (sender_id, receiver_id, subject, body, folder, is_read, thread_id, sent_at)
- `sector_artifacts` – Sektorartefakte (artifact_key UNIQUE, sector_id, ticks_in_sector, last_jump_at) – wandern zwischen Sektoren, Effekte aus `techtree_items.effects`

---

## Zufallsgeschenke pro WT (`cron/wt.php::distributeRandomGifts`)
- Drei unabhängige Würfe pro Spieler pro WT: Tronic, Kollektor, Agent
- **Tronic-Menge skaliert log10**: `cap = clamp(round(log10(WT+10)*2.3), tronic_min, 10)` — bei WT≈30k erreicht der Cap 10
- Configs: `tronic_chance/min/max`, `gift_collector_chance/min/max`, `gift_agent_chance/min/max`
- Kollektor-Geschenke vergeben auch Punkte (`points_per_collector`)

## Sektorartefakte (`cron/wt.php::processSectorArtifactsPhase1/2` + `cron/kt.php::captureSectorArtifacts`)
- Techtree-Kategorie `sector_artifacts` (ENUM in `techtree_items.category` und `techtree_categories.type`)
- Tabelle pro Server: `sector_artifacts(artifact_key UNIQUE, sector_id, ticks_in_sector, last_jump_at)`
- **Spawn**: ab Rundenalter `artifact_min_round_age` → jeweils ein zufälliger Sektor (≠1) pro Artefakt-Definition
- **Sprung**: nach `artifact_min_ticks_in_sector` Ticks steigt Sprung-Chance linear um `artifact_jump_chance_per_tick` pro Tick → wandert in zufälligen anderen Sektor
- **Eroberung**: bei `attacker_wins` einer Sektorflotte springen ALLE Artefakte des Zielsektors zum Origin
- **Effekte (effects JSON)**:
  - `{type:bonus_resource, resource:eternium, amount:500}` → pro WT direkt auf `resources` aller Spieler im Sektor
  - `{type:collector_output_pct, pct:15}` → Multiplikator auf Kollektor-Energie in `processPlayerWT`
  - `{type:collector_spawn, chance:0.08}` → Wurf pro Spieler im Sektor pro WT auf Gratis-Kollektor
- Configs: `artifact_enabled`, `artifact_min_round_age`, `artifact_min_ticks_in_sector`, `artifact_jump_chance_per_tick`
- Aktivierung systemweit per `cfg_artifact_enabled = 1` (Default aus)

---

## Kampf-Engine (`src/Core/CombatEngine.php`) – nach dem Original (Stand: 05.12.2026)
- **Nachbau von de_2.0 `tickler/kt_systemkampf.php`**, geprüft durch `php tests/combat_original_test.php [n]` (unabhängiger Original-Nachbau mit Original-Tabellen gegen Engine + `install/techtree_seed.sql`; ±1 Stück Fließkomma-Toleranz). **Nach jeder Änderung an Engine oder Kampfwerten laufen lassen.**
- Ablauf: Pools je Klasse (HP, AW = Stück × Wirkungsgrad × attack × Bonus, EMP analog) → **EMP-Phase** lähmt gegnerischen *Angriffswert* entlang `emp_targets` → **Feuerphase** zerstört HP entlang `targets` (beide Seiten mit den Werten nach der EMP-Phase) → Verluste je Gruppe = ⌊Stück × zerstörter HP-Anteil⌋ → **Sieger** nach HP-Verlustanteil (Verteidiger inkl. Türme), Gleichstand = Angreifer.
- Klassenreihenfolge (`SHIP_CLASSES` + `TOWER_CLASSES`) = Original-Index 0–14: jaeger, jagdboot, zerstoerer, kreuzer, schlachtschiff, bomber, transmitterschiff, traeger, frachter, titan, jaegergarnison, raketenturm, laserturm, autokanonenturm, plasmaturm.
- **Stats-Felder** (`techtree_items.stats`, je Rasse in `race_stats`): `hp`, `attack`, `emp` (Lähmkraft, früher `defense`), Kommazahlen erlaubt. Ziellisten nur in den Basis-Stats: `targets` / `emp_targets` = `[{key, eff}]`, `eff` = kumulierte Effektivität der Original-Malus-Kette (Anteil der Rest-Kraft, der beim Ziel ankommt). Alte `block_targets` `[{target, efficiency%}]` liest die Engine noch.
- **Wirkungsgrad**: nur Jagdboote (über `wg_uanz` = 500 brauchen sie `support_carries` von Kreuzer/Träger, max. 90 %, + Schlachtschiff; min. 50 %) sowie Kreuzer → Schlachtschiffe (`support_needs` Jäger, min. 20 %). Träger brauchen keine Jäger. Werte je Rasse im Techtree, Fallback `SUPPORT_DEFAULT` (Original-umatrix/smatrix).
- **Türme** haben Rassenwerte des Ziels, schießen und lähmen (Plasmaturm) mit. Planetarer Schild (`planetarer_schild`): −`planetary_shield_pct` % Turmverluste (10). Planetare Schilderweiterung: −`planetary_shield_ext_pct` % EMP-Wirkung des Angreifers (5). `defense_bonus` (Default 0) = optionaler HP-Bonus für Verteidiger, nicht im Original.
- **Feuerverteilung** (Server-Option `combat_fire_mode`, Admin → Server → Kampf, auch im Kampfsimulator umschaltbar): `chain` (Default) = Original-Kette – ein nur teilweise getroffenes Ziel beendet das Feuer der Klasse, alles weiter hinten in der Liste bleibt verschont. `spread` = `CombatEngine::fireSpread`: Rohkraft je Ziel ∝ Pool × eff über alle vorhandenen Ziele, Überschuss vernichteter Ziele wird neu verteilt; gilt für EMP- und Feuerphase. `tests/combat_original_test.php` prüft nur `chain`.
- **Verluste minimieren** (Rasseneigenschaft je Vorlage, Config `race_loss_reduction` [rasse => %] über `UnitTemplates::combatConfig`): Stückverluste der Schiffe × (1 − %), gerettete HP zählen auch bei der Siegerermittlung nicht als verloren; Türme ausgenommen. Vorlage „Optimiert“: Ishtar 25 %.
- Kommandantenbonus wie Original `getfleetlevel` über `Core\Commander` (siehe „Kommandanten-Erfahrung“): 0 % ohne Erfahrung, je Formation +0,4 %, max. 9,2 % – auf Angriffs- und Lähmkraft. Angreifer `commander_att`, Verteidigergruppe `commander_def` bzw. `parts` (mehrere Flotten des Ziels, Bonus je Klasse nach Stück gewichtet), Türme `tower_xp`. Bis 13.12.2026 gab die Engine fälschlich 0,4 % ohne Erfahrung.
- Rückgabe: `per_attacker[i]` / `per_defender[g]` mit echten `losses`/`survivors`/`blocked` je Gruppe; `kt.php` zieht genau diese ab (Zielgruppe per `splitBlocked` auf die Flotten verteilt). `loss_rate` = % verlorene HP.
- Frachter (`frachter`) und Titan (`titan`) existieren mit Original-Werten, sind aber deaktiviert (Techtree → aktivieren).
- Migration `2026-12-05_combat_original.sql` (portal) setzt alle Werte per `JSON_MERGE_PATCH` (andere Felder wie speed/capacity bleiben), legt Frachter/Titan an, setzt `defense_bonus` = 0 und löscht alte `wg_kreuzer`/`wg_sm_*`.

---

## Flotten-Abgleich
- `src/Core/FleetSync::reconcile($db, $pid)` gleicht `fleets.ships_json` an den Bestand `ships` an: Überschuss → Heimatflotte (Slot 0, wird ggf. angelegt), Fehlmenge zuerst aus Heimat, dann Flotten zu Hause, zuletzt unterwegs. Aufruf nach Admin → Spieler → Schiffe speichern (vorher landeten Admin-Schiffe in keiner Flotte). Erneutes Speichern heilt Altfälle.

## Kampfbericht-System (Aufbau wie Original, Stand: 06.12.2026)
- **`src/Core/BattleReportRenderer.php`** – Nachbau von de_2.0 `src/View/Kampfbericht.php::v1`, Stil `.kb-*` in `assets/css/theme.css`
  - `render(array $data, bool $compact, ?Database $db, ?int $viewerId = null, bool $foreign = false)` – `$viewerId` = Leser (eigener Name umrandet, Ergebnis-Chip grün/rot, „Dein Ergebnis“); Geheimdienst übergibt das Ziel + `$foreign` („Ergebnis von …“). Ohne Leser kein Ergebnisblock.
  - Aufbau: Kopf (Ort + Ergebnis) → Angreifer/Verteidiger mit Teilnehmer-Abzeichen, „weniger Verluste“ (HP-Quote) → Ergebnissatz → Dein Ergebnis (Eingesetzt, Verloren + Punkte, Anteil nur bei mehreren Spielern der Seite, Kriegsartefakte, Kollektoren) → **eine** Einheitentabelle (alle Schiffe der beteiligten Rassen inkl. 0-Zeilen wie im Original, Türme darunter; Gruppen Angreifer | Verteidiger | Eigene – „Eigene“ nur bei mehreren Spielern der Seite) → Statistik (Einheiten, Verluste, Punktewert, verlorene Punkte, HP-Verlust, Anteilsbalken + Verhältnis 1 : x) → Siegregel + „Als Text kopieren“ (verstecktes `textarea.kb-source`, Klick-Handler einmal pro Seite).
  - Punkte aus `techtree_snapshot[key].race_stats[race].score` (kt.php schreibt sie); fehlen sie (sehr alte Berichte), entfallen die Punktezeilen. Liest auch das alte Format (`attacker` Singular, Verteidiger nur mit Gesamtquote).
  - Handy: Tabellen scrollen seitlich, Einheitenname bleibt stehen (sticky). Idee für später: Option „gestapelt“.
  - Nicht übernommen: Kopfgeld. (Admiral-EP = Kommandanten-Erfahrung, siehe dort.)
  - **Kampf abspielen** (Original Kampfbericht::ablauf, Stand 13.12.2026): `CombatEngine::resolve` schreibt eine reine Mitschrift `replay` (aus der Pool-Differenz je Schuss, ändert die Rechnung nicht): `[Phase e|f, Seite a|v, Schützenklasse, Zielklasse, Anteil %]`, EMP vom Angriffswert, Feuer von den HP der Zielklasse vor dem Kampf, Schritte < 0,1 % entfallen. kt.php speichert sie IMMER als `result_json.replay {steps, mode}` (~1 KB). Anzeige nur mit Server-Option `battle_replay` (Default 1, Admin → Server → Kampf; `GameController::init` setzt `BattleReportRenderer::$replayEnabled`): Knopf „▶ Kampf abspielen“ neben „Als Text kopieren“ blendet den Kasten `.kb-replay` ein (sonst Bericht unverändert). Je Seite die Klassen als Balken (rot zerstört, gelb gelähmt), Schütze/Ziel markiert, Kommentarzeile, Steuerung Anfang/zurück/Abspielen/vor/Ende, Tempo 1×/2×/4×, Schieberegler; Skript einmal pro Seite (`replayJs`), Texte per `textContent`. Alte Berichte ohne Aufzeichnung haben keinen Knopf. Summe der Feuer-Anteile ≈ Verlustquote (Abweichung nur durch Abrunden auf ganze Schiffe).
- **`battle_reports.result_json`** enthält: outcome, attackers[]{player_id, player_name, race, coord, fleet_before, losses, survivors, blocked, blocked_own, aw, total_hp, loss_rate, collectors_stolen, lost_points, war_artifacts}, defender{groups[], tower_*, war_artifacts{player_id: n}, lost_points{player_id: P}, hp_loss_rate, recycled}, techtree_snapshot, collectors_stolen
- **Systemnachrichten** (`messages.body`): `battle_report:{id}` → wird dynamisch gerendert

## Kriegsartefakte (Original `kartefakt`, Stand: 06.12.2026)
- Admin → Spieler → Ressourcen: Feld „Kriegsartefakte“.
- `players.war_artifacts` (Server-DB, Migration `2026-12-13_war_artifacts.sql`, Rundenreset setzt 0).
- Vergabe in `cron/kt.php` (Schritt 10b): je Spieler ⌊verlorene Einheitenpunkte ÷ Schwelle⌋; Angreifer `war_artifact_points_attacker` (500.000 = Original 5000 EP, EP = Punkte/100), Verteidiger `war_artifact_points_defender` (450.000), beim Ziel zählen verlorene Türme mit. 0 = keine Vergabe.
- Ertrag in `cron/wt.php::processPlayerWT`: `war_artifacts × war_artifact_energy_per_wt` (Original 100) Energie pro WT, zur Kollektorenergie addiert (ohne Sektorartefakt-Boost/Sabotage-Malus), läuft über die Energieverteilung.
- Anzeige: Ressourcen → Karte „Kollektoren“ (Anzahl + Energie), Energie-Input-Tabelle; im Kampfbericht unter „Dein Ergebnis“. Einstellungen in Admin → Server → „Kollektoren & Energie“.

---

## KT-Tick (`cron/kt.php`) – Kampfablauf
1. Techtree aus Portal-DB (inkl. race_stats, race_names)
2. Server-Config laden
3. Angreifer: race, fleet aus `fleets.ships_json`, Koordinaten per DB-Query
4. Verteidiger: nur `status IN ('home','defending')`, Verbündete als separate Gruppen
5. `CombatEngine::resolve()` aufrufen
6. Verluste: aus `ships.quantity` UND `fleets.ships_json` pro Slot abziehen
7. Vernichtete Flotten → `DELETE` (keine Rückflugzeit)
8. Kollektoren: überlebende Transmitter klauen, Transmitter verbrauchen
9. Recyclotron → `resources`
10. `battle_reports` speichern mit vollständigem `result_json`
11. Systemnachricht: `battle_report:{id}` an Angreifer, Verteidiger, Verbündete

---

## Erhabener & Rundenende (Stand: 13.12.2026)
- **Alles in `cron/wt.php::checkVictory`** (je WT, nach der Punkteberechnung): A kein Erhabener → Führender ab `victory_erhabener_pts` bekommt den Titel, B unter die Grenze gefallen → Titel weg, C überholt → Titel wechselt, Haltezeit von vorn, D gleicher Erhabener → `erhabener.wts_remaining` − 1.
- **Haltedauer in WT** (`victory_erhabener_kts` – Key-Name historisch, Admin-Feld „Haltedauer (WT)“). Der KT fasst den Countdown NICHT an.
- Bei 0 → **`RoundManager::finishRound()`** = EINZIGE Stelle fürs Rundenende: Erhabener inaktiv, `rank_label` „🏆 Der Erhabene“, `ticks_enabled = 0` (Status bleibt `active`), Ruhmeshalle festhalten, Nachricht an alle Menschen, ggf. Auto-Battleround einplanen. wt.php schreibt vorher die gepufferten WT-Nachrichten.
- Bis 13.12.2026 zählte zusätzlich `kt.php` je KT herunter und setzte bei 0 `servers.status = 'finished'` (sonst nirgends behandelt) ohne Ticks auszuschalten – entfernt, ebenso die nie aufgerufene `checkVictory` in kt.php.
- Anzeige „(noch X WT)“ in Übersicht und Rangliste.

---

## Kollektor-Kosten (Original, 05.12.2026)
- Zentral in `src/Core/CollectorCost.php` (`single`, `affordable`, `params`) – genutzt von ResourceController, `game/resources.php` (inkl. JS-Rechner), `Techtree::cost`, `cron/npc.php`.
- Formel wie de_2.0 `resource.php`: Multiplex = `base_m + ⌊n²/divisor·factor_m⌋` (1000 + n²/20·150), Dyharra = `base_d + ⌊n²/divisor·factor_d⌋` (100 + n²/20·20); n = Bestand + im Bau, steigt beim Mehrfachbau je Kollektor.
- Keys: `collector_base_cost_m/d`, `collector_cost_factor_m/d`, `collector_cost_divisor` (alter `collector_cost_exponent` entfernt, Migration `2026-12-05_collector_cost_original.sql`).
- Nicht übernommen: Original-Baukostenreduzierung (2 % je Sektorspieler mit Spezialisierung, max. 20 %) – Spezialisierungen gibt es hier nicht; Sektor-1-Limit 25.

---

## Geheimdienst nach dem Original (06.12.2026)
- Regeln zentral in `src/Core/Intel.php` (de_2.0 `secret.php`), Controller `IntelController` (index, sendProbe, sendAgents, setStatus, build), **eine** View `game/intel.php` im Aufbau des Originals: oben die Berichtskarte (`?bericht=<typ>&ziel=<id>` nach Sonde/Einsatz, `?dossier=<id>` = Geheimdienstinformationen mit Schiffs-/Turmübersicht, Sondenwerten, Rohstoffen, Spielerstatus; `?ziel=<id>` nur Links), darunter Sonden-Geheimdienstaktion, Agenten-Geheimdienstaktion, Letzte Einsätze (5 Ziele), Sonden und Agenten (ein Bauformular `qty_probe`/`qty_agent` mit Kostensumme), Sabotageauswirkungen. Alte Routen `/intel/target/{id}` und `/intel/report/{id}/{type}` leiten auf die Query-Varianten um. Schiffslisten = aktive Techtree-Schiffe + alles, was im Bericht vorkommt.
- **Sonde**: Einweg; Bericht = online (12 h), Punkte, Schiffe aller Flotten, Türme, Einheiten im Bau (ohne Gebäude/Forschung), Kollektoren, Rasse, 5 Rohstoffe. Verlauf `intel_probe_history` (je Ziel 10) → Differenz + „Rohstoffzuwachs je WT (M+2D+3I+4E)“. Entdeckung 15/30/45 % (Weltraum-/Tachyon-/Neutronenscanner), Ziel erfährt nur den **Sektor**.
- **Agenten**: Erfolg % = eigene ÷ Ziel-Agenten × (100 + `Intel::RACE_MOD`), max. `intel_success_cap` (98), Ziel ohne Agenten = 98. Würfel 1..100, Erfolg bei Chance ≥ Wurf. Spionage bei Erfolg verlustfrei, Sabotage 1–2 %, Misserfolg je Einsatzart (`MISSIONS[..]['fail']`, 1–10 %), mind. 1, höchstens Agentenzahl des Ziels. Ziel bekommt bei Misserfolg Nachricht mit geschätzter Spanne, bei Sabotage-Erfolg eine Schadensmeldung; Ziel verliert nie Agenten. Keine Konvertierung mehr.
- **Transmitterstrecke**: gleicher Sektor → beide `planetare_boerse`, sonst beide `weltraumhandelsgilde`. Sektor 1 gesperrt (`intel_block_sector1`).
- **Einsatzarten**: messages, fleet (je Slot + Punktewert), fleetorders (Angriffsziel verborgen, Verteidigungsziel sichtbar), defense (+ Punktewert), technology, alliance, systemstatus (vom Ziel **entdeckte** Angreifer mit ETA 1/2 KT); jeder Bericht speichert die Rasse → `RaceVisibility` nimmt jeden `intel_reports`-Eintrag mit `race`.
- **Sabotage** (`intel_sabotage`, kind collector/shipyard/missions): nicht im eigenen Sektor, nicht eigene Allianz/Bündnis (treaty accepted). Abklingzeit **pro Ziel** (`sab_*_cooldown`, 96 WT). Wirkung: Kollektoren −`sab_collector_malus` Energie je Kollektor (`processPlayerWT`, 5. Parameter), Raumwerft blockiert `ProductionController::build` + NPC-Schiffbau, Missionssystem: `Missions::start` Dauer × (1 + `sab_missions_pct`/100). Hinweise auf Ressourcen-, Produktions- und Missionsseite.
- Migrationen `2026-12-06_intel_original.sql` (server: ENUM→VARCHAR, 3 Tabellen) und `…_config.sql` (portal: alte `agent_*`-Keys weg, Agententext).

---

## Server-Config Kampf-Parameter
| Key | Default | Beschreibung |
|-----|---------|--------------|
| `wg_uanz` | 500 | Freigrenze Kleinschiffe (ab hier zählt Support pro Großschiff) |
| `defense_bonus` | 0 | HP-Bonus Verteidiger (%), nicht im Original |
| `planetary_shield_pct` | 10 | Planetarer Schild: −% Turmverluste |
| `planetary_shield_ext_pct` | 5 | Schilderweiterung: −% EMP-Wirkung des Angreifers |
| `collector_steal_pct` | 15 | Max. % Kollektoren stehlbar |
| `recyclotron_rate` | – | % der vernichteten FP als Ressourcen |
| `victory_erhabener_pts` | – | Mindestpunkte für Erhabenen-Titel |
| `victory_erhabener_kts` | 1440 | Haltedauer des Erhabenen in WT (Key-Name historisch) |

### Träger/Support pro Schiff (rassenspezifisch im Techtree)
| Feld | Bedeutung |
|---|---|
| `capacity` | Hangar-Plätze, die dieses Schiff bietet (Jäger-Transport, Speed-Logik) |
| `capacity_needed` | Hangar-Plätze, die dieses Schiff selbst beansprucht |
| `support_carries` | Jagdboote über der Freigrenze, die dieses Großkampfschiff im Kampf voll kampffähig hält |
| `support_needs` | Jäger, die Kreuzer/Schlachtschiff für vollen Wirkungsgrad brauchen |

In der Werte-Vorlage (Schiffe & Verteidigung) unter „Wirkungsgrad“ (Jagdboot-Support / Jäger-Bedarf). Die alten Server-Settings `wg_kreuzer`/`wg_sm_*` gibt es nicht mehr.

---

## Installation & Schema

Der gesamte Schemastand ist in den drei Hauptdateien konsolidiert
(idempotent, `IF NOT EXISTS` + `INSERT IGNORE`):

- `install/portal_schema.sql` – alle Portal-Tabellen + `techtree_categories`-Seed
- `install/techtree_seed.sql` – `techtree_items`-Seed (Gebäude, Forschung, Schiffe, Verteidigung)
- `install/server_schema.sql` – alle Server-Tabellen + Sektor 1 = "Start Sektor"-Seed

Frischinstallation:
- CLI: `php install/install.php` (legt Portal-DB an, spielt Schema + Techtree ein, erzeugt Super-Admin)
- Web: `install/web_install.php` im Browser aufrufen, danach Datei löschen

Beide Installer probieren zuerst direkt mit DB-Namen zu connecten und greifen nur dann zu `CREATE DATABASE`, wenn die DB nicht existiert. Wenn der DB-User keine `CREATE DATABASE`-Rechte hat (Shared Hosting), legt der Hosting-Admin die leere Datenbank vorher an (Charset `utf8mb4`, Collation `utf8mb4_unicode_ci`) – der Installer befüllt sie dann nur.

Neuer Server: `Server::create()` ruft `provisionDatabase()`, das `server_schema.sql` einspielt – damit existieren alle 33 Tabellen + Sektor 1 sofort. Auch hier greift der Fallback: existiert die Server-DB schon (manuell angelegt), wird sie nur befüllt.

Backups zur Referenz: `install/Backup-PortalDB_*.sql`, `install/Backup-ServerDB_*.sql`.

---

## Admin-Bereich – Navigation & Rollen

### Rollen (admin_roles.role)
- `super_admin` – Vollzugriff auf alles
- `server_admin` – Zugriff auf zugewiesene Server: Dashboard `/admin` (nur eigene Server, Status/Registrierung/Ticks nur als Anzeige), Einstellungen, Rundensteuerung + Battleround, Log, Bots, Spieler, Support. Nur Super-Admin: Server anlegen/löschen/zurücksetzen, Status-/Registrierungs-/Tick-Schalter, Admins, Kristallpalast, Mail, Rechtliches, System
- `supporter` – Zugriff nur auf Support-Sektion (Hyperfunk prüfen, Sanktionen)

### Navigation (Admin-Pill in `partials/header.php`, Stand 11.12.2026)
- **Server** (`/admin`) – super_admin + server_admin; aktiv für alles unter /admin, das keinem anderen Punkt gehört
- **Einstellungen** ▾ – nur super_admin, Zwischenüberschriften (`['-', 'Titel']`): *Spiel* = Schiffe & Verteidigung (`/admin/units`), Technologien (`/admin/techtree`, ohne Schiffe/Türme), Missionen (`/admin/missions`), Errungenschaften (`/admin/progress`, früher „Fortschritt“); *Portal* = Admins verwalten, Kristallpalast, E-Mail & Newsletter, Rechtliches, System & Updates (mit Update-Badge aus `Updater::cachedAvailableVersion`). (Die Knöpfe auf der Server-Seite sind entfallen, dort nur noch „+ Neuer Server“.)
- **Tools** ▾ – Feedback, Umfragen, Spieler, Sektoren (super_admin + server_admin), Kampfsimulator (nur super_admin)
- **Support** (`/admin/support`) – super_admin + server_admin + supporter
- Gruppen sind `<details class="nav-group">` mit `.nav-dropdown-left`; Gruppen ohne erlaubten Eintrag entfallen. Ein gemeinsames Skript schließt Benutzer- und Gruppenmenüs per Außenklick/Esc (immer nur eins offen). Die Pill scrollt nicht mehr (`overflow: visible`, sonst werden die Untermenüs abgeschnitten); Untermenü ohne `backdrop-filter` und deckend (verschachteltes Glas rendert durchsichtig). Neue Admin-Seiten in `$groups` eintragen.

Admins verwalten → „Rolle vergeben“: Benutzername mit Vorschlägen (Datalist, `GET /admin/admins/suggest?q=` → `AdminController::adminSuggest`, Portal-Konten, max. 10).

### Views & Controller
- `src/Controllers/AdminController.php` – dashboard, serverCreate/Edit/Delete/Toggle, playerLanding, serverPlayers/PlayerEdit/PlayerSave, admins, announcements, combatSimulator
- `src/Controllers/AdminSupportController.php` – dashboard, playerList, playerView, sanctionPost, liftSanction
- `src/Controllers/AdminTechtreeController.php` – index, edit, save, delete, toggle (kein max_level, kein cost_factor überschreiben, req ohne level)
- `src/Views/admin/players_landing.php` – Server-Auswahl für Spieler-Sektion
- `src/Views/admin/support_dashboard.php` – Server-Auswahl für Support
- `src/Views/admin/support_player_list.php` – Spielerliste mit Suche + Sanktions-Badges
- `src/Views/admin/support_player.php` – Spieler-Detailansicht: aktive Sanktionen, Sanktions-Formular, aufklappbar Onlinezeiten, Botschutz-Analyse, Hyperfunk, System-Nachrichten, Logins, Aktionen
- `src/Views/admin/server_players.php` – alphabetisch sortiert, Suchfeld
- `src/Views/admin/server_player_edit.php` – Tabs: Übersicht/Ressourcen/Schiffe/Verteidigung/Gebäude(Checkbox)/Forschungen(Checkbox)/Flotten

### Techtree-Konzept
- **Keine Levels** – Gebäude/Forschung sind entweder gebaut (level=1) oder nicht (keine Zeile / level=0)
- Voraussetzungen (`requires`) ohne Level-Feld – nur `{type, key}`
- `max_level` immer NULL, `cost_factor` wird beim Speichern nicht überschrieben

---

## Support-System

### Sanktionstypen
- `hyperfunk_ban` – Spieler kann keine Hyperfunk-Nachrichten senden (bis `ends_at`)
- `vacation` – Zwangsurlaub: kann nicht angegriffen werden, ausgehende/eingehende Flotten werden zurückgerufen

### Enforcement
- `HyperfunkController::send()` – prüft `players.hyperfunk_banned_until` vor dem Senden
- `MilitaryController::sendFleet()` – prüft `players.vacation_until` beim Ziel (nur bei Angriff)
- Sanktionen in Portal-DB `sanctions`-Tabelle gespeichert (Audit-Trail)
- Direkte Flags in Server-DB `players` gesetzt für schnelle Prüfung

### Pause in den Ticks
- Pausierte Spieler (Urlaub, Zwangsurlaub, Inaktivität, Löschmodus) bekommen im WT keinen Ertrag und keine Geschenke und steigen nicht auf (`pauseFilter` in wt.php), der KT behandelt sie über `activeFilter`; angreifen kann man sie nicht (`FleetDispatcher::isPaused`).

---

## Views & Controller (Game)

### Game
- `src/Views/game/battle_report.php` – nutzt BattleReportRenderer
- `src/Views/game/overview.php` – Kristallpalast-Ankündigungen, Siegbedingungen, Server/MeinSystem/Militär-Kacheln
- `src/Views/game/options.php` – Einstellungen für nächste Runde (name + race), Mobile-Fix
- `src/Views/game/ranking.php` – Koordinaten-Spalte, Sektorname statt Spieleranzahl, Σ/Ø-Werte; Spalte „±“ = Positionsänderung seit dem letzten Statistik-Messpunkt (siehe Statistik)
- `src/Views/game/sector_status.php` – Aufbau wie Original (de_2.0 secstatus.php), Daten aus `src/Core/SectorStatus.php`: „Angreifer – Verteidiger“ je Zielsystem gruppiert (sortiert Zielsystem, Ankunft, Herkunft; Kopf mit S/A/M/H (Sonde/Agenten/Militär/Hyperfunk) fürs Ziel, Flottenzeilen mit S/A/M/H für die Herkunft; Spielernamen verlinken auf die Geheimdienstinformationen (`intel?dossier=<id>`, nicht der eigene), Zeitspalte heißt „ETA“, „Verlauf je Kampftick“ mit INC/DEF/FP), dann „Sektorflotten“ (Ziel | Herkunft, sortiert Herkunftssystem, Auftrag, Zeit). Abweichung: Herkunft/Ziel zeigen zusätzlich den Spielernamen.
- `src/Views/game/military.php` – Unterwegs-Slots nicht editierbar, Max-Clamp, Gesamt-Spalte hidden
- `src/Views/game/messages.php` – immer aufgeklappt, battle_report:{id} → BattleReportRenderer, Farb-Logik

### Controller
- `src/Controllers/GameController.php` – battleReport(), erhabenerRemaining, origin_sector/system in outgoing query, sector_name in ranking
- `src/Controllers/MilitaryController.php` – Validierung ignoriert outbound/returning Schiffe, Verluste aus ships+fleets.ships_json, recall defending fleets, vacation-Check
- `src/Controllers/IntelController.php` – Sonden-Nachricht ans Ziel nur mit Sektor (Original), Regeln in `Core/Intel.php`
- `src/Core/BattleReportRenderer.php` – zentrale KB-Render-Klasse

### Routen (index.php) – wichtige Ergänzungen
- `/game/{slug}/battle-report/{id}` → `GameController::battleReport()`
- `/admin/players` → `AdminController::playerLanding()`
- `/admin/support` → `AdminSupportController::dashboard()`
- `/admin/support/{id}/players` → `AdminSupportController::playerList()`
- `/admin/support/{id}/player/{pid}` → `AdminSupportController::playerView()`
- `/admin/support/{id}/player/{pid}/sanction` → `AdminSupportController::sanctionPost()`
- `/admin/support/{id}/player/{pid}/lift/{sid}` → `AdminSupportController::liftSanction()`

---

## CSS (`assets/css/game.css` + `main.css`)
- Mobile Breakpoints ov-grid: >1100px=3sp, 700-1100px=2sp, <700px=1sp
- Header Mobile <540px: Ticks oben zentriert, 5 Ressourcen einzeilig
- ov-card: `overflow:hidden`, `min-width:0` (verhindert Grid-Overflow)
- Mobile: App-Leiste unten (`.app-bar`, siehe Live-Chat) statt der alten burger-/reload-fab
- Gesamt-Spalte im Militärmenü: `display:none`
- Sektorraumbasis in der Sektoransicht: `game/partials/sectorbase.php` legt deckungsgleiche Bildebenen (1536×1024, transparent, `assets/img/sectorbase/*.webp`) übereinander: base + handel/shuttle (Handelszentrum) + werft + scanner + sfb (Emitter). Quelle: zwei KI-Bilder (Basis, Vollausbau), freigestellt per Kanten-Flutfüllung und in Modulregionen zerlegt. Sprungfeld, Energiebögen, Leuchten, Positionslichter und Shuttle-Anflug als SVG/CSS in `--accent`; aus bei prefers-reduced-motion. Neue Bilder müssen pixelgleich zur Basis liegen
- Bauwarteschlangen-Anzeigen laufen über `Core\BuildQueue::grouped()`: sortiert nach Rest-WT, gleiche Art+Objekt+Rest-WT zu einer Zeile summiert (nur Anzeige)
- Portal-Header (`partials/header.php`): kein „Portal“-Link (Logo führt dorthin); Admin-Links als Glas-Pill `.nav-pill` (nur gerendert, wenn der Nutzer welche hat; mobil 2. Zeile, horizontal wischbar); „Mein Konto“/„Abmelden“ im `<details class="nav-user-menu">`-Dropdown hinter „Willkommen, …“ (schließt per Außenklick/Esc)
- Portal-Serverkacheln (Prod + Dev) kommen aus EINER Vorlage `portal/partials/server_card.php`: Status, Ticks, Spieler, Registrierung, **Runde** (Normal/⚔ Battleround), Hinweis auf geplanten Rundenstart (`next_round_start_at`) bzw. Battleround-Start (`battleround_start_at`), Siegbedingung, Top 3, NPCs (Anzahl, Schwierigkeit, Angriffsziele) und Kampfsystem (Feuerverteilung + Werte-Vorlage; Texte in `Core\ServerInfo`, auch in der Übersichtskarte „Server“). Dev-Server: Beitreten ohne Registrierungsprüfung (nur Status aktiv).
- Badge-Klassen vereinheitlicht: `.badge-active`, `.badge-closed`, `.badge-invite`, `.badge-member`, `.badge-maint`

---

## Offene TODOs
- (Allianz, Politik, Handel sind inzwischen umgesetzt – siehe jeweilige Abschnitte)

---

## Konfiguration, Installer & Updates (Stand: 29.11.2026)
- **`config/portal.php`** ist versioniert und enthält KEINE Zugangsdaten. Overrides: `config/portal.local.php` (gitignored, vom Installer erzeugt) → dann Env-Vars `DE_*`. Ergebnis gecacht in `$GLOBALS['__DE_PORTAL_CFG']`.
- **Installer** `install/web_install.php`: schreibt `portal.local.php`, sperrt sich per `config/install.lock`. `index.php` leitet ohne `portal.local.php` (und ohne `DE_DB_USER`) zum Installer.
- **Version**: Datei `VERSION`, Kalenderschema `JJJJ.M.N` (z. B. `2026.12.0`): Jahr, Monat ohne führende Null, N = laufender Zähler im Monat (beginnt bei 0, unabhängig von Feature/Fix). Releases = Git-Tags `vJJJJ.M.N`, Workflow `.github/workflows/release.yml` baut ZIP via `git archive` (export-ignore in `.gitattributes`). Alte v1.x-Releases und -Tags wurden am 06.12.2026 entfernt; es gibt nur noch Kalender-Versionen.
- **Updater** `src/Core/Updater.php` + `SystemController` (`/admin/system`, nur Super-Admin, CSRF via `Core/Csrf`): GitHub/Gitea-Releases, Repo-URL in `portal_settings.update_repo_url` (Default aus Config). Geschützte Pfade: `portal.local.php`, `install.lock`, `storage/`, Logs, `install/Backup-*`. Backups in `storage/backups/`, Wartungsmodus = `storage/maintenance.flag` (index.php → 503, cron.php überspringt Ticks). Bei `.git`-Checkout gesperrt.
- **Migrationen** `src/Core/Migrator.php`: Pflicht-Kopfzeile `-- @target: portal|server`; Stand pro DB in `schema_migrations`. Fehlt die Tabelle → Baseline (alle vorhandenen gelten als eingespielt). Neue Server markieren in `Server::provisionDatabase()` alle Server-Migrationen. **Schema-Änderungen immer in Migration UND `*_schema.sql`.**
- **`portal_settings`** (Key/Value, `Core/Settings`) wird per Code angelegt (`Settings::ensureTable`).
- `.htaccess` ohne festes `RewriteBase` (Basis per `%{ENV:DE_BASE}` ermittelt).

## Rundensteuerung (Stand: 29.11.2026)
- Admin → Server bearbeiten → Tab **Allgemein → Rundensteuerung**: Rundenstart planen (`servers.next_round_start_at`, Route `round/schedule`), sofort starten (`round/start`), Rundenreset (`round/reset`, Slug-Bestätigung). Battleround-Tab enthält nur noch Battleround-Start + BR-Zeitplan (Ende/Auto-Reset, Auto-After-Hours).
- Die Rundensteuerung ist ein zweiter `data-tab-pane="general"`-Block HINTER dem Speichern-Formular (keine verschachtelten Forms).
- `RoundManager::moveAllPlayersToStartSector()`: alle Spieler (inkl. NPCs) → Sektor 1, Systemnummern 1..N nach players.id, player_count neu, relocation_pending=0, leere Platzhalter-Systeme gelöscht. Wird von `endRoundAndReset()` UND `startNewRound()` (manuell + Cron) aufgerufen.
- `endRoundAndReset()` legt resources (start_* aus server_config), collectors und intel_agents pro Spieler neu an.
- Geplanter Rundenstart muss ≥ 1 h nach `battleround_end_at` liegen (Validierung in beide Richtungen).

## NPCs (Stand: 30.11.2026)
- **`src/Core/NpcProfile.php`**: Profil pro NPC in `npc_profiles` (Server-DB, wird bei Reset geleert → neue Persönlichkeit pro Runde; `ensureTable` legt sie selbst an). Archetypen (`ARCHETYPES`: Bau-Reihenfolge, Kollektorfaktor, Queue-Anteile, Militär-Schwelle, Doktrin, Slot-Aufteilung), Doktrinen (`DOCTRINES`: Anteile am Flotten*wert*), Rhythmen (`RHYTHMS`: Online-Fenster, + Versatz, ±20 min/Tag, freie Tage via `skip_pct`, deterministisch per md5).
- **`cron/npc.php`** (vom Master-Cron mit Server-Slug aufgerufen): NPC handelt nur, wenn er seit dem letzten WT online war (`npc_schedule`, `npc_activity`). Kerninfrastruktur + Notkollektoren immer, Rest in Archetyp-Reihenfolge, jeder Schritt mit Effizienz-Wahrscheinlichkeit. Schiffe: größter Rückstand zum Doktrin-Anteil × Rassenfaktor (Kampfkraft/Kosten vs. andere Rassen); Jäger (`capacity_needed`) nur bis zur Trägerkapazität (ungetragen Speed 9!).
- **Flottenslots**: `npcAssignFleets` verteilt Heimschiffe auf Slot 1 (Angriff) / 2 (Verteidigung) / 0 (Rest), Jäger nur auf Trägerkapazität. **Wichtig:** Verteidigung im KT zählt nur `fleets.ships_json` (status home/defending), nicht die `ships`-Tabelle.
- **Präsenz**: `cron.php` ruft minütlich `NpcProfile::touchOnline()` → `players.last_active` für gerade online NPCs (Online-Punkt in Sektoransicht = < 5 min).
- Admin → Server → Spielregeln → NPCs: Einstellungen + aufklappbare NPC-Übersicht (Archetyp, Rhythmus, heutige Fenster, online).
- **`src/Core/FleetDispatcher.php`**: EINZIGE Stelle zum Losschicken von Flotten (Regeln, Reisezeit, Scanner-Erkennung, Nachrichten, ActionLog). `MilitaryController::sendFleet` und die NPC-KI nutzen ihn – Regeländerungen nur dort.
- **`src/Core/NpcCommander.php`** (minütlich aus cron.php): Sektorverteidigung. Online-NPCs reagieren auf entdeckte (`detected=1`) Angriffe auf Mitglieder ihres Sektors, nicht auf sektorinterne. Timing: Verteidiger, die im selben KT wie der Angreifer ankommen, kämpfen mit; `defendN` mit N = eta − travel + 1 (+1 Puffer, max. 3). Slot 2, bei helpfulness ≥ 60 auch Slot 1. Stopp bei Verteidigung ≥ 1,5× Angriffskraft; aussichtslos (< 0,3×) + risk < 40 → bleibt daheim; selbst angegriffen (≤ 4 KT) → bleibt daheim.
- `cron.php` hat einen PSR-4-Autoloader; wt/kt/relocation/npc bekommen den Server-Slug als Argument.
- **NPC-Angriffe** (`NpcCommander::attack`, nach der Verteidigung): nur wenn `npc_attack_players`/`npc_attack_npcs` das Ziel erlauben; nie im eigenen Sektor, nie solange dem eigenen Sektor ein entdeckter Angriff von außen (≤ 6 KT) droht. Online-NPC denkt ~alle `thinkEvery` (20) Minuten nach; Abklingzeit 2–24 h je nach Aggression (`npc_profiles.last_attack_at`). Menschen: Neulingsschutz `npc_newbie_protection_hours` (players.created_at), max. `npc_attack_max_per_target_day` NPC-Angriffe/24 h (battle_reports + fliegende). Ziel nur wenn eigene Kraft ≥ geschätzte Verteidigung (±30 %) × (2 − risk/100); Score = √(Kollektoren+5) × (1 + 2×Groll) × Überlegenheit / Reisezeit. Groll = Angriffe des Ziels auf den NPC in 72 h (battle_reports).
- **`src/Core/NpcChatter.php`** (Hyperfunk, Setting `npc_chatter`): Sektor-Funkspruch beim Losschicken einer Verteidigung; nach neuen battle_reports Spott/Vergeltung/Niederlage als DM ans Opfer (Würfel gegen aggression), Dank an Helfer bzw. Hilferuf (helpfulness) und „Sektor gehalten“ als Sektor-Nachricht. Verarbeiteter Stand in portal_settings `npc_chat_report:{slug}` (Erstlauf = Baseline). Fehler im Funk stoppen nie Verteidigung/Angriff. Texte in `LINES` (default + je Archetyp).
- NPCs stimmen bei Sektorwahlen bewusst NICHT ab (Kandidaten sind nur Menschen; NPC-Stimmen würden menschliche Kommandanten bestimmen).

## Optik (Stand: 30.11.2026)
- **`assets/css/theme.css`** wird überall NACH main.css/game.css geladen: Kontrast-Farben je Rasse (Text ≥ 5:1, Akzent ≥ 5:1 gegen die Kartenfläche) und Glas (halbtransparente Flächen + `backdrop-filter`, Lichtkante, Nebel-Hintergrund in Rassenfarbe). Pro Theme RGB-Tripel `--accent-rgb`, `--glass-rgb`, `--deep-rgb` für Transparenzen – neue Styles bitte darüber statt mit hart codierten Farben.
- CSS-Links tragen `?v=<VERSION>` (Cache-Busting nach Updates).
- Schriften (Orbitron, Exo 2) liegen lokal in `assets/fonts/` (DSGVO, kein Google-Abruf).

## Recyclotron, Nachrichten, Rassen-Sichtbarkeit (Stand: 02.12.2026)
- **Recyclotron** (`cron/kt.php`, Schritt 8): nur das angegriffene Ziel, nur mit Gebäude `recyclotron`. Erhält `recyclotron_rate` % (Servereinstellung, Default 30) der Baukosten (eigene Rasse) seiner EIGENEN zerstörten Schiffe + Verteidigungsanlagen, je Ressource, ohne Tronic. Eigene Nachricht „♻ Recyclotron“ (type combat) direkt nach dem Kampfbericht; Werte auch im Bericht (`recycled`, Langschlüssel). `CombatEngine::calcRecycling` ist Altlast und wird in kt.php überschrieben.
- **Nachrichten**: Gibt es in der gewählten Kategorie Ungelesenes, zeigt der erste Aufruf nur die neuen (`is_read = 0`), Link „Alle Nachrichten anzeigen“ = `?all=1`.
- **`src/Core/RaceVisibility.php`**: EINZIGE Regel, wer die Rasse anderer sieht – selbst, gleiche Allianz, gleicher Sektor außer Sektor 1, sonst nur per Sondenbericht. Genutzt in sector.php und sector_status.php (eingehend + ausgehend). Neue Anzeigen fremder Rassen bitte darüber.

## Kampf: Blockade im Bericht (Stand: 05.12.2026)
- Blockade ist seit 1.5 Teil der EMP-Phase (siehe Kampf-Engine): ein Pool je Klasse, kann also nie mehr als eingesetzt lähmen.
- Bericht-JSON: Angreifer-Einträge tragen `blocked` (GESAMT, für alte Renderer – nur einmal lesen) und `blocked_own` (je Flotte); Verteidiger-`groups[]` tragen `losses`/`survivors`/`blocked`/`aw`/`total_hp` je Gruppe. Der Renderer nutzt diese Felder, alte Berichte verteilt er weiter per `CombatEngine::splitBlocked` bzw. Gesamtquote. Türme erscheinen im Rassenabschnitt des Ziels.

## Materiewandler / Energieverteilung (Stand: 03.12.2026)
- **`src/Core/Converters.php`** ist die EINZIGE Stelle für die Regeln: ohne Wandler 100% M; genau ein Wandler = fest 100% (UI gesperrt); ab zwei frei verteilbar, nicht gebaute fest 0%, Summe 100%. Eine Zeile je Ressource (4 Zeilen), Duplikate werden zusammengeführt (höchster Anteil gewinnt).
- `Converters::normalize()` läuft im WT (Wandler fertig + Produktion), auf der Ressourcenseite und beim Speichern (`Converters::save`) – heilt Altdaten selbst. Rundenreset leert `converters`.
- Migration `2026-12-03_converters_unique.sql` (Duplikate löschen + UNIQUE KEY) ist optional; der Code schreibt immer per DELETE + INSERT.

## Bugfix-Runde (Stand: 04.12.2026)
- **Rückflug nach dem Kampf** (`cron/kt.php::calcReturnTime`): nutzt jetzt wie der Hinflug die rassenspezifischen Werte (`race_stats[race]` für speed/capacity/capacity_needed). Vorher nur Basis-Stats → Trägerkapazität 0 → Jäger ungetragen (Speed 9) → Rückflug immer 9/10/11.
- **Produktion**: Gesamtzeile zeigt „Träger: benötigt / verfügbar“ (Bestand + Bauschleife + aktuelle Eingabe, `capacity`/`capacity_needed` race-merged aus dem Techtree).
- **Übersicht Fortschritt**: zählt nur gebaute (level ≥ 1) Gebäude/Forschungen, die es im Techtree gibt.
- **Agenten-Flottenaufstellung**: Klassen in Techtree-Reihenfolge, neutrale Klassennamen (verrät die Rasse nicht), Summe aller Flotten.
- **Sektoransicht/-status**: „H“-Button (Hyperfunk) neben S/A/M; der Spielername (`a.hf-name-link`) führt zu den Geheimdienstinformationen (`intel?dossier=<id>`) – Stand 12.12.2026. Sektoransicht blättert mit ←/→ und per Wischgeste (nicht in horizontal scrollbaren Tabellen).
- **Kampfbericht**: keine Recyclotron-Zeile mehr (sah auch der Angreifer); nur die eigene Nachricht ans Ziel.
- Spielversion steht am Ende der Menüleiste (`.gnl-version`).

## Missionen (Stand: 08.12.2026, nach dem Original)
- **`src/Core/Missions.php`** ist die EINZIGE Stelle für die Regeln. Gebäude `missionszentrale` nötig, Menüpunkt „Missionen“ (`MissionController`, View `game/missions.php`), Server-Setting `missions_enabled`.
- **Katalog** in der Portal-DB `missions` (Admin → Missionen, `AdminMissionController`, Super-Admin, CSRF). Fehlt die Tabelle/ist sie leer, legt `Missions::ensureCatalog()` sie aus `Missions::DEFAULTS` an. Felder: `duration_kt`, `cooldown_kt` (KT!), `min_round_wt` (Freischaltung nach Rundenalter in WT), `cargo` (benötigter Frachtraum), `units` (nur noch Agenten, `UNIT_TYPES`), `rewards` (`REWARD_TYPES` resource/tronic/collector/agent).
- **Flottenmission** (`cargo` > 0, wie Original-Handelsmission): Spieler wählt Flotte I–III, die zu Hause und nicht leer ist. Der **ganze Slot** geht auf Mission (`fleets.status = 'mission'`, Restzeit in `arrives_in_ticks`), die Schiffe bleiben in `fleets`/`ships` (Punkte zählen normal) und sind gesperrt: kein Angriff (FleetDispatcher verlangt `home`), keine Verteidigung (KT zählt nur home/defending), keine Umverteilung (`MilitaryController::assignFleets`). Belohnung × Frachtanteil = min(100 %, Frachtraum ÷ benötigt), Frachtraum = Σ Schiffe × Techtree-Stat `cargo` (race_stats-überschreibbar, im Techtree-Editor unter „Fracht“; Frachtschiff 500, Ishtar 550 – Frachtschiff muss im Techtree aktiviert sein).
- **Agentenmission**: Agenten werden aus `intel_agents` abgezogen (fehlen auch für Spionage/Abwehr) und kehren zurück.
- **Skalierung**: Faktor = 1 + `mission_scale_pct`/100 · log2(1 + WT/`mission_scale_wt`), max. `mission_scale_max`. Frachtraum, Agenten, Ressourcen × Faktor, Tronic/Kollektoren/Agenten × (1 + (Faktor−1)/2), alles × `mission_reward_pct`. Werte + Frachtanteil werden beim Start festgeschrieben (`player_missions.cargo_pct`, `fleet_slot`).
- **KT** (`Missions::process` am Ende von `cron/kt.php`): Restdauer −1 (auch im Slot gespiegelt); fertig → Erfolg würfeln, Verluste `loss_pct`/`fail_loss_pct` (±50 %) aus Slot + `ships`, Slot zurück auf `home`, Belohnung nur bei Erfolg, Abklingzeit `cooldown_until_kt`, Nachricht „🛰 Mission …“. Verwaiste `mission`-Slots ohne aktive Mission werden freigegeben.
- Anzeige: Militär (Status „Auf Mission“, Slot gesperrt), Allianzflotten (Mission in der Slot-Zelle, keine eigene Spalte), Geheimdienst-Flottenbericht („Mission, noch X KT“).
- `Missions::shipsOnMission` zählt nur noch Altmissionen (Schiffe aus der Heimatflotte, `fleet_slot IS NULL`). Rundenreset leert `player_missions`.
- Migrationen `2026-12-08_missions_kt_cargo.sql` (portal: KT-Spalten ÷ 4, `cargo`, Standardmissionen auf Fracht, Ishtar-Frachtschiff 550) + `2026-12-08_player_missions_kt_slot.sql` (server: ENUM `mission`, neue Spalten, laufende Missionen/Abklingzeiten ÷ 4).
- **Kollektor-Belohnungen ohne Obergrenze**: `collector_max` ist nur die Baugrenze (ResourceController). Missionen (und Fortschrittsbelohnungen) geben Kollektoren auch darüber hinaus.
- Militär → Flotteninfo zeigt „Fracht“ je Flotte (`Missions::cargoPerShip` + `cargoOf`, live im JS über `SHIP_DEFS[].cargo`).

## Allianz-Schutz & Tick-Protokoll (Stand: 07.12.2026)
- **Kein Angriff auf Freunde**: `FleetDispatcher::isFriendly($db, $a, $b)` = gleiche Allianz oder Bündnis (`alliance_diplomacy` type `treaty`, accepted = 1, beide Richtungen). `FleetDispatcher::send` lehnt solche Angriffe ab (gilt auch für NPCs). Wird das Ziel während des Flugs befreundet, bricht `cron/kt.php` (resolveCombat) den Angriff ab: Flotte fliegt heim, Nachricht „Angriff abgebrochen“.
- **`src/Core/TickLog.php`** taktet WT/KT nach Zeitfenstern statt `Minute % Intervall == 0`: Slot = ⌊Epoch-Minute ÷ Intervall⌋, fällig wenn Slot > `tick_schedule.last_slot` (Portal-DB, bedingtes UPDATE gegen Doppelläufe). Fällt der Cron-Aufruf zur Taktminute aus (Lock: voriger Lauf rechnet noch), holt der nächste Aufruf den Tick nach (Warnung „verspätet“); mehrere verpasste Fenster → nur einer nachgeholt, Warnung mit Anzahl. Erster Lauf rastet ohne Nachholen ein.
- `TickLog::run` startet wt/kt/npc/relocation per `proc_open`, reicht die Ausgabe durch und schreibt `tick_runs` (Portal-DB: server_id, type, status ok/warning/error/skipped, Dauer, Tick-Nr., Meldung, Ausgabe ≤ 60 KB). Fehler = Fatal/Exception/FEHLER/SQLSTATE/Exit ≠ 0 oder **tick_log-Nummer nicht gestiegen** („Kein WT gezählt“). Übersprungene Cron-Aufrufe = `type cron`, `server_id 0`. Aufräumen nach 30 Tagen (03:17).
- **Admin → Server → Log** (`/admin/server/{id}/logs`, `AdminController::serverLogs`, View `admin/server_logs.php`, CSS `.tl-*`): 24-h-Zähler je Art, Lücken in der `tick_log`-Folge (> 1,5 × Intervall), Filter Art/Status („nur Probleme“)/Zeitraum/Volltext, Ausgabe aufklappbar.
- Stündlich (:07) und täglich (03:17) laufen weiter zur exakten Minute (kein Nachholen).
- Migration `2026-12-17_tick_runs.sql` (portal).
- `kt.php` prüft die Intervallminute nur noch ohne Slug (manueller Aufruf); mit Slug entscheidet cron.php – sonst fielen nachgeholte KT still aus.

- **Verschluckte WT (Ursache, 07.12.2026):** `messages.type` war ein ENUM ohne `artifact`. Im Strict Mode scheiterte jede Sektorartefakt-Nachricht (Kollektor-Spawn je Spieler, Sprung, Eroberung im KT) und brach den WT nach dem Ertrag ab – ohne Punkte, Geschenke, Siegprüfung und `tick_log`-Eintrag (live ~230 von 1440 WT/Tag). Migration `2026-12-18_messages_type_varchar.sql` macht die Spalte zu `VARCHAR(20)`; `flushSystemMessages` (wt.php) und `sendSystemMessage` (kt.php) weichen bei Ablehnung auf Typ `system` aus, damit eine Nachricht nie wieder einen Tick abbricht. Kategorie „System“ der Nachrichtenseite enthält `artifact`.
- Rundenende-Nachricht in kt.php nutzte die Hyperfunk-Spalten (`sender_id/receiver_id/folder`) und scheiterte still – jetzt `sendSystemMessage(..., 'erhabener')`.

### Tick-Performance (Stand: 07.12.2026)
- **Keine Abfragen je Spieler in WT/NPC-Schleifen.** Daten für alle Spieler mit je einer Abfrage laden (`WHERE player_id IN (…)` bzw. ganze Tabelle), Schreiben als Mehrzeilen-Upsert/`CASE`-Update. Auf dem Demo-NAS kostet jede Abfrage ~44 ms (prepare + execute + commit); WT dort 19,5 s → 2,6 s, NPC 22 s → 13 s bei vielen Aufträgen.
- `wt.php`: `processIncome` (Gebäude/Kollektoren/Wandler vorgeladen, Gutschrift per `INSERT … ON DUPLICATE KEY UPDATE x = x + VALUES(x)`), `recalcAllPoints` (6 Tabellen-Abfragen, Punkte + Rang in einem `CASE`-Update, Rang bei Gleichstand nach id). Punkte entstehen NUR in `recalcAllPoints` (läuft vor Sektoraufstieg und Siegprüfung) – kein `points = points + …` mehr bei Bauten/Kollektoren.
- `sendSystemMessage` in wt.php puffert; `flushSystemMessages()` schreibt am Ende des WT (und bei Abbruch) in 200er-Blöcken. Tech-Namen und Spielerrassen werden einmal pro WT gecacht.
- Schema-DDL im WT nur noch, wenn `wtSchemaComplete()` etwas vermisst (vorher 8 DDL je WT, inkl. ALTER auf techtree_items).
- Ausgabe `[WT]  Phasen: …` zeigt die Laufzeit je Phase (im Tick-Protokoll sichtbar).
- `npc.php`: `npcPreload()` lädt Gebäude, Wandler, Bauschleife, Ressourcen, Forschung, Kollektoren, Flotten, Schiffe, Sabotage einmal für alle NPCs. Wandler setzt der NPC über `Converters::apply/save` (immer 4 Zeilen) und nur bei Änderung – vorher schrieb er 2–3 Zeilen, der WT „heilte“ sie jedes Mal (10 Schreibzugriffe je NPC und WT).
- `Converters::normalize(..., $rows)` nimmt vorgeladene Zeilen an.

## Statistik (Original statistics.php, Stand: 07.12.2026)
- Menüpunkt „Statistik“ zwischen Rangliste und Optionen (`GameController::statistics`, View `game/statistics.php`, CSS `.st-*`, AppBar-Key `statistics`). Regeln nur in **`src/Core/PlayerStats.php`**.
- **Onlinezeiten** (oben): letzte 7 Tage × 24 Stunden, Stufen 0 inaktiv / 1 nur Chat / 2 aktiv (wie Original `de_user_stat.h0…h23`). `GameController::init()` meldet jede Seite mit `$activityLevel` (2); `ChatController::start` setzt 0 für Abfragen im Hintergrund, 1 für Schreiben/Moderieren. Tabelle `player_activity(player_id, day, hour, level)`, höchste Stufe gewinnt, Session-Cache → höchstens ein Schreibzugriff pro Stunde. Zeiten in PHP-Zeit.
- **Punkte-/Kollektorenverlauf**: `cron.php` → `PlayerStats::snapshot()` hält alle 6 h (0/6/12/18 Uhr) Punkte + Kollektoren ALLER Spieler in `player_stats(player_id, taken_at, points, collectors)` fest; ausgefallene Minuten werden nachgeholt (Prüfung über `taken_at` des aktuellen Fensters). Seite hängt den aktuellen Stand als Punkt „jetzt“ an. Diagramme: SVG serverseitig (x nach Zeit, Achse 0 / Schritt / 2×Schritt), Fadenkreuz-Tooltip per Maus/Touch/Pfeiltasten, Werte als aufklappbare Tabelle.
- **Kämpfe** (Kampfarchiv, Stand 15.12.2026, ersetzt „Kollektorenraub“): **`src/Core/BattleHistory.php`**, View `partials/st_battles.php` – alle Kämpfe der Runde mit eigener Beteiligung (Angriff inkl. Mitangriff, Verteidigung, Beistand), Erfolgreich/Gescheitert/Beide vernichtet, eigene verlorene Punkte, Kollektoren ±, Link zum Bericht. Filter per GET `kampf`, `ergebnis`, `raub`, `seite` (25 je Seite). Quelle `battle_reports`, also unabhängig von gelöschten Nachrichten. `BattleHistory::canRead` regelt auch den Zugriff auf `/battle-report/{id}` (alle Beteiligten, vorher nur erster Angreifer + Ziel).
- Rundenreset leert `player_stats` + `player_activity`; PlayerPurge und DataExport kennen beide; Datenschutz-Vorlage erwähnt die Onlinezeiten. Migration `2026-12-19_player_stats.sql` (server).
- **Positionsänderungen in der Rangliste** (Stand 13.12.2026): **`src/Core/Ranking.php`** ist die EINZIGE Stelle für die Reihenfolge der Ranglisten (Spieler: Rang-Titel, Punkte, Name, id; Sektoren ohne 1 und Allianzen: Punktesumme). `PlayerStats::snapshot` ruft `Ranking::snapshot($db, $slot)`: Spieler-Plätze in `player_stats.rank_pos`, Sektoren/Allianzen in `rank_history(kind s|a, ref_id, taken_at, pos)` (8 Tage). Die Rangliste vergleicht mit dem jüngsten Messpunkt: ▲/▼ n, „–“ unverändert, „neu“ ohne Eintrag; Tooltip mit altem Platz und Zeitpunkt, Hinweiszeile unter den Tabs. Spieler-Plätze ändern sich erst, wenn der WT die Rang-Titel neu setzt. Migration `2026-12-31_rank_history.sql` (server, trägt `rank_pos` für vorhandene Messpunkte nach Punkten nach); Rundenreset leert `rank_history`.

## Tarnvorrichtung (Original: Z-Zerstörer, Stand: 06.12.2026)
- Vorlage (Admin → Schiffe & Verteidigung) → Einheit → Kampfwerte → je Rasse Checkbox „Tarnvorrichtung“ (nur Schiffe) = `race_stats.<rasse>.cloak`. Standard: nur Zerstörer der Ztahara (Seed + Migration `2026-12-16_ship_cloak.sql`).
- Wirkung wie im Original: getarnte Schiffe einer **angreifenden** Flotte sieht das Ziel nicht – Sektorstatus (Schiffe, FP, Verlauf je Kampftick, auch in „Sektorflotten“), Entdeckungsmeldung, 📣-Allianzmeldung, Kopfzeile „Feindliche Flotten“, Geheimdienst-Systemstatus. Bei Verteidigung und im Kampf zählen sie normal.
- EINZIGE Stelle: `Techtree::visibleShips($race, $ships, $isAttack)` (pro Request gecacht) bzw. `cloakedShips()`. Neue Anzeigen feindlicher Angriffsflotten bitte darüber.

## Fortschrittsbelohnungen (Original: Errungenschaften, Stand: 06.12.2026)
- **`src/Core/ProgressRewards.php`** ist die EINZIGE Stelle für die Regeln. Katalog in der Portal-DB `progress_goals` (Admin → Fortschritt, `AdminProgressController`, Super-Admin, CSRF, für alle Server). Leer → `ensureCatalog()` legt die Beispielziele aus `defaults()` an (Kollektoren, erbeutete Kollektoren, Agenten, Sonden, Missionen, Kriegsartefakte, Tronic; „Beispielziele ergänzen“ legt fehlende Kennzahlen nach).
- Ziel = Kennzahl (`METRICS`, Werte in `value()`: collectors, collectors_stolen, agents, probes, missions, war_artifacts, tronic, points) + Stufen-JSON `[{target, unlock_wt, type, key, amount}]` (Belohnungstypen wie Missionen). Neue Kennzahl: in `METRICS` und `value()` ergänzen.
- Stufe ist ab Rundenalter `unlock_wt` freigeschaltet (Original verteilt die Stufen über die Runde). Gutschrift wie im Original beim Aufruf der Übersicht (`GameController::overview` → `evaluate()`), Stufe in der Server-DB `player_progress` per bedingtem UPDATE (stage = alt) in einer Transaktion → jede Stufe genau einmal; Systemnachricht „🏆 Fortschrittsbelohnung …“.
- `players.collectors_stolen` zählt erbeutete Kollektoren (in `cron/kt.php` beim Kollektorraub). Rundenreset leert `player_progress` und setzt den Zähler auf 0; PlayerPurge/Datenexport kennen `player_progress`.
- Anzeige: Karte „Fortschrittsbelohnungen“ unter dem Übersichts-Raster (`.pg-*` in theme.css), Stufe erledigt/freigeschaltet, Fortschrittsbalken bis zur höchsten freigeschalteten Stufe, Aufklappen zeigt alle Stufen.
- Migrationen `2026-12-15_progress_portal.sql` + `2026-12-15_progress_server.sql`.

## Inaktivität, Account-Verwaltung, Allianzflotten (Stand: 05.12.2026)
- **Inaktive Accounts** (`cron/wt.php` → `processInactivePlayers`, Schritt 0 des WT): kein Request seit `inactivity_days` (server_config, Default 14, 0 = aus) → `vacation_started_at = NOW()`, `vacation_inactive = 1`, laufende Angriffe zurück, System per `moveToStartSector()` nach Sektor 1. Nie NPCs, nie bereits Pausierte/Löschmodus. Der Urlaub endet automatisch in `GameController::init`, sobald der Spieler den Server betritt; das Portal sperrt dafür nicht (Kachel zeigt nur einen Hinweis), `cancelVacation` erlaubt ihn sofort.
- **Sektoraufstieg** (`markPlayersForRelocation`, `checkSectorPromotion`) ignoriert pausierte Spieler – sonst würden Inaktive/Löschmodus mit hohen Punkten sofort wieder aus Sektor 1 umziehen.
- **Zufallsgeschenke** (Tronic/Kollektor/Agent) gibt es in Sektor 1 nicht (Filter über `systems`); Artefakte waren dort schon ausgeschlossen.
- **`Core\PlayerPurge::purge($db, $pid)`**: endgültiges Entfernen eines Spielers (Löschmodus Stufe 2 und Account-Löschung). Gibt Allianzleitung an das nächste Mitglied (Co-Leader zuerst) ab bzw. löst die Allianz auf, gibt Sektorkommandant frei, schickt fremde Flotten auf ihn zurück, räumt Missionen/Geheimdienst/Hyperfunk/Stimmen ab. `player_count`-Dekrement immer als `IF(player_count > 0, player_count - 1, 0)` (UNSIGNED, `GREATEST(0, x-1)` wirft im Strict Mode).
- **Portal „Mein Konto“** (`AccountController`, `/portal/account`, siehe auch „Portal: Anmeldung, Mail, Datenschutz“): Benutzername, E-Mail, Passwort ändern (jeweils mit aktuellem Passwort, CSRF; Passwortwechsel beendet andere Sessions) und Account sofort löschen (Passwort + „LÖSCHEN“; Spieler auf allen Servern via PlayerPurge, dann `accounts`-Zeile – sessions/server_members/admin_roles per Cascade). Admins/Supporter können sich nicht selbst löschen.
- **Account-Leichen beim Rundenreset** (`RoundManager::purgeCandidates/purgeBeforeReset`, aufgerufen am Anfang von `endRoundAndReset`): nicht übernommen werden Spieler im Löschmodus (wird vollzogen), im Inaktivitäts-Urlaub und ohne Login seit `round_purge_inactive_days` (30, 0 = nur Löschmodus). Gelöscht werden Spieler (PlayerPurge) + `server_members`, der Portal-Account bleibt. Nie NPCs, nie selbst gewählter Urlaub. Vorwarnung `round_purge_warn_days` (3) vor `battleround_end_at`: `warnPurgeCandidates` (cron.php Schritt 2a, eine Nachricht je Termin) + Hinweis auf der Portal-Kachel. Admin → Rundensteuerung zeigt die Kandidaten als Vorschau.
- **Allianzflotten** (Tab für alle Mitglieder, wie `ally_fleet.php`): Summen nach Auftrag (Angriff, Verteidigung, Rückflug, Mission, stationiert, gesamt); die Einzelflotten je Mitglied (Heimat, I–III mit Farbe + Restzeit, Mission = Schiffe auf Missionen) nur für Leader/Co-Leader/Fleet Commander.

## Portal: Anmeldung, Mail, Datenschutz (Stand: 06.12.2026)
- **Mailversand** `src/Core/Mailer.php` (eigener SMTP-Client: STARTTLS/SSL, AUTH PLAIN/LOGIN; oder PHP `mail()`; nur Text-Mails, base64). Einstellungen in Admin → **E-Mail & Newsletter** (`AdminPortalController`, `/admin/mail`, Super-Admin) → `portal_settings` (`mail_transport` off|smtp|mail, `mail_from`, `mail_from_name`, `smtp_*`, `mail_rate`, `site_url`); `config/portal.local.php` → `'mail' => [...]` hat Vorrang (Felder im Admin dann gesperrt). `Mailer::enabled()` = Transport + Absender + öffentliche Adresse.
- **`site_url`** (Fallback `app.url`) ist die EINZIGE Quelle für absolute Links in Mails (nie Host-Header → kein Reset-Link-Hijacking) und die Passkey-Domain (RP-ID). Domain nicht mehr ändern, sonst gelten Passkeys nicht mehr.
- **Warteschlange** `mail_queue` (+ `mail_batches` für Rundmails): Sofortmails (`sendNow`) gehen direkt raus, bei Fehler in die Queue; `cron.php` arbeitet `mail_rate`/min ab (Backoff, max. 5 Versuche), löscht Erledigtes nach 30 Tagen. **Zeitvergleiche in diesem Code immer mit PHP-Zeit (`date()`) als Parameter, nicht `NOW()`** – DB- und PHP-Zeitzone können abweichen (Demo: DB UTC).
- **Ohne Mailversand** bleibt alles wie vorher (Passwort bei Registrierung selbst wählen, kein „Passwort vergessen“). **Mit Mailversand**:
  - **Opt-In-Registrierung** (`Auth::registerOptIn`, `AccountMail`): Account mit unbrauchbarem Hash (`!…`), `email_verified_at` NULL → Link `/auth/confirm?t=` (48 h) → Passwort wird erzeugt und gemailt. Login gesperrt bis bestätigt (`Auth::loginBlocked`). Bereits bestätigte Adresse → Hinweis-Mail an den Inhaber, gleiche Antwort (keine Adress-Ausspähung). `AccountMail::cleanup()` (cron, stündlich :07) löscht nie bestätigte Accounts nach 48 h.
  - **Passwort vergessen** `/auth/forgot` → `/auth/reset?t=` (1 h), Antwort immer neutral, max. 3 Mails/h, Reset beendet alle Sitzungen.
  - **E-Mail-Wechsel** in Mein Konto erst nach Klick auf Link an die neue Adresse (`/auth/email-confirm`), Info-Mail an die alte.
  - Tokens: `account_tokens` (nur SHA-256), `AccountMail::createToken/findToken`.
- **Zwei-Faktor** `src/Core/Totp.php` (RFC 6238, ±1 Schritt, `totp_last_step` gegen Replay, 10 Wiederherstellungscodes als SHA-256-JSON). Login: Passwort ok + `totp_enabled` → `$_SESSION['mfa_pending']` (5 min, 5 Versuche) → `/auth/mfa` → `Auth::completeLogin`. QR per `assets/js/vendor/qrcode.js` (MIT, lokal).
- **Passkeys** `src/Core/WebAuthn.php` + `Cbor.php` (ohne Bibliothek; ES256/RS256, Attestation none, discoverable) + `assets/js/passkey.js`. Tabelle `passkeys` (PEM, sign_count). Login ohne Benutzername („Mit Passkey anmelden“, ersetzt Passwort + 2FA). Nur mit https (oder localhost) und ohne IP als Domain (`WebAuthn::available`). Getestet mit Edge + CDP-Virtual-Authenticator.
- **Benachrichtigungen**: `accounts.notify_round` / `notify_newsletter` (Opt-In, Default aus), in Mein Konto und bei der Registrierung. Rundmails (Admin → E-Mail & Newsletter): Zielgruppe Rundenerinnerung / Newsletter / Service-Info an alle (Bestätigung „ALLE“), optional nur Spieler eines Servers, `{name}`-Platzhalter, Vorlage „Neue Runde“ mit `next_round_start_at`. Abmeldelink + `List-Unsubscribe` per HMAC (`app_secret` in portal_settings) → `/mail/unsubscribe`.
- **Impressum/Datenschutz** `src/Core/Legal.php`: Texte in `portal_settings` (`legal_impressum`, `legal_privacy`), Admin → **Rechtliches** (`/admin/legal`) mit Vorlagen (Platzhalter in [Klammern]; Datenschutz-Vorlage beschreibt die echte Verarbeitung – bei neuen Datenflüssen anpassen). Mini-Syntax (## / ### / - / **), alles escaped. Öffentlich `/impressum`, `/datenschutz` (404 solange leer); Links im Portal-Footer, auf den Anmeldeseiten und im Spielmenü. Ist eine Datenschutzerklärung hinterlegt, muss man sie bei der Registrierung bestätigen (`privacy_accepted_at`).
- **Datensparsamkeit**: `log_retention_days` (Admin → Rechtliches, Default 90) – cron.php entfernt täglich 03:17 IP/Browserkennung aus `account_log` und allen `action_log`.
- **Datenauszug** `src/Core/DataExport.php` (Mein Konto, Passwort nötig): JSON mit Account (ohne Hash/TOTP/Codes), Sitzungen, Protokoll, Rollen, Sanktionen, Passkeys (Meta), globalem Chat, Mails und je Server allen Spielertabellen (`SERVER_TABLES` – **neue Tabellen mit Spielerbezug dort ergänzen**).
- Login/Registrierung haben jetzt CSRF. Auth-Seiten nutzen `Views/auth/partials/head.php`/`foot.php`.
- Migration `2026-12-14_portal_accounts.sql` (portal): Spalten an `accounts` (bestehende gelten als bestätigt), `account_tokens`, `passkeys`, `mail_batches`, `mail_queue`.

## Live-Chat & mobile App-Leiste (Stand: 09.12.2026)
- **`src/Core/Chat.php`** = Regeln, **`ChatController`** = JSON-Endpunkte (`/game/{slug}/chat/poll|send|delete|ignore`, POST mit CSRF `_csrf`), Oberfläche in **`partials/app_shell.php`** (aus `layout_end.php`, auf jeder Spielseite) + **`assets/js/chat.js`** (Texte nur per `textContent`).
- Ein gemeinsamer Verlauf aus fünf Kanälen, geschrieben wird in einen (Auswahl „An“): **Sektor** (systems.sector_id), **Allianz** (nur die eigene), **Meta** (eigene Allianz + Bündnispartner mit `treaty accepted`; `channel_id` = Allianz des Schreibers, Tag-Badge immer), **Server**, **Global** (serverübergreifend, Portal-DB, mit Servername). Neue Kanäle in `Chat::CHANNELS`, chat.js `LABEL`/`SHORT` und CSS `--ch-*`; gespeicherte Filter alter Versionen werden mit den Defaults gemischt. Server-DB `chat_messages` (channel, channel_id), Portal-DB `chat_global` + `chat_ignore` (je Account). `ensureTables` legt sie bei Bedarf selbst an.
- Regeln: max. 500 Zeichen, 2 s Abstand je Account über beide Quellen, `players.hyperfunk_banned_until` sperrt auch den Chat. Ignorieren blendet Sektor/Server/Global aus, Allianz/Meta nie. Moderation (Soft-Delete `deleted_at`): Server-Chat = Super-Admin, Server-Admin, Supporter des Servers; Global = nur Super-Admin. Aufräumen > 14 Tage (Zufall 1/200 beim Senden). Rundenreset leert `chat_messages`.
- Polling: offen 3 s, geschlossen 30 s (Ungelesen-Badge), Tab im Hintergrund 60 s; `poll` gibt die Session sofort frei (`session_write_close`). localStorage je Server: Filter, Zielkanal, gelesen-Stand, offen (Desktop öffnet wieder).
- Server-Setting `chat_enabled` (Default 1, Admin → Server → Allgemein).
- **Mobil (≤ 768 px)**: `nav.app-bar` im Glaseffekt am unteren Rand (Menü = `toggleNav`, Chat mit Badge, Neu laden, safe-area), Chat als Vollbild über der Leiste. Desktop: `.chat-fab` unten rechts, Chat als rechte Seitenleiste.
- Migrationen `2026-12-09_chat_global.sql` (portal) + `2026-12-09_chat_messages.sql` (server).
- **App-Leiste pro Spieler** (`src/Core/AppBar.php`): 4 frei wählbare Plätze (2 links, 2 rechts) um den runden Menü-Knopf (`.app-menu-ring`, immer Mitte). Wählbar: alle Menü-Keys aus `partials/nav.php` (Liste `AppBar::NAV_KEYS` – **bei neuen Menüpunkten ergänzen**) + Aktionen `chat`/`reload`. Default Übersicht, Militär, Sektorstatus, Chat. Gespeichert in `accounts.appbar_items` (Portal, kommagetrennt, NULL = Default; Migration `2026-12-12_account_appbar.sql`). Editor in Optionen („📱 Mobile Navigation“, Pointer-Drag + Antippen, Action `save_appbar`). `chat.js` setzt nur Badges unter `[data-act="toggle-chat"]`.
- **@-Vervollständigung** (chat.js, Liste `.chat-suggest` über dem Eingabefeld): nach `@` Namen aus dem Verlauf, dann Spieler dieses Servers per `GET chat/names?q=` (`ChatController::names`, max. 8, Präfix vor „enthält“, ohne sich selbst); ↑/↓, Enter/Tab übernimmt, Esc schließt nur die Liste.
- **@Erwähnungen** (chat.js `mentionText`): `@Name` wird hervorgehoben – bekannte Namen aus dem Verlauf (auch mit Leerzeichen, längster Treffer, Groß/klein egal), sonst `@Wort`. Eigener Name (`me.name` aus dem ersten Poll) gold, Zeile `.mentions-me` markiert. Nur Textknoten.
- **Sektorstatus → Allianzchat**: Knopf „📣 [TAG]“ beim Ziel eingehender Flotten (nur wenn das Ziel in einer Allianz ist). `POST /game/{slug}/chat/sector-alert` (`ChatController::sectorAlert`, CSRF) prüft: Ziel im eigenen Sektor, entdeckte Flotten vorhanden; postet eine Zusammenfassung (Angreifer/Verteidiger, Herkunft, Schiffe, KT) in den Allianzkanal **des Ziels** (`Chat::send(..., $channelId)`), auch wenn der Melder nicht Mitglied ist. Spamschutz wie Chat.
- **Sektorstatus → Meta**: Meldungen (`Chat::ALERT_PREFIX`) im eigenen Allianzchat haben den Knopf „↗ In Meta teilen“ (`POST chat/share`, `Chat::shareAlert`): nur Meldungen der eigenen Allianz, dieselbe Meldung höchstens einmal in 6 h.

## Kleinere Änderungen (Stand: 07.12.2026)
- **Verteidigungsdauer**: „Verteidigung X KT“ = Ankunfts-KT + X weitere KT (X = 3 → 4 Kampfticks), wie Sektorstatus-Verlauf und Militär es anzeigen. `cron/kt.php` verringert `defend_ticks_remaining` deshalb VOR den Ankünften; bei 0 kämpft die Flotte im laufenden KT noch mit und fliegt danach heim. NpcCommander rechnet `hold ≥ eta − travel`.
- Sektorstatus: Verteidigungsdauer als „(+X KT)“ hinter dem Status (gleiche Zeilenhöhe).
- Geheimdienst: Agenteneinsatz immer mit allen Agenten und „Nachrichten“ vorbelegt (kein Merken). Nachrichten-Bericht zeigt Rückzüge („↩ … zurückgezogen“) immer – die Meldung entsteht nur für entdeckte Flotten (`recallFleet` prüft `detected`), unentdeckte bleiben also auch im Bericht unsichtbar; Anflugwarnungen weiter nur fürs eigene System.
- Hyperfunk: Betreff optional (Anzeige „(kein Betreff)“), nur die Nachricht ist Pflicht.
- Sektoransicht: Sektorfeld beim Aufruf markiert (nur mit Maus/Trackpad); ←/→ blättern im Feld weiter, solange nichts getippt wurde.
- Politik: Tabs „Sektorkommandant“ und „Basiskommandant“ zeigen oben den Sektorlager-Bestand (`$stock`), nicht nur „Allgemein“.

## Bugfix-/NPC-Runde (Stand: 10.12.2026)
- **Transmitter im Kampfbericht**: beim Kollektorraub verbrauchte Transmitter zählen wie im Original als zerstört – `kt.php` addiert sie im Bericht zu `losses.transmitterschiff`; der Renderer nimmt `max(losses, fleet_before − survivors)`, damit auch ältere Berichte stimmen. Bestand/Flotte wurden schon vorher korrekt abgezogen.
- **Militär**: Zielkoordinaten je Flotte überleben nur Neuladen (F5) und Aktionen der Militärseite (Aufstellung, Losschicken – scheitert der Versand, bleibt das Ziel): beim `pagehide` in `sessionStorage` (`de-mil-target-<slug>`), beim nächsten Aufruf nur bei `reload` oder gesetztem `__assign` übernommen, danach immer gelöscht. Wer die Seite verlässt, findet sie leer vor; `?target=` hat Vorrang.
- **NPC-Transmitter**: Obergrenze `__transmitter_cap` (runNpcTick) = größter Kollektorbestand × `collector_steal_pct` % × 1,5 + 10; darüber fließt der Doktrin-Anteil in Kampfschiffe.
- **NPC-Angriffe** (`NpcCommander::attack`): alle Flotten daheim werden vor dem Start in Flotte 1 zusammengezogen (risk < 40 behält Flotte 2). Schätzung = Heimatflotten + Türme + Verteidiger vor Ort/im Anflug + 50 % der Heimatflotten gerade aktiver Sektornachbarn (last_active ≤ 30 min), ±30 % Fehler. Die 3 besten Ziele werden mit `CombatEngine::resolve` simuliert (`simulate()`, Techtree aus der Portal-DB); angegriffen wird nur bei Sieg und HP-Verlust ≤ 25 + risk×0,4 %. Kein Pulk: fliegt schon ein NPC-Angriff auf ein Ziel, nimmt der nächste ein anderes.
- **NPC-Schätzung ohne Hellseherei**: `loadTargets`/`simulate` zählen ALLE eigenen Flotten des Ziels, auch unterwegs (Angriff, Verteidigung, Rückflug, Mission) – ein NPC nutzt eine gerade abwesende Spielerflotte nicht aus (vorher sank die Schätzung, sobald ein Spieler angriff, und NPCs schlugen sofort zu). Fremde Verteidiger zählen weiter nur vor Ort bzw. rechtzeitig im Anflug.
- **NPC-Rückzug** (`NpcCommander::reconsider`, läuft zwischen Verteidigung und Angriff): Online-NPCs prüfen ihre Angriffe ≤ 3 KT vor dem Einschlag erneut (wie ein Spieler per Sonde, ±15 % Schätzfehler, je KT einmal gewürfelt). Kein Sieg mehr in der Simulation → Rückruf; Sieg nur mit Verlust > Schmerzgrenze + 15 % → Rückruf, außer risk ≥ 70. `simulate(..., $arrival)` zählt anfliegende Verteidiger nur, wenn sie spätestens mit dem Angreifer ankommen (gilt auch beim Losschicken).
- **Rückruf** zentral in `FleetDispatcher::recall($pid, $slot)` (Spieler über `MilitaryController::recallFleet`, NPCs über `reconsider`): Regeln für Rückreise und Rückzugsmeldung (nur bei entdeckter Flotte) nur dort ändern.
- **Gebäude-/Forschungsseite** gruppieren über `Techtree::grouped($category, $fallback)`: Reihenfolge/Namen aus `techtree_categories`, Einträge in unbekannten oder deaktivierten Unterkategorien (z. B. EFTA) bekommen eigene Gruppen dahinter. Vorher blendete die Gebäudeseite alles außerhalb einer fest eingebauten Liste aus, die Übersicht zählte es aber mit („Gebäude x/y“ = alle aktiven Gebäude im Techtree / davon gebaut).
- **Chat**: Sektorstatus-Meldungen (`🚨 Sektorstatus …`, einzeilig gespeichert) zeigt `chat.js::sectorAlert` mehrzeilig (Kopf rot, ⚔ rot, 🛡 grün, Klasse `.chat-alert`).
- **Statistik**: Punkte-/Kollektorenverlauf nur noch die letzten `PlayerStats::SERIES_DAYS` (7) Tage.

## Portal-Hintergrund: Raumschlacht (Stand: 10.12.2026)
- `src/Views/partials/battle_bg.php` (Stil `.bbg-*` am Ende von theme.css) auf allen Anmeldeseiten (`auth/partials/head.php`) und im Portal (`$battleBg = true` vor `partials/header.php` in `portal/dashboard.php` + `account.php`; Admin-Seiten bewusst ohne).
- `assets/img/battle/bg.webp` (1536×1024: Planet, Sektorraumbasis, Kollektorring) + je Rasse ein Schiffsatlas `ships_<rasse>.webp` (Angreifer K'Tharr/Z'Tahara oben links, Verteidiger Ewige/Ishtar unten). Lage jedes Schiffs im Bild und im Atlas in `partials/battle_bg_ships.php` (63 Schiffe, zusammenhängende Pixelgruppen der Flottenebene; überlappende Schiffe bleiben eine Gruppe). Jedes Schiff ist ein `i.bbg-ship` und driftet für sich (`translate` + leichtes `rotate`, Weite/Richtung/Takt fest aus Lage und Größe abgeleitet, kleine Schiffe weiter; Angreifer vorwärts, Verteidiger dagegen); `--u` = Bildpixel in Bildschirmpixeln. Quelle: zwei KI-Bilder (Gesamtbild + per Bearbeitung dasselbe ohne Schiffe). Freigestellt per verschiebungstoleranter Differenz (±5 px, damit leicht verrutschte Planetenränder/Kollektoren nicht als Schiff gelten), geschlossene Maske, Pixel mit kleinem Unterschied transparent (kein Dunst-Halo), Zuordnung nach Bildbereich.
- Bühne im Format 3:2 deckt den Bildschirm ab (`max(100vw,150vh)`), bei schmalen Bildschirmen nach rechts versetzt (Planet). Langsamer Zoom, SVG-Schüsse in Rassenfarbe mit Treffer-Blitz (Koordinaten in Bildpixeln, `$__bbgShots`), Kollektoren leuchten, Transmitterringe pulsieren. Abdunklung per `.bbg::after` für Lesbarkeit; prefers-reduced-motion = Standbild (Headless-Tests brauchen `--force-prefers-no-reduced-motion`, sonst steht alles).

## Unendlichkeitssphäre (Stand: 10.12.2026)
- **`src/Core/Sphere.php`** ist die EINZIGE Stelle für die Regeln. Server-Option `sphere_enabled` (Default 0) UND Gebäude `unendlichkeitssphare` im Techtree aktiv (Default inaktiv) UND gebaut → Karte „∞ Unendlichkeitssphäre“ in den Optionen (`GameController::spherePost`, Route `options/sphere`, CSRF).
- **Gründen**: kleinste freie Nummer im Bereich `sphere_sector_start` (250) … + `sphere_sector_max` (50) − 1 (nicht angelegt oder leer → wird neu vergeben, Name/Ämter/Steuer/Stimmen zurückgesetzt), neuer 8-stelliger Code (`sectors.sphere_code`, Alphabet ohne 0/O/1/I/L, Anzeige `ABCD-EFGH`). Der Gründer wird Sektorkommandant.
- **Beitreten**: Code (Groß/klein, Bindestriche egal), höchstens `sphere_players_per_sector` (5, max. 10) Systeme.
- **Voraussetzungen**: alle eigenen Flotten daheim (auch keine Mission/Verteidigung), keine fremde Flotte auf dem Weg zum Spieler oder bei ihm. `sphere_once_per_round` (Default 1): ein Sprung pro Runde (`players.sphere_moved_at` gesetzt = gesperrt bis zum Rundenreset); auf 0 gilt stattdessen die Abklingzeit `sphere_cooldown_hours` (48). Beim Sprung: freie Systemnummer, Sektorzähler, Ämter + Stimmen im alten Sektor frei, Nachricht an Spieler und neuen Sektor. Alles Gebaute zieht mit (nur `systems`/`players.sector_id` ändern sich).
- **Politik** (Tab Allgemein): Karte „∞ Sphärensektor“ mit Code für alle Mitglieder, SK kann einen neuen Code erzeugen (`politics/sphere-code`).
- **Automatische Verteilung** (Sektoraufstieg in wt.php, cron/relocation.php) nimmt nur Sektoren 2 … `sector_count` + 1 – nie Sphärensektoren. Sektoransicht blättert über Spielsektoren + bewohnte Sphärensektoren (`$navNums`) und zeigt das Sphären-Limit.
- **Grenzen** (`src/Core/ServerLimits.php`, EINZIGE Stelle, beim Anlegen und Speichern eines Servers): `sector_count` ≤ 200, `systems_per_sector` ≤ 10 (= max. 2.000 Spieler), `sphere_players_per_sector` ≤ 10, `sphere_sector_max` ≤ 200, `sphere_sector_start` ≥ `sector_count` + 2. Admin → Server → Allgemein: Karten „Sektor-Struktur“ + „∞ Unendlichkeitssphäre“.
- Rundenreset leert Codes und Abklingzeiten. Migrationen `2026-12-20_sphere_botguard.sql` (server) + `2026-12-20_sphere_description.sql` (portal, nur Beschreibung).

## Botschutz (Stand: 10.12.2026)
- **`src/Core/BotGuard.php`** ist die EINZIGE Stelle für die Regeln. `GameController::init` ruft `guard()` bei jedem Seitenaufruf (nicht im Chat: `ChatController::$botGuard = false`). Captcha nur bei Verdacht (statt wie im Original stündlich für alle):
  - `rate`: mehr als `bot_rate_per_min` (60) Seitenaufrufe in 60 s; `rhythm` (`bot_rhythm_check`): 25 Aufrufe mit Streuung < 5 % bei 2–300 s Abstand (Uhrwerk); `activity`: ≥ `bot_suspicious_days` (2) der letzten 7 Tage mit ≥ `bot_max_active_hours` (20) aktiven Stunden laut `player_activity`, höchstens alle 12 h, Prüfung einmal pro Stunde und Sitzung; `interval`: optional alle `bot_check_interval_min` Minuten (0 = aus); `admin`: von Hand.
  - Aufrufzeiten nur in der Session (`__bot`), 10 min Ruhe nach gelöster Prüfung. Offene Prüfung = `bot_checks.solved_at IS NULL` → gilt geräteübergreifend, jede Spielseite leitet auf `/game/{slug}/verify` (GET-Ziel wird gemerkt, POST-Aktionen gehen verloren).
  - Captcha: 5 Ziffern (2–9) als verzerrte SVG-Linienzüge + Störlinien, ohne GD; Antwort nur als SHA-256 (mit Session-ID) in der Session, 10 min gültig, neues Bild nach jedem Versuch. `bot_max_failures` (5) Fehlversuche → `locked_until` + `bot_lock_minutes` (15).
  - Fehler im Botschutz blockieren nie das Spiel (fehlt die Tabelle, legt `ensureTable` sie an).
- **Admin → Server → Bots** (`/admin/server/{id}/bots`, `AdminController::serverBots/serverBotsPost`, View `admin/server_bots.php`, auch Link in den Server-Einstellungen und auf dem Dashboard): auffällige Spieler (Prüfungen 7/14/30 Tage, Gründe, Fehlversuche, Status, lange Tage der letzten 7 Tage), Knöpfe „Prüfen“ (Captcha auslösen) / „Aufheben“. Einstellungen in Admin → Server → Spielregeln → „🛡 Botschutz“ (Default an).
- `bot_checks` in PlayerPurge, DataExport, Rundenreset; Datenschutz-Vorlage (Legal) erwähnt die Auswertung.
- **Messwerte** (`bot_metrics`, Server-DB, Migration `2026-12-23_bot_metrics.sql`): `BotGuard::measure` sammelt bei jedem geprüften Seitenaufruf je Stunde Aufrufe, Spitze/Minute und den gleichmäßigsten Takt (`rhythmOf` = dieselbe Rechnung wie die Prüfung, `min_cv` = Streuung ×1000, `cv_interval` = Abstand ×10 s); in der Session gepuffert, geschrieben höchstens alle 5 min bzw. beim Stundenwechsel (fehlt die Tabelle, legt `ensureMetricsTable` sie an). Lesen: `metrics()`, `checks()`. Rundenreset, PlayerPurge, DataExport, Datenschutz-Vorlage kennen sie.
- **Support → Spieler** (`admin/support_player.php`): unter den Sanktionen aufklappbare Bereiche (`details.sp-sec`, Default zu): Onlinezeiten (wie Statistikseite), **Botschutz-Analyse** (`admin/partials/support_activity_bot.php`: Status/Spitze/Takt/lange Tage/Aufrufe als Kennzahlen, Aufruf-Raster 7 × 24 mit Markierung nahe einer Prüfschwelle – Spitze ≥ 50 % der Grenze oder Streuung < 2 × 5 % –, auffällige Stunden, Prüfungen mit Ergebnis), dann Hyperfunk, System-Nachrichten, Login-Historie, Aktions-Protokoll.

## Verbesserungsrunde (Stand: 11.12.2026)
- **NPC-Angriff mit ETA 10**: `NpcCommander::attack` zog Slot 0 (dort liegen die Jäger ohne Trägerplatz) in Flotte 1 → ungetragene Jäger (Speed 9). Jetzt `uncarried()`: nur so viele Schiffe mit `capacity_needed`, wie die `capacity` der übrigen Schiffe aufnimmt; der Rest bleibt in Slot 0 (wird ggf. angelegt).
- **Kollektorraub** (`cron/kt.php` Schritt 9) wie im Original nach **Flottenpunkten vor dem Kampf** (Stück × `score` der eigenen Rasse), begrenzt durch überlebende Transmitter; Reste (Rundung, fehlende Transmitter) nach FP absteigend. Vorher Angriffswert nach der EMP-Phase + Rest an den ersten Angreifer → wer gelähmt wurde, bekam trotz mehr FP weniger.
- **Seitenübergreifende Kurzmeldung**: `$_SESSION['game_toast']` erscheint als `.game-toast` auf der nächsten Spielseite (`partials/app_shell.php`), z. B. „Danke – du kannst weiterspielen“ nach dem Captcha (vorher `game_success`, das nur einzelne Seiten auslesen).
- **Serverstatistik** (`/game/{slug}/statistics/server`, Umschalter „Meine Statistik | Server“ = `partials/st_switch.php`): `Core\ServerStats` – Überblick (inkl. vorhandene Geheimagenten, ohne die auf Mission), Rassenverteilung (Farben aus `config/races.php` `color` = Theme-`--accent` je Rasse, gilt auch für Balance und Ruhmeshalle), Schiffsklassen (Klassennamen im Plural aus `ServerStats::CLASS_NAMES`, nie Rassennamen), Kollektoren (Bestand, erbeutet von Spielern/NPCs, Raubzüge, größte Beute), Kämpfe/Siegquote, Verlauf Summe Punkte/Kollektoren aus `player_stats`. **Bewusst keine Flottenbewegungen** (verriete ohne Geheimdienst, ob ein eigener Angriff verteidigt wird). Cache 5 min in `storage/cache/serverstats_<slug>.json`. Diagramm-Helfer liegen in `partials/st_chart.php` + `st_chart_js.php` (beide Statistikseiten).
- **Feedback** (`Core\Feedback`, `CommunityController`): `/feedback` (Portal-Benutzermenü; im Spielmenü als Link neben Impressum/Datenschutz in der Versionszeile, neuer Tab, Server/Seite vorbelegt) – Bug-Report / Feature-Wunsch / Sonstiges, max. 5 je Stunde, eigene Meldungen mit Status und Admin-Antwort. `/admin/feedback` (Super-Admin alles, Server-Admin seine Server): Filter Status/Art, Status setzen, antworten.
- **Umfragen** (`Core\Polls`): `/admin/polls` (Super-Admin global oder je Server, Server-Admin nur eigene Server) – Frage, 2–10 Antworten, Mehrfachauswahl, Ende optional, Ergebnis sichtbar `vote`/`always`/`end`, beenden/löschen. Anzeige `partials/polls_card.php` im Portal (global + eigene Server) und auf der Spielübersicht (global + dieser Server); laufende + 7 Tage nach Ende. Abstimmen `POST /poll/{id}/vote` (eine Stimme je Account, nicht änderbar, Rücksprung nur auf lokale Pfade).
- Migration `2026-12-21_feedback_polls.sql` (portal: `feedback`, `polls`, `poll_votes`, FKs auf `accounts` mit CASCADE); DataExport + Datenschutz-Vorlage ergänzt. Admin-Menü: „Feedback“ (enthält Umfragen-Link).

## Schiffe & Verteidigung: Werte-Vorlagen je Server (Stand: 12.12.2026)
- **`src/Core/UnitTemplates.php`** ist die EINZIGE Stelle für Schiffs-/Turmwerte eines Servers. `techtree_items` hält für Schiffe/Türme nur noch Grunddaten (Key, Namen, Beschreibung, Voraussetzungen, Sortierung, aktiv); Werte (`build_ticks`, `race_ticks`, `base_cost`, `race_costs`, `stats` inkl. Ziellisten, `race_stats`) stehen je Vorlage in der Portal-Tabelle `unit_templates.data` (`{"units": {key: {...}}, "races": {rasse: {loss_reduction}}}`).
- Server wählt per `server_config.unit_template` (= id, leer/ungültig = „Standard“); Admin → Einstellungen → **Schiffe & Verteidigung** (`AdminUnitsController`, `/admin/units`, Super-Admin, CSRF) oder Server → Kampf.
- **Vordefiniert** (`builtin`, schreibgeschützt, legt `ensure()` beim ersten Aufruf an): `standard` = Snapshot der techtree_items-Werte bei Einführung (= Kampfscript DE 2.0), `balance` („Optimiert (Empfehlung)“) = Standard + Ishtar `loss_reduction` 25 % + Z'tah-ara-Schiffs-HP × 0,92 (Balance-Simulation: Siegquoten 51/47/53/49 % statt 53/27/56/65 %). Eigene Vorlagen nur als Kopie, bearbeitbar, löschbar wenn unbenutzt.
- **Anwenden**: jede Abfrage von Schiffs-/Turmwerten aus techtree_items geht durch `UnitTemplates::overlay($rows)` (Models\Techtree, kt.php, wt.php `recalcAllPoints`, npc.php, FleetDispatcher, Missions::cargoPerShip, NpcCommander), Kampfaufrufe durch `combatConfig($cfg)`. Server-Kontext: `useServer()` in GameController::init, kt/wt/npc je Server, cron.php vor der NPC-KI. Statische Caches (Tarnung, Fracht) sind je Server geschlüsselt. **Neue Leser von Schiffs-/Turmwerten bitte über overlay().** Reine Namensabfragen brauchen es nicht.
- Kampfsimulator: Auswahl „Werte: Vorlage des Servers“ oder eine bestimmte Vorlage. Technologien zeigt Schiffe/Türme nicht mehr (alte Links leiten um, Speichern wird abgelehnt).
- Migration `2026-12-22_unit_templates.sql` (portal). Ein Vorlagenwechsel in laufender Runde ändert auch den Punktewert vorhandener Schiffe (Punkte aus Kosten).

## Betrieb: Backups, Alarmierung, /health (Stand: 13.12.2026)
- **`src/Core/DbBackup.php`**: tägliche Sicherung von Portal-DB + allen Server-DBs als `storage/db-backups/<JJJJMMTT-HHMMSS>/<db>.sql.gz` (reines PHP, ungepuffert, DROP/CREATE + 500er-INSERTs, Endmarke `-- Backup vollständig`; `verify()` prüft jede Datei). Einstellungen in `portal_settings`: `backup_enabled` (1), `backup_time` (04:05), `backup_keep` (14 Läufe), `backup_copy_dir` (optionale Zweitkopie, z. B. NAS-Freigabe).
- `cron/backup.php` (eigener Lock `cron/backup.lock`) läuft im Hintergrund, gestartet von `cron.php` zur `backup_time` (`DbBackup::spawn`) oder per „Jetzt sichern“; schreibt `tick_runs` (type `backup`, server_id 0).
- **`src/Core/Alerts.php`**: Probleme = 3 Fehler in Folge je WT/KT (`tick:<sid>:<typ>`), kein WT seit max(3×Intervall, 15 min) auf aktivem Server mit Ticks (`stall:<sid>`), Backup fehlgeschlagen oder > 26 h alt (`backup`). `evaluate()` minütlich aus cron.php: 🔴 neu, Erinnerung alle 6 h, 🟢 behoben (Zustand `portal_settings.alert_state`). `cronHeartbeat()` (`cron_last_run`): Lücke > 10 min → 🟠. Kanäle: `alert_emails` (Mailer::sendNow), `alert_webhook` (Discord, nur https).
- **`/health`** (index.php, vor Wartung und Session): JSON `status` ok/degraded (200/503), `cron_age_s`, Anzahl Probleme; mit `?token=<health_token>` Details + Version. Für externes Uptime-Monitoring.
- Admin → Einstellungen → Portal → **Backups & Überwachung** (`/admin/ops`, `AdminOpsController`, Super-Admin, CSRF): Kennzahlen, Backup-Einstellungen, Sicherungsliste mit Download (Pfad per Regex geprüft), Wiederherstellung per CLI (`gunzip -c … | mysql …`), Alarm-Kanäle, Testalarm, Health-URL + neuer Token.

## Angriffswarnungen: Mail, Browser-Push, Discord (Stand: 13.12.2026)
- **`src/Core/AttackNotify.php`**: `FleetDispatcher::send` ruft `queueAttack()`, sobald das Ziel einen Angriff **entdeckt** (gleiche Info wie die Spielnachricht, getarnte Schiffe zählen nicht). Nie NPC-Ziele; mit `notify_attack_offline` (Default 1) nur, wenn `players.last_active` älter als `ONLINE_MIN` (5) min. Schreibt nur in `notify_queue` (Portal) – kein Versand im Request des Angreifers. Einschlagszeit = (aktuelles KT-Fenster + ETA) × `kt_interval`.
- `process()` (cron.php jede Minute): bündelt alles Offene je Account zu einer Meldung, höchstens eine je `THROTTLE_MIN` (2) min; `deliver()` schickt an die eingeschalteten Kanäle und schreibt ein Kurzprotokoll in `notify_queue.result`. Gesendete Einträge werden nach 7 Tagen gelöscht.
- Kanäle je Account (`accounts.notify_attack_mail|push|offline`, `notify_discord_webhook`), Karte „⚔ Angriffswarnungen“ in Mein Konto (`AccountController::attackSave/attackTest/pushSubscribe/pushUnsubscribe/pushDelete`). Discord nur `https://(ptb.|canary.)discord(app).com/api/webhooks/…` (`validDiscord`, sonst SSRF).
- **`src/Core/WebPush.php`**: Web Push ohne Bibliothek – VAPID-JWT (ES256, Schlüssel `portal_settings.vapid_private`, beim ersten Aufruf erzeugt) + aes128gcm (RFC 8291). 404/410 vom Push-Dienst löscht das Abo, andere Fehler landen in `push_subscriptions.last_error`. Selbsttest `php tests/webpush_test.php`. Getestet mit echtem Edge-Abo über WNS (Benachrichtigung kam an).
- Browser: `sw.js` im Wurzelverzeichnis (Scope = ganzes Spiel, nur push/notificationclick, kein Cache), `assets/js/push.js` (Abo an/aus je Gerät, max. 10 Geräte). Braucht HTTPS (oder localhost); iPhone/iPad nur als Home-Bildschirm-App.
- Migration `2026-12-24_attack_notify.sql` (portal); DataExport (`push_geraete`, `angriffswarnungen`) und Datenschutz-Vorlage (Abschnitt 7) ergänzt.
- **Weitere Push-Meldungen** (Stand 13.12.2026, nur Browser-Push, je Art einzeln in Mein Konto → „🔔 Benachrichtigungen“): `AttackNotify::PUSH_KINDS` = `battle` (Kampf stattgefunden, `cron/kt.php` nach dem Kampfbericht: Angreifer, Ziel, Verbündete – Ergebnis aus eigener Sicht, Verluste, Kollektoren, Link zum Bericht), `hyperfunk` (HyperfunkController: Direkt/Sektor/Allianz ohne Absender; NpcChatter), `mention` (`Chat::send` → `notifyMentions`: @Name wie chat.js über `Chat::mentioned()`, nur wer den Kanal lesen kann – Sektor, Allianz, Meta inkl. Bündnis, Server, Global über alle offenen Server –, nicht an sich selbst, nicht wer den Schreiber ignoriert außer Allianz/Meta). Spalten `accounts.notify_push_battle|hyperfunk|mention` (Migration `2026-12-29_push_kinds.sql`).
- `AttackNotify::queuePush($db, $slug, $pids, $kind, fn(pid) => [title, body, url])`: lädt Spieler/Accounts gebündelt, nur Menschen mit eingeschalteter Art UND Push-Gerät; „nur wenn ich nicht spiele“ (`notify_attack_offline`) gilt jetzt für ALLE Arten. `process()` arbeitet je Account alle Arten in einem Lauf ab (je Art eine gebündelte Meldung, `tag` = Art-Server), Drossel weiter je Account. Neue Art: in `PUSH_KINDS` + Spalte + Haken-Hinweis in `portal/account.php`.

## Ruhmeshalle / Rundenrückblick (Stand: 13.12.2026)
- **`src/Core/RoundRecap.php`**: `capture($serverId, $db, $reason, $winnerPid)` hält eine Runde in der Portal-DB fest: `round_history` (Server, Rundennr. je Server, Beginn = erster `tick_log`-Eintrag, Ende, WT, Sieger, `data` JSON: Top 25, Allianzen, Sektoren (ohne Sektor 1), Rekorde, größte Schlacht, Summen, Rassenverteilung) + `round_results` (Platzierung jedes Menschen mit `account_id`, FK SET NULL bei Account-Löschung).
- Aufruf: `RoundManager::finishRound` (Sieg, VOR einer Battleround) und `endRoundAndReset` (Grund `reset`, nur wenn diese Runde – Server + Beginn, UNIQUE – noch fehlt). Fehler im Rückblick verhindern nie Rundenende/Reset.
- Rekorde: Kollektoren, erbeutete Kollektoren (`players.collectors_stolen`), Kriegsartefakte, gewonnene Angriffe/abgewehrte Angriffe und größte Schlacht aus `battle_reports` (in 500er-Blöcken, nur `$.attackers` + Verteidiger-`lost_points` per JSON_EXTRACT – der techtree_snapshot wird nicht geladen). NPCs zählen mit (🤖).
- Seiten (`HallOfFameController`, nur angemeldet): `/ruhmeshalle` (Deine Runden, Serverfilter, Rundenkarten), `/ruhmeshalle/{id}` (Sieger, Dein Ergebnis, Zahlen, Rekorde, Rangliste, Allianzen, Sektoren; Super-Admin kann löschen). Link im Portal-Benutzermenü (bewusst nicht im Spielmenü). CSS `.hof-*` in theme.css.
- Migration `2026-12-25_round_history.sql` (portal); DataExport (`ruhmeshalle`) und Datenschutz-Vorlage (Abschnitt 6) ergänzt.

## App-Installation / PWA (Stand: 13.12.2026)
- `manifest.webmanifest` im Wurzelverzeichnis (relative Pfade → funktioniert mit base_path; `start_url` = Portal, `display: standalone`), MIME per `.htaccess` (`AddType application/manifest+json`). Icons `assets/img/icons/icon-{32,180,192,512}.png` (Ausschnitt Sektorraumbasis aus `battle/bg.webp`).
- `src/Views/partials/pwa_head.php` (Manifest, theme-color, Favicon, apple-touch-icon, Apple-Meta) wird in JEDEM `<head>` nach dem viewport-Tag eingebunden: partials/header.php, auth/partials/head.php, game/partials/layout_start.php, game/join.php, 404.php. **Neue eigenständige Seiten bitte auch.**
- Kein Offline-Cache: `sw.js` behandelt nur Push (zeigt jetzt das App-Icon). iPhone/iPad: Push-Warnungen gehen nur als installierte Home-Bildschirm-App. Edge meldet keine Installationsfehler (CDP `Page.getInstallabilityErrors`).

## Zielnotizen (Stand: 13.12.2026)
- **`src/Core/PlayerNotes.php`**: private Notiz eines Spielers zu einem anderen (Server-DB `player_notes`, PK owner+target, max. 500 Zeichen, leer speichern = löschen). Bearbeiten in den Geheimdienstinformationen (`intel?dossier=<id>`, Formular `#notiz` unter dem Spielerstatus, `POST /game/{slug}/intel/note` → `IntelController::saveNote`, mit CSRF).
- `PlayerNotes::badge()` = 📝 mit der Notiz als Tooltip neben dem Namen in Sektoransicht und Sektorstatus (`forOwner` lädt alle Notizen einmal pro Request).
- Bleiben über den Rundenreset erhalten (gleiche Spieler-IDs). PlayerPurge löscht beide Richtungen, DataExport gibt nur die EIGENEN Notizen aus.
- Migration `2026-12-26_player_notes.sql` (server).

## Balance-Auswertung (Stand: 13.12.2026)
- **Tools → Balance** (`/admin/balance?server=&days=0|7|30&who=all|human|npc&refresh=1`, `AdminBalanceController`, Super-Admin alle Server, Server-Admin seine). Regeln/Rechnung in **`src/Core/BalanceStats.php`**, Cache 5 min in `storage/cache/balance_<sid>_<days>_<who>.json`. Filter `WHO`: „Mit Menschen“ = Angreifer, Ziel oder Verteidiger ist ein Mensch.
- Quelle: `battle_reports` der laufenden Runde in 500er-Blöcken, nur `$.attackers` und die nötigen `$.defender.*`-Teile per JSON_EXTRACT (nie den techtree_snapshot). 300 Berichte ≈ 0,5 s.
- Kennzahlen: je Rasse Angriffe/Siegquote, Verteidigungen/Haltequote, Effizienz (vernichtete ÷ eigene verlorene Punkte, vernichtete Punkte bei mehreren Angreifern gleich verteilt), Ø HP-Verlust, erbeutete Kollektoren; Matrix Angreifer- × Zielrasse; Paarungen Mensch/NPC; Schiffsklassen im Angriff/in der Verteidigung und Türme (eingesetzt/verloren); Flottenzusammensetzung der Menschen je Rasse (Anteil am Flottenpunktwert, Scores über `UnitTemplates::overlay`).
- Einfärbung: Siegquote ≥ 65 % grün / ≤ 35 % rot, Effizienz ≥ 1,5 / ≤ 0,67; unter 20 Kämpfen grau.
- Türme liegen im Techtree unter Kategorie **`defenses`** (nicht `defense`).

## Server-Reihenfolge (Stand: 13.12.2026)
- `servers.sort_order` (Migration `2026-12-27_server_sort.sql`, nummeriert Bestand je Typ nach Name in 10er-Schritten). `Server::all()`/`allForAdmin()` sortieren Produktiv vor Dev, dann `sort_order`, dann Name → gilt für Admin-Dashboard und Portalübersicht (die filtert nur nach Typ). Neue Server landen am Ende ihres Typs.
- Admin → Server (nur Super-Admin): Griff ⠿ in der ersten Spalte, Pointer-Drag (auch Touch), Verschieben nur innerhalb desselben Typs. Speichern sofort per `POST /admin/servers/order` (`AdminController::serverOrder`, CSRF, JSON) → `Server::saveOrder($type, $ids)` prüft, dass genau alle Server des Typs übergeben werden.

## Kommandanten-Erfahrung (Original komatt/komdef/defenseexp, Stand: 13.12.2026)
- **`src/Core/Commander.php`** ist die EINZIGE Stelle für die Regeln: `level()` (= Original getfleetlevel, 24 Omega … 1 Alpha), `bonus()`, `rank()`, `nextThreshold()`, `table()`, `xpFromLosses()`, Laden/Gutschreiben.
- Je Flotte (Slot 0–3) Angriffs- und Verteidigungserfahrung in der Server-Tabelle `fleet_xp(player_id, slot_number, att_xp, def_xp)` – gehört zum Slot, nicht zu den Schiffen (bleibt bei Umstellung und Vernichtung; `fleets`-Zeilen werden bei Vernichtung gelöscht, deshalb eigene Tabelle). Türme: `players.defense_xp`. Alte unbenutzte Spalten `commander_att_xp/def_xp` entfernt.
- Gutschrift in `cron/kt.php` Schritt 7b: Erfahrung = Σ eigene im Kampf zerstörte Einheiten × Punktewert (eigene Rasse) ÷ 100, je Klasse abgerundet aufaddiert wie im Original. Angreifer → Angriff der Flotte; Ziel → Verteidigung je Slot nach Verlustaufteilung (`splitBlocked`); Verbündete → Verteidigung ihres Slots; Türme → `defense_xp` (Planetarer Schild senkt Turmverluste und damit Erfahrung). Verbrauchte Transmitter zählen nicht. Bericht: `attackers[].exp`, `defender.exp[pid]`, `defender.tower_exp` → „Erfahrung +X“ / „Turmerfahrung +X“ unter „Dein Ergebnis“.
- Formationsschwellen: i × (i−1) × 30.000 + 30.000 (Psi 30.000, Chi 90.000 … Alpha 15.210.000).
- Militär: Zeile „Kommandant“ in der Flottentabelle (⚔ Angriff ab Flotte 1, 🛡 Verteidigung, Tooltip mit Erfahrung + nächster Schwelle), aufklappbare Karte „🎖 Kommandanten & Formationen“ mit Erklärung, Turmformation und Tabelle.
- Rundenreset leert `fleet_xp` und `defense_xp`; PlayerPurge/DataExport kennen `fleet_xp`. Migration `2026-12-28_commander_xp.sql` (server).
- Nicht übernommen: Spezialisierungen (+10 % / +50 % EP, −1 KT Rückruf), Erfahrung als Zufallsgeschenk im WT, aus Artefakten/Allianzgeschenken. NPC-Simulation (`NpcCommander`) rechnet ohne Erfahrung.

## Rückreise nach Rückruf (geprüft 13.12.2026)
- `FleetDispatcher::recall`: unterwegs → Rückreise = bereits geflogene KT (`ticks_total − arrives_in_ticks`), vor dem ersten KT sofort daheim, verteidigend → volle Strecke. Identisch mit de_2.0 (`zeit = gesrzeit − zeit`; nur die nicht übernommene Spezialisierung spec5 zieht 1 KT ab). Live geprüft (sde, 8 Rückrufe): geflogene KT = Rückreise-KT, auch in Echtzeit symmetrisch.

## Allianzprojekte, Kasse, Aufgaben, Geschenk, Chronik (Original ally_bldg/ally_finance/wt_allyjobs/ally_dailygift/ally_history, Stand: 13.12.2026)
- **`src/Core/AllianceProjects.php`** ist die EINZIGE Stelle für die Regeln. Server-Option `alliance_projects_enabled` (Default 1, Admin → Server → Allgemein) schaltet alles ab, auch den Kampfbonus. Allianzseite: Tabs „Projekte“, „Kasse“, „Chronik“ + Karten „Allianzaufgabe“ / „Tägliches Allianzgeschenk“ unter der Übersicht (`game/partials/alliance_ap.php`, CSS `.ap-*`). Aktionen in `AllianceController` (deposit, treasuryGoal, treasuryRemind, buildProject, convert, claimGift; alle mit CSRF über `apStart`).
- **Kasse**: Mitglieder zahlen Tronic ein (`alliances.tronic_depot`, je Mitglied `alliance_members.tronic_paid`). Leader/Co-Leader setzen ein Zahlungsziel je Mitglied (`tronic_goal`) und mahnen per Systemnachricht.
- **Allianzartefakte** (`alliances.artifacts`): alle `alliance_artifact_interval_wt` (96) WT +1 für jede Allianz, +1 je erfüllter Aufgabe, +1…4 je abgeholtem Tagesgeschenk.
- **Projekte** (`alliance_projects`, `PROJECTS`): Stufe n kostet Artefaktpreis × n + Tronicpreis × n aus der Kasse, bauen dürfen Leader/Co-Leader, +10 Relevanz je Ausbau, Chronik + Nachricht an alle. Sektorraumbasis (Voraussetzung), Leitzentrale Feuroka (+1 % Feuerkraft/Stufe, max 10), Bloroka (+1 % EMP/Stufe, max 10), Diplomatiezentrum (2 %/Stufe der Leitzentralen jedes Bündnispartners, max 50), Notfallrohstoffkonverter (Verlust 50 − Stufe %, Wert M1:D2:I3:E4, im Projekte-Tab), Kollektorensynthetisierer (jeder Ausbau: alle aktuellen Mitglieder +1 Kollektor). Nicht übernommen: Projekte 2/5/7/8 (Systeme, die es hier nicht gibt), Item-Kosten.
- **Abweichung**: Im Original wirken die Leitzentralen nur im Feldzug. Hier wirken sie im **Systemkampf** auf Schiffe (nicht Türme), Angriff und Verteidigung: `AllianceProjects::combatBonus()` → kt.php setzt `ally_fire`/`ally_emp` an Angreifer und Verteidigergruppen, `CombatEngine` multipliziert mit (1 + Kommandant + Allianz), je max. 50 %. `tests/combat_original_test.php` bleibt unberührt (ohne Bonus).
- **Aufgaben** (Spalten `job_*` an `alliances`, `JOBS`): Rotation Kollektoren bauen → erobern → Punkte erhöhen → Missionen starten → Kriegsartefakte, je 480 WT. Ziele in `jobGoal` (Kollektoren bauen: 25 × max(5, Mitglieder) × (1 − min(0,8, WT/20.000)), min 25 – das Original nutzt den Rundenfortschritt, den es hier nicht gibt). Zähler-Hooks `jobCount()`: wt.php (fertige Kollektoren), kt.php (Kollektorraub, Kriegsartefakte), `Missions::start`; „Punkte“ wird live aus der Summe gelesen. `processWT()` (wt.php Schritt 5b, nach den Punkten): erfüllt → +100 + ⌊Rest-WT/10⌉ Relevanz und 1 Artefakt; abgelaufen → nächste Aufgabe ohne Belohnung. Nicht übernommen: DX-NPC- und Artefaktfusions-Aufgaben.
- **Tagesgeschenk** (`players.ally_gift_day`, einmal je Kalendertag, bedingtes UPDATE): Stufe nach Relevanz (0/1000/…/5000) → Tronic Stufe+1, 1 Kriegsartefakt, (Stufe+1) × 1000 Turmerfahrung (`defense_xp`), Allianzartefakte 1/2/2/3/3/4. Nicht übernommen: Spielerartefakte, Titankerne, Auktionen.
- **Chronik** (`alliance_history`): Gründung, Beitritt, Austritt, Rauswurf, Bündnis/Krieg/Frieden, Projekte, Aufgaben.
- Auflösen, PlayerPurge (Auflösung) und Rundenreset leeren `alliance_projects`/`alliance_history`. Migration `2026-12-30_alliance_projects.sql` (server).

## NPC-Schwierigkeit (Stand: 15.12.2026)
- Server-Option `npc_difficulty` easy|normal|hard (Default `normal` = Verhalten davor), Werte EINZIG in `NpcProfile::DIFFICULTY` / `difficulty($cfg)`. Keine Boni auf Kampfwerte oder Ertrag, nur anderes Verhalten: Ausgabeanteil je Schiffsauftrag, auf „Schwer“ Türme mit 10 % der Vorräte im Mischungsverhältnis der Mindestbestände (`npcBuildDefense` Phase 2a), Schwelle und Ziel der Sektorhilfe, Gewicht der Vergeltung, Abklingzeit (auf „Schwer“ × 0,4, wenn ein Mensch den NPC in 72 h angegriffen hat). Neulingsschutz, Tageslimit, Punkte- und Simulationsprüfung gelten immer.
- Umschalten auf „Schwer“ mitten in der Runde: NPCs verbauen gehortete Vorräte, Flotten und Türme wachsen sprunghaft.

## Späteinsteigerbonus (Original rpc.php, Stand: 15.12.2026)
- **`src/Core/LateJoin.php`**: beim Beitritt (`GameController::joinPost`, nur Menschen) einmalig Grundertrag (`base_income_*`) × (WT − 1) × `late_join_pct` % (20 = Original, 0 = aus), höchstens `late_join_max_wt` (40.000) WT. Systemnachricht „🎁 Späteinsteigerbonus“, Hinweis mit Betrag auf der Beitrittsseite. Nicht rückwirkend. Einstellungen in Admin → Server → Startressourcen.
