<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Web Push ohne Bibliothek (nur ext-openssl):
 *  - VAPID (RFC 8292): JWT mit ES256, Schlüsselpaar einmalig erzeugt in portal_settings
 *  - Verschlüsselung aes128gcm (RFC 8291 / RFC 8188), ein Datensatz
 *
 * send() liefert den HTTP-Status; 404/410 = Abo ungültig (Aufrufer löscht es).
 */
final class WebPush
{
    /** DER-Präfix eines unkomprimierten P-256-Public-Keys (SubjectPublicKeyInfo). */
    private const P256_SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function available(): bool
    {
        return extension_loaded('openssl') && function_exists('openssl_pkey_derive');
    }

    // ── VAPID-Schlüssel ─────────────────────────────────────────────────────

    /** Privater Schlüssel (PEM); wird beim ersten Aufruf erzeugt. */
    private static function privatePem(): string
    {
        $pem = (string)Settings::get('vapid_private', '');
        if ($pem !== '' && openssl_pkey_get_private($pem)) return $pem;
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key) throw new \RuntimeException('VAPID-Schlüssel konnte nicht erzeugt werden.');
        openssl_pkey_export($key, $pem);
        Settings::set('vapid_private', $pem);
        return $pem;
    }

    /** Öffentlicher VAPID-Schlüssel als base64url (für pushManager.subscribe). */
    public static function publicKey(): string
    {
        return self::b64u(self::rawPublic(openssl_pkey_get_private(self::privatePem())));
    }

    /** 65 Byte 0x04||X||Y eines EC-Schlüssels. */
    private static function rawPublic($key): string
    {
        $d = openssl_pkey_get_details($key);
        return "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    }

    // ── Senden ─────────────────────────────────────────────────────────────

    /**
     * @param array{endpoint:string, p256dh:string, auth:string} $sub
     * @return array{status:int, error:?string}
     */
    public static function send(array $sub, string $payload, int $ttl = 3600, string $urgency = 'high'): array
    {
        $endpoint = (string)$sub['endpoint'];
        if (!preg_match('~^https://~i', $endpoint)) return ['status' => 0, 'error' => 'Ungültiger Endpunkt'];

        try {
            $body = self::encrypt($payload, self::b64uDecode($sub['p256dh']), self::b64uDecode($sub['auth']));
        } catch (\Throwable $e) {
            return ['status' => 0, 'error' => 'Verschlüsselung: ' . $e->getMessage()];
        }

        $p   = parse_url($endpoint);
        $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        $jwt = self::jwt($aud);

        $headers = [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'Content-Length: ' . strlen($body),
            'TTL: ' . $ttl,
            'Urgency: ' . $urgency,
            'Authorization: vapid t=' . $jwt . ', k=' . self::publicKey(),
        ];
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body,
            'timeout' => 8, 'ignore_errors' => true,
        ]]);
        $resp = @file_get_contents($endpoint, false, $ctx);
        $status = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) $status = (int)$m[1];
        }
        if ($status >= 200 && $status < 300) return ['status' => $status, 'error' => null];
        $err = $status ? "HTTP {$status}" . ($resp ? ': ' . mb_substr(trim(strip_tags((string)$resp)), 0, 120) : '') : 'nicht erreichbar';
        return ['status' => $status, 'error' => $err];
    }

    /** VAPID-JWT (ES256, 12 h gültig). */
    public static function jwt(string $aud): string
    {
        $mc  = Mailer::config();
        $sub = $mc['mail_from'] !== '' ? 'mailto:' . $mc['mail_from']
             : ($mc['site_url'] !== '' ? rtrim($mc['site_url'], '/') : 'mailto:admin@localhost');
        $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $c = self::b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private(self::privatePem());
        if (!openssl_sign("{$h}.{$c}", $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('JWT-Signatur fehlgeschlagen.');
        }
        return "{$h}.{$c}." . self::b64u(self::derToRaw($der));
    }

    /**
     * RFC 8291: Nutzlast für den Empfänger (uaPublic 65 Byte, authSecret 16 Byte) verschlüsseln.
     * Öffentlich für den Selbsttest (tests/webpush_test.php).
     */
    public static function encrypt(string $payload, string $uaPublic, string $authSecret, ?string $salt = null): string
    {
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04") throw new \InvalidArgumentException('p256dh ungültig');
        if (strlen($authSecret) < 16) throw new \InvalidArgumentException('auth ungültig');

        $as      = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $asPub   = self::rawPublic($as);
        $shared  = openssl_pkey_derive(self::pubKeyFromRaw($uaPublic), $as);
        if ($shared === false) throw new \RuntimeException('ECDH fehlgeschlagen');

        $salt  ??= random_bytes(16);
        $prkKey = hash_hmac('sha256', $shared, $authSecret, true);
        $ikm    = hash_hmac('sha256', "WebPush: info\0" . $uaPublic . $asPub . "\x01", $prkKey, true);
        $prk    = hash_hmac('sha256', $ikm, $salt, true);
        $cek    = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce  = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);

        $tag = '';
        $ct  = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ct === false) throw new \RuntimeException('AES-GCM fehlgeschlagen');

        return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
    }

    public static function pubKeyFromRaw(string $raw)
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
             . chunk_split(base64_encode(hex2bin(self::P256_SPKI) . $raw), 64, "\n")
             . "-----END PUBLIC KEY-----\n";
        $k = openssl_pkey_get_public($pem);
        if (!$k) throw new \InvalidArgumentException('Öffentlicher Schlüssel ungültig');
        return $k;
    }

    /** ECDSA-DER-Signatur → 64 Byte r||s. */
    private static function derToRaw(string $der): string
    {
        $pos = 2;                                  // 0x30 len
        if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $pos++;                                // 0x02
            $len = ord($der[$pos++]);
            $int = ltrim(substr($der, $pos, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $pos += $len;
        }
        return $out;
    }

    public static function b64u(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function b64uDecode(string $s): string
    {
        return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4));
    }
}
