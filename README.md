# Die Ewigen 2026

Rebuild des Browsergames „Die Ewigen“ – PHP 8.1+ (ohne Framework), MySQL/MariaDB, Vanilla JS.

![Übersicht eines Ewigen-Spielers](docs/screenshots/uebersicht-ewige.webp)

## Das Spiel

**Die Ewigen** ist ein rundenbasiertes Weltraum-Strategiespiel im Browser. Jeder Spieler
führt ein Sternensystem in einem Sektor der Galaxie. Er baut es aus, stellt Flotten auf und
kämpft mit und gegen die anderen Systeme um die Vorherrschaft. Das Vorbild ist das gleichnamige
Spiel; Regeln wie Kampfberechnung, Kollektorkosten, Geheimdienst und Missionen sind nach dem
Original (de_2.0) nachgebaut.

- **Zeit läuft in Ticks.** Alle paar Minuten kommt ein Wirtschaftstick (WT): Er bringt Rohstoffe
  und schließt Bauaufträge ab. Seltener folgt ein Kampftick (KT), in dem Flotten fliegen und
  Kämpfe stattfinden. Das Spiel läuft also auch weiter, wenn niemand eingeloggt ist.
- **Wirtschaft.** Kollektoren erzeugen Energie. Umwandler machen daraus die fünf Rohstoffe
  Multiplex, Dyharra, Iradium, Eternium und Tronic. Gebäude und Forschungen schalten neue
  Schiffe, Türme und Fähigkeiten frei.
- **Militär.** Es gibt sechs Schiffsklassen vom Jäger bis zum Schlachtschiff, dazu
  Transmitterschiffe, die gegnerische Kollektoren erbeuten. Fünf Turmarten sichern die
  Verteidigung. Jeder Spieler hat drei Flotten, die angreifen, Verbündete verteidigen oder auf
  Mission gehen. Kampfberichte zeigen Verluste, gelähmte Einheiten und Beute.
- **Geheimdienst.** Sonden liefern Berichte über Schiffe, Türme und Rohstoffe eines Ziels.
  Agenten spionieren Flottenbefehle und Technologien aus oder sabotieren Kollektoren, Werft und
  Missionen.
- **Sektoren & Politik.** Neue Spieler beginnen geschützt im Startsektor. Mit wachsender Stärke
  ziehen sie in einen eigenen Sektor um. Dort wählen die Bewohner einen Sektorkommandanten,
  bauen gemeinsam Sektorgebäude und eine Sektorflotte und jagen wandernde Artefakte.
- **Allianzen.** Spieler schließen sich zu Allianzen zusammen, schließen Bündnisse oder erklären
  Kriege. Allianzleiter sehen die Flotten aller Mitglieder.
- **Kommunikation.** Per Hyperfunk schreiben sich Spieler Nachrichten. Ein Live-Chat hat die
  Kanäle Sektor, Allianz, Server und Global; der globale Kanal verbindet alle Server.
- **Runden.** Wer die Zielpunktzahl erreicht, wird zum „Erhabenen“. Hält er den Titel als
  Bester lange genug, gewinnt er die Runde. Danach startet eine neue Runde, wahlweise mit Rasse und Namen aus den Optionen.
- **NPCs.** Computergesteuerte Spieler mit eigener Persönlichkeit und eigenem Tagesrhythmus füllen
  die Galaxie. Sie bauen auf, verteidigen ihren Sektor, greifen an und funken dabei im Hyperfunk.

### Die vier Rassen

| Rasse | Spielweise |
|---|---|
| **Ewige** | Ausgewogen in allen Bereichen, ideal für Einsteiger. |
| **Ishtar** | Händler: starke Produktion und Verteidigung, schwächerer Angriff. |
| **K'Tharr** | Krieger: überlegene Kampfkraft, aber schwache Verteidigung und teure Forschung. |
| **Z'tah-ara** | Meister von Geheimdienst und Forschung, militärisch unterdurchschnittlich. |

Jede Rasse hat eigene Schiffs- und Gebäudenamen, eigene Kampfwerte und ein eigenes Farbschema.

## Screenshots

