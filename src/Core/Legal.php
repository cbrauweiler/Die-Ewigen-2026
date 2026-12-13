<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Legal – Impressum und Datenschutzerklärung (Texte in portal_settings, Admin → Rechtliches).
 *
 * Einfaches, sicheres Textformat (kein HTML):
 *   ## Überschrift    ### Unterüberschrift    - Listenpunkt
 *   Leerzeile = neuer Absatz, einfacher Zeilenumbruch bleibt erhalten,
 *   **fett**, URLs und E-Mail-Adressen werden automatisch verlinkt.
 */
final class Legal
{
    public const PAGES = [
        'impressum'   => ['key' => 'legal_impressum', 'title' => 'Impressum'],
        'datenschutz' => ['key' => 'legal_privacy',   'title' => 'Datenschutzerklärung'],
    ];

    public static function text(string $page): string
    {
        $def = self::PAGES[$page] ?? null;
        return $def ? trim((string)Settings::get($def['key'], '')) : '';
    }

    public static function hasImpressum(): bool { return self::text('impressum') !== ''; }
    public static function hasPrivacy(): bool   { return self::text('datenschutz') !== ''; }

    /** Text → HTML (alles escaped, nur die Mini-Syntax wird umgesetzt). */
    public static function render(string $text): string
    {
        $text  = str_replace(["\r\n", "\r"], "\n", trim($text));
        $html  = '';
        foreach (preg_split('/\n{2,}/', $text) as $block) {
            $lines = explode("\n", trim($block));
            if (preg_match('/^(#{2,3})\s+(.+)$/', $lines[0], $m)) {
                $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
                $html .= "<$tag>" . self::inline($m[2]) . "</$tag>\n";
                array_shift($lines);
                if (!$lines) continue;
            }
            if (count(array_filter($lines, fn($l) => preg_match('/^\s*[-*]\s+/', $l))) === count($lines)) {
                $html .= '<ul>';
                foreach ($lines as $l) $html .= '<li>' . self::inline(preg_replace('/^\s*[-*]\s+/', '', $l)) . '</li>';
                $html .= "</ul>\n";
                continue;
            }
            $html .= '<p>' . implode("<br>\n", array_map([self::class, 'inline'], $lines)) . "</p>\n";
        }
        return $html;
    }

    private static function inline(string $s): string
    {
        $s = htmlspecialchars($s, ENT_QUOTES);
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace_callback('~\bhttps?://[^\s<]+[^\s<.,;:!?)]~i',
            fn($m) => '<a href="' . $m[0] . '" target="_blank" rel="noopener">' . $m[0] . '</a>', $s);
        $s = preg_replace('/(?<![\w.\/-])([\w.+-]+@[\w-]+(?:\.[\w-]+)+)/', '<a href="mailto:$1">$1</a>', $s);
        return $s;
    }

    /** Vorlage Impressum (Platzhalter in eckigen Klammern). */
    public static function templateImpressum(): string
    {
        return <<<TXT
## Angaben gemäß § 5 DDG

[Vorname Nachname]
[Straße Hausnummer]
[PLZ Ort]

## Kontakt

E-Mail: [kontakt@example.org]

## Verantwortlich für den Inhalt nach § 18 Abs. 2 MStV

[Vorname Nachname], Anschrift wie oben

## Hinweis

Die Ewigen 2026 ist ein nicht-kommerzielles Fanprojekt und Nachbau des Browsergames „Die Ewigen“. Der Quellcode ist öffentlich.
TXT;
    }

