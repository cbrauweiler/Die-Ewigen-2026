# Die Ewigen 2026

Rebuild des Browsergames „Die Ewigen“ – PHP 8.1+ (ohne Framework), MySQL/MariaDB, Vanilla JS.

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
GitHub und Gitea/Forgejo. Für private Repos ein Lese-Token hinterlegen (Admin-Panel oder
`'update' => ['token' => '…']` in `config/portal.local.php` bzw. `DE_UPDATE_TOKEN`).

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
