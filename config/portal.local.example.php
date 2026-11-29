<?php
/**
 * DIE EWIGEN – Lokale Konfiguration (Vorlage)
 *
 * Wird normalerweise vom Web-Installer (install/web_install.php) erzeugt.
 * Manuell: nach config/portal.local.php kopieren und anpassen.
 * Es müssen nur Werte drinstehen, die von config/portal.php abweichen.
 * config/portal.local.php ist per .gitignore ausgeschlossen.
 */

return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'die-ewigen',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],
    'app' => [
        'url'       => 'https://example.com',   // Keine trailing slash
        'base_path' => '',                      // Unterordner, z.B. '/Projekte/Die-Ewigen'
        'debug'     => false,
    ],
    'session' => [
        'secure' => true,                       // bei HTTPS
    ],
    // Optional: Zugriffstoken für Update-Prüfung bei privaten Repos
    // 'update' => ['token' => 'ghp_…'],
];