    /**
     * Vorlage Datenschutzerklärung – beschreibt, was diese Software tatsächlich verarbeitet.
     * Muss vom Betreiber geprüft und um seine Angaben (Verantwortlicher, Hoster) ergänzt werden.
     */
    public static function templatePrivacy(): string
    {
        return <<<TXT
## 1. Verantwortlicher

[Vorname Nachname]
[Anschrift]
E-Mail: [kontakt@example.org]

## 2. Überblick

Wir verarbeiten personenbezogene Daten nur, soweit das für den Betrieb des Spiels nötig ist. Es gibt keine Werbung, kein Tracking, keine Analyse-Dienste und keine eingebundenen Inhalte Dritter. Schriftarten und alle anderen Dateien werden von unserem eigenen Server geladen.

## 3. Hosting und Server-Logfiles

Die Seite wird bei [Hoster, Anschrift] betrieben. Beim Aufruf speichert der Webserver technisch notwendige Zugriffsdaten (IP-Adresse, Zeitpunkt, aufgerufene Adresse, Browserkennung). Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO (sicherer Betrieb). [Speicherdauer der Logfiles beim Hoster]

## 4. Benutzerkonto

Für die Registrierung brauchen wir einen Benutzernamen und eine E-Mail-Adresse. Die E-Mail-Adresse bestätigst du über einen Link (Double-Opt-In); danach schicken wir dir dein Passwort. Passwörter speichern wir nur als Hash. Rechtsgrundlage ist Art. 6 Abs. 1 lit. b DSGVO (Nutzungsvertrag). Nicht bestätigte Registrierungen löschen wir nach 48 Stunden automatisch.

Optional kannst du eine Zwei-Faktor-Anmeldung (Authenticator-App) oder Passkeys einrichten. Dafür speichern wir das geheime Schlüsselmaterial der App bzw. den öffentlichen Schlüssel des Passkeys – biometrische Daten erhalten wir dabei nie.

## 5. Anmeldung, Sitzungen und Sicherheitsprotokoll

Für die Anmeldung setzen wir ein technisch notwendiges Sitzungs-Cookie (DE_PORTAL, Laufzeit 7 Tage). Zu jeder Sitzung speichern wir IP-Adresse und Browserkennung, um Missbrauch zu erkennen. Wichtige Kontoaktionen (Anmeldung, Änderungen, Spielaktionen) protokollieren wir mit IP-Adresse und Browserkennung. IP-Adressen und Browserkennungen in diesem Protokoll werden nach [90] Tagen gelöscht. Rechtsgrundlage ist Art. 6 Abs. 1 lit. f DSGVO.

Im Browser speichert das Spiel außerdem Einstellungen des Chats (z. B. Filter, gelesen-Stand) im lokalen Speicher (localStorage). Diese Daten verlassen dein Gerät nicht.

## 6. Spielinhalte, Chat und Nachrichten

Alles, was du im Spiel tust oder schreibst (Spielstand, Hyperfunk-Nachrichten, Chat, Allianzdaten), speichern wir, um das Spiel bereitzustellen. Chatnachrichten werden nach 14 Tagen gelöscht, Spielstände beim Rundenende zurückgesetzt. Für deine Statistikseite speichern wir außerdem, in welchen Stunden du im Spiel aktiv warst (sichtbar für dich und zur Missbrauchserkennung für Admins und Supporter), sowie alle 6 Stunden deine Punkte und Kollektoren; beides wird beim Rundenende gelöscht. Zum Schutz vor automatisierten Programmen (Bots) werten wir die Zeitpunkte deiner Seitenaufrufe während der Sitzung und deine aktiven Stunden aus; bei Verdacht bitten wir um eine Captcha-Eingabe. Gespeichert werden je Stunde die Zahl der Seitenaufrufe, die höchste Zahl pro Minute und wie gleichmäßig die Abstände waren, sowie Anlass, Zeitpunkt und Fehlversuche einer Prüfung (Admins und Supporter sehen sie zur Missbrauchserkennung), gelöscht beim Rundenende (Art. 6 Abs. 1 lit. f DSGVO, fairer Spielbetrieb). Admins und Supporter können Nachrichten bei Verdacht auf Regelverstöße einsehen und regelwidrige Inhalte entfernen. Über das Feedback-Formular gesendete Meldungen speichern wir mit Betreff, Text, der aufgerufenen Spielseite und der Browserkennung, um Fehler nachzuvollziehen und dir zu antworten; bei Umfragen speichern wir deine Antwort, Ergebnisse werden nur zusammengefasst angezeigt. Beides wird mit deinem Account gelöscht. Am Ende jeder Runde halten wir in der Ruhmeshalle (für angemeldete Nutzer sichtbar) die Rangliste mit Spielernamen, Rasse, Allianz, Punkten und Kollektoren sowie Rekorde aus den Kampfberichten fest; zu deinem Account speichern wir deine Platzierung, damit du deine Runden siehst. Löschst du deinen Account, wird diese Zuordnung entfernt, der Spielername bleibt als Teil der Rundengeschichte stehen (Art. 6 Abs. 1 lit. f DSGVO).

## 7. E-Mails und Newsletter

Wir schicken dir E-Mails, die für dein Konto nötig sind (Bestätigung, Passwort, Sicherheit). Newsletter und Erinnerungen an neue Runden schicken wir nur, wenn du sie in deinem Konto einschaltest (Art. 6 Abs. 1 lit. a DSGVO). Jede dieser Mails enthält einen Abmeldelink; du kannst die Einwilligung jederzeit in „Mein Konto“ widerrufen. Für den Versand nutzen wir [E-Mail-Anbieter / eigener Mailserver].

Angriffswarnungen (E-Mail, Browser-Push, Discord) und weitere Push-Meldungen (Kampfergebnis, neue Hyperfunk-Nachricht mit Betreff und Textauszug, Erwähnung im Chat mit Textauszug) gibt es nur, wenn du sie in „Mein Konto“ einschaltest (Art. 6 Abs. 1 lit. a DSGVO). Für Browser-Push speichern wir je Gerät die vom Browser erzeugte Zustelladresse mit Schlüssel und die Browserkennung; die Meldung wird verschlüsselt über den Push-Dienst deines Browserherstellers (z. B. Google, Mozilla, Apple, Microsoft) zugestellt. Für Discord speichern wir die von dir eingetragene Webhook-Adresse; die Meldung geht dann an Discord. Versendete Meldungen bewahren wir 7 Tage auf. Abschalten oder Gerät entfernen kannst du jederzeit in „Mein Konto“.

## 8. Deine Rechte

Du hast das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch (Art. 15–21 DSGVO). In „Mein Konto“ kannst du jederzeit einen vollständigen Datenauszug herunterladen und dein Konto selbst löschen. Außerdem kannst du dich bei einer Datenschutz-Aufsichtsbehörde beschweren.

## 9. Speicherdauer

Wir speichern deine Daten, solange dein Konto besteht. Löschst du dein Konto, entfernen wir Konto und Spielerdaten auf allen Servern sofort.

Stand: [Datum]
TXT;
    }
}
