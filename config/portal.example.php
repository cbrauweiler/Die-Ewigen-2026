<?php
/**
 * DIE EWIGEN – Portal Konfiguration
 * Zentrale Einstellungen für das Portal (nicht pro-Server)
 *
 * VORLAGE: nach config/portal.php kopieren und Werte anpassen.
 * config/portal.php ist per .gitignore ausgeschlossen.
 */

return [

    // -------------------------------------------------------------------------
    // Datenbank – Portal DB
    // -------------------------------------------------------------------------
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'die-ewigen',
        'user'    => 'CHANGE_ME',
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    // -------------------------------------------------------------------------
    // Session
    // -------------------------------------------------------------------------
    'session' => [
        'name'            => 'DE_PORTAL',
        'lifetime'        => 60 * 60 * 24 * 7,   // 7 Tage in Sekunden
        'secure'          => false,                // true wenn HTTPS
        'httponly'        => true,
        'samesite'        => 'Lax',
    ],

    // -------------------------------------------------------------------------
    // Allgemein
    // -------------------------------------------------------------------------
    'app' => [
        'name'     => 'Die Ewigen',
        'url'      => 'https://example.com',          // Keine trailing slash
        'debug'    => false,                       // false auf Produktivserver
        'timezone' => 'Europe/Berlin',
        // Unterordner-Betrieb: Pfad angeben wenn das Projekt nicht im DocRoot liegt
        // Lokal:      '/Projekte/Die-Ewigen'
        // Produktion: ''
        'base_path' => '',
    ],

    // -------------------------------------------------------------------------
    // Passwort-Anforderungen
    // -------------------------------------------------------------------------
    'password' => [
        'min_length' => 8,
        'algorithm'  => PASSWORD_BCRYPT,
        'cost'       => 12,
    ],

    // -------------------------------------------------------------------------
    // Registrierung
    // -------------------------------------------------------------------------
    'registration' => [
        'open'           => true,   // false = niemand kann sich registrieren
        'email_verify'   => false,  // true = E-Mail-Bestätigung erforderlich
    ],

];