| | |
|---|---|
| ![Sektoransicht (Ishtar)](docs/screenshots/sektor-ishtar.webp) **Sektor** – Nachbarn, Punkte, Aktionen (Ishtar) | ![Militär (K'Tharr)](docs/screenshots/militaer-ktharr.webp) **Militär** – drei Flotten, eine davon im Angriffsflug (K'Tharr) |
| ![Kampfbericht (K'Tharr)](docs/screenshots/kampfbericht-ktharr.webp) **Kampfbericht** – Verluste, gelähmte Einheiten, erbeutete Kollektoren (K'Tharr) | ![Sondenbericht (Ishtar)](docs/screenshots/sondenbericht-ishtar.webp) **Geheimdienst** – Sondenbericht mit Veränderung seit dem letzten Bericht (Ishtar) |
| ![Forschung (Z'tah-ara)](docs/screenshots/forschung-ztahara.webp) **Forschung** – rassenspezifische Technologien (Z'tah-ara) | ![Produktion (K'Tharr)](docs/screenshots/produktion-ktharr.webp) **Produktion** – Schiffsbau mit Kosten, Bauzeit und Trägerkapazität (K'Tharr) |
| ![Ressourcen (Ewige)](docs/screenshots/ressourcen-ewige.webp) **Ressourcen** – Kollektoren und Energieverteilung (Ewige) | ![Allianzflotten (Ewige)](docs/screenshots/allianzflotten-ewige.webp) **Allianz** – Flotten aller Mitglieder auf einen Blick (Ewige) |
| ![Rangliste (Z'tah-ara)](docs/screenshots/rangliste-ztahara.webp) **Rangliste** – Spieler, Sektoren und Allianzen (Z'tah-ara) | ![Live-Chat (Ishtar)](docs/screenshots/chat-ishtar.webp) **Live-Chat** – Sektor, Allianz, Server und Global in einem Verlauf (Ishtar) |

**Mobil:** Unten sitzt eine App-Leiste mit Menü, Chat (mit Zähler für neue Nachrichten) und Neu laden.

<p>
  <img src="docs/screenshots/mobil-ewige.webp" alt="Mobile Übersicht (Ewige)" width="300">
  &nbsp;
  <img src="docs/screenshots/mobil-chat-ktharr.webp" alt="Mobiler Chat (K'Tharr)" width="300">
</p>

<sub>Die Screenshots stammen von einem lokalen Demo-Server mit NPCs; Namen und Zahlen sind erfunden.</sub>

## Installation

1. Code auf den Webserver kopieren (Apache mit `mod_rewrite`; DocRoot oder Unterordner).
2. `https://<host>/<pfad>/install/web_install.php` aufrufen – bzw. einfach die Startseite,
   sie leitet bei fehlender Konfiguration automatisch zum Installer weiter.
3. Der Installer prüft die Voraussetzungen, legt die Portal-DB an, erstellt den ersten
   Super-Admin, schreibt `config/portal.local.php` und sperrt sich mit `config/install.lock`.
4. Cronjob einrichten (jede Minute): `* * * * * php /pfad/zu/die-ewigen/cron/cron.php`

CLI-Alternative: `config/portal.local.example.php` → `config/portal.local.php` anpassen,
dann `php install/install.php`.

## Konfiguration

| Datei | Im Repo | Inhalt |
|---|---|---|
| `config/portal.php` | ja | Defaults & Spielregeln, **keine Zugangsdaten** |
| `config/portal.local.php` | nein | DB-Zugang, URL, Basis-Pfad, Debug – überschreibt die Defaults |
| Umgebungsvariablen `DE_*` | – | z.B. Docker: `DE_DB_HOST`, `DE_DB_USER`, `DE_DB_PASS`, … (haben Vorrang) |

Alle Variablen sind im Kopf von `config/portal.php` dokumentiert.

## Updates

Unter **Server-Admin → System & Updates** (nur Super-Admin):

- prüft das neueste Release des eingestellten Repositorys (Default: dieses Repo),
- lädt es herunter, sichert überschriebene Dateien nach `storage/backups/`,
  spielt die Dateien ein und führt danach die DB-Migrationen aus – mit Wartungsmodus.

`config/portal.local.php`, `storage/`, Logs und DB-Dumps werden dabei nie angefasst.
Git-Checkouts aktualisiert man per `git pull` (der Web-Updater ist dort gesperrt).

**Forks:** Repository-URL im Admin-Panel auf das eigene Repo ändern – unterstützt werden
GitHub und Gitea/Forgejo. Releases werden anonym abgefragt, das Repository muss also öffentlich sein.

## Release erstellen

```bash
# 1. VERSION anpassen, committen
echo 1.1.0 > VERSION && git commit -am "Release 1.1.0"
# 2. Tag pushen – GitHub Actions baut das ZIP und veröffentlicht das Release
git tag v1.1.0 && git push origin main v1.1.0
```

Der Workflow (`.github/workflows/release.yml`) bricht ab, wenn Tag und `VERSION` nicht übereinstimmen.

## Datenbank-Migrationen

Neue Datei unter `install/migrations/YYYY-MM-DD_beschreibung.sql` mit Kopfzeile

```sql
-- @target: portal     -- oder: server (läuft auf jeder Server-DB)
```

Zusätzlich die Änderung in `install/portal_schema.sql` bzw. `install/server_schema.sql`
nachziehen – frische Installationen und neue Server markieren vorhandene Migrationen als erledigt.
Jede DB führt ihren Stand in der Tabelle `schema_migrations`.
