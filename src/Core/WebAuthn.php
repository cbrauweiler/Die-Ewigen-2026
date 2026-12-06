<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * WebAuthn – Passkeys ohne externe Bibliothek.
 *
 * Unterstützt ES256 (-7) und RS256 (-257), Attestation "none" (wir vertrauen dem
 * Authenticator nicht über ein Zertifikat, sondern speichern nur den öffentlichen
 * Schlüssel). Passkeys sind "discoverable" (Anmeldung ohne Benutzernamen).
 *
 * Ablauf: options*() erzeugt die Challenge (Session), der Browser ruft
 * navigator.credentials.create/get, verify*() prüft das Ergebnis.
 * Relying Party = Host der konfigurierten öffentlichen Adresse (site_url),
 * sonst der Host des Requests.
 */
final class WebAuthn
{
    // -------------------------------------------------------------------------
    // Relying Party
    // -------------------------------------------------------------------------

    /** Erwarteter Origin (scheme://host[:port]). */
    public static function origin(): string
    {
        $site = Mailer::config()['site_url'];
        if ($site !== '') {
            $p = parse_url($site);
            if (!empty($p['host'])) {
                return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
            }
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    public static function rpId(): string
    {
        return (string)parse_url(self::origin(), PHP_URL_HOST);
    }

    /** Passkeys nur über HTTPS (oder localhost), und nie mit IP-Adresse als RP-ID. */
    public static function available(): bool
    {
        $o = self::origin();
        $host = self::rpId();
        if (filter_var($host, FILTER_VALIDATE_IP)) return false;
        return str_starts_with($o, 'https://') || $host === 'localhost';
    }

    // -------------------------------------------------------------------------
    // Registrierung
    // -------------------------------------------------------------------------

    public static function registrationOptions(array $account, array $existingIds): array
    {
        $challenge = random_bytes(32);
        $_SESSION['webauthn'] = ['type' => 'create', 'challenge' => self::b64u($challenge), 'at' => time()];
        return [
            'challenge' => self::b64u($challenge),
            'rp'        => ['name' => 'Die Ewigen', 'id' => self::rpId()],
            'user'      => [
                'id'          => self::b64u('de-account-' . $account['id']),
                'name'        => $account['username'],
                'displayName' => $account['username'],
            ],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout'          => 120000,
            'attestation'      => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred'],
            'excludeCredentials' => array_map(fn($id) => ['type' => 'public-key', 'id' => $id], $existingIds),
        ];
    }

    /**
     * @param array $resp {clientDataJSON, attestationObject} base64url
     * @return array{credential_id: string, public_key: string, sign_count: int}
     */
    public static function verifyRegistration(array $resp): array
    {
        $state = self::takeState('create');
        $clientData = self::checkClientData((string)($resp['clientDataJSON'] ?? ''), 'webauthn.create', $state['challenge']);
        unset($clientData);

        $att = Cbor::decode(self::b64uDecode((string)($resp['attestationObject'] ?? '')));
        if (!is_array($att) || !isset($att['authData'])) throw new \RuntimeException('Ungültige Attestation.');
        $auth = self::parseAuthData($att['authData'], true);
        if (!$auth['credentialId'] || !$auth['cose']) throw new \RuntimeException('Kein Schlüssel im Passkey.');

        return [
            'credential_id' => self::b64u($auth['credentialId']),
            'public_key'    => self::coseToPem($auth['cose']),
            'sign_count'    => $auth['signCount'],
        ];
    }

    // -------------------------------------------------------------------------
    // Anmeldung
    // -------------------------------------------------------------------------

    public static function loginOptions(): array
    {
        $challenge = random_bytes(32);
        $_SESSION['webauthn'] = ['type' => 'get', 'challenge' => self::b64u($challenge), 'at' => time()];
        return [
            'challenge'        => self::b64u($challenge),
            'rpId'             => self::rpId(),
            'timeout'          => 120000,
            'userVerification' => 'preferred',
            'allowCredentials' => [],
        ];
    }

    /**
     * @param array $resp {id, clientDataJSON, authenticatorData, signature} base64url
     * @param callable $lookup fn(string credentialId): ?array {public_key, sign_count, ...}
     * @return array der gefundene Passkey-Datensatz + 'new_sign_count'
     */
    public static function verifyLogin(array $resp, callable $lookup): array
    {
        $state = self::takeState('get');
        $clientRaw = self::b64uDecode((string)($resp['clientDataJSON'] ?? ''));
        self::checkClientData((string)($resp['clientDataJSON'] ?? ''), 'webauthn.get', $state['challenge']);

        $credId = (string)($resp['id'] ?? '');
        $row = $credId !== '' ? $lookup($credId) : null;
        if (!$row) throw new \RuntimeException('Dieser Passkey ist hier nicht (mehr) registriert.');

        $authRaw = self::b64uDecode((string)($resp['authenticatorData'] ?? ''));
        $auth = self::parseAuthData($authRaw, false);
        $sig  = self::b64uDecode((string)($resp['signature'] ?? ''));
        $ok = openssl_verify($authRaw . hash('sha256', $clientRaw, true), $sig, $row['public_key'], OPENSSL_ALGO_SHA256);
        if ($ok !== 1) throw new \RuntimeException('Signatur ungültig.');

        // Zähler: muss steigen, wenn der Authenticator einen führt (0 = kein Zähler, z. B. synchronisierte Passkeys)
        if ($auth['signCount'] > 0 && $auth['signCount'] <= (int)$row['sign_count']) {
            throw new \RuntimeException('Passkey-Zähler ungültig (möglicherweise geklont).');
        }
        $row['new_sign_count'] = $auth['signCount'];
        return $row;
    }

    // -------------------------------------------------------------------------
    // Prüfungen
    // -------------------------------------------------------------------------

    private static function takeState(string $type): array
    {
        $st = $_SESSION['webauthn'] ?? null;
        unset($_SESSION['webauthn']);
        if (!$st || $st['type'] !== $type || time() - (int)$st['at'] > 300) {
            throw new \RuntimeException('Anfrage abgelaufen – bitte erneut versuchen.');
        }
        return $st;
    }

    private static function checkClientData(string $b64, string $type, string $challenge): array
    {
        $cd = json_decode(self::b64uDecode($b64), true);
        if (!is_array($cd)) throw new \RuntimeException('Ungültige Client-Daten.');
        if (($cd['type'] ?? '') !== $type) throw new \RuntimeException('Falscher Vorgang.');
        if (!hash_equals($challenge, rtrim((string)($cd['challenge'] ?? ''), '='))) throw new \RuntimeException('Challenge stimmt nicht.');
        if (($cd['origin'] ?? '') !== self::origin()) throw new \RuntimeException('Falscher Ursprung: ' . ($cd['origin'] ?? '?'));
        return $cd;
    }

    /** authenticatorData zerlegen und rpIdHash/Flags prüfen. */
    private static function parseAuthData(string $d, bool $withCredential): array
    {
        if (strlen($d) < 37) throw new \RuntimeException('authenticatorData zu kurz.');
        if (!hash_equals(hash('sha256', self::rpId(), true), substr($d, 0, 32))) {
            throw new \RuntimeException('Passkey gehört zu einer anderen Domain.');
        }
        $flags = ord($d[32]);
        if (!($flags & 0x01)) throw new \RuntimeException('Keine Benutzerbestätigung (UP).');
        $signCount = unpack('N', substr($d, 33, 4))[1];
        $out = ['flags' => $flags, 'signCount' => $signCount, 'credentialId' => null, 'cose' => null];
        if ($withCredential) {
            if (!($flags & 0x40)) throw new \RuntimeException('Keine Schlüsseldaten (AT).');
            $len = unpack('n', substr($d, 53, 2))[1];
            $out['credentialId'] = substr($d, 55, $len);
            $out['cose'] = Cbor::decode(substr($d, 55 + $len), true);
        }
        return $out;
    }

    /** COSE-Schlüssel → PEM (SubjectPublicKeyInfo). */
    public static function coseToPem(array $k): string
    {
        $kty = $k[1] ?? null;
        $alg = $k[3] ?? null;
        if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1) {
            $x = $k[-2]; $y = $k[-3];
            if (strlen($x) !== 32 || strlen($y) !== 32) throw new \RuntimeException('Ungültiger EC-Schlüssel.');
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
        } elseif ($kty === 3 && $alg === -257) {
            $n = $k[-1]; $e = $k[-2];
            $rsa = self::asn1(0x30, self::asn1Int($n) . self::asn1Int($e));
            $algId = hex2bin('300d06092a864886f70d0101010500');
            $der = self::asn1(0x30, $algId . self::asn1(0x03, "\x00" . $rsa));
        } else {
            throw new \RuntimeException('Schlüsseltyp wird nicht unterstützt (nur ES256/RS256).');
        }
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function asn1(int $tag, string $content): string
    {
        $len = strlen($content);
        if ($len < 0x80) $l = chr($len);
        else { $b = ltrim(pack('N', $len), "\x00"); $l = chr(0x80 | strlen($b)) . $b; }
        return chr($tag) . $l . $content;
    }

    private static function asn1Int(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80)) $bytes = "\x00" . $bytes;
        return self::asn1(0x02, $bytes);
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        if ($r === false) throw new \RuntimeException('Ungültige Kodierung.');
        return $r;
    }
}
