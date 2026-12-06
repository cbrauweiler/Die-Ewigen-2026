<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Totp – Zwei-Faktor-Anmeldung per Authenticator-App (RFC 6238: SHA-1, 6 Stellen, 30 s).
 * Jeder Zeitschritt wird nur einmal akzeptiert (accounts.totp_last_step), dazu
 * 10 Wiederherstellungscodes (nur als Hash gespeichert, je einmal nutzbar).
 */
final class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 5) as $chunk) $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    private static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
        $bits = '';
        foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        $out = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $o = ord($hash[19]) & 0x0f;
        $n = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Code prüfen (±1 Zeitschritt). @return int|null akzeptierter Zeitschritt */
    public static function verify(string $secret, string $code, int $lastStep = 0, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) return null;
        $step = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $d) {
            $s = $step + $d;
            if ($s > $lastStep && hash_equals(self::code($secret, $s), $code)) return $s;
        }
        return null;
    }

    public static function otpauthUri(string $secret, string $account, string $issuer = 'Die Ewigen'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode($account)
             . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** 10 Wiederherstellungscodes. @return array{0: string[], 1: string} [Klartext, JSON der Hashes] */
    public static function newRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 10; $i++) {
            $c = strtolower(bin2hex(random_bytes(5)));
            $plain[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }
        $hashes = array_map(fn($c) => hash('sha256', $c), $plain);
        return [$plain, json_encode($hashes)];
    }

    /** Wiederherstellungscode einlösen. @return string|null neues JSON (Code entfernt) oder null */
    public static function useRecoveryCode(?string $json, string $code): ?string
    {
        $code = strtolower(trim($code));
        if (!preg_match('/^[a-f0-9]{5}-?[a-f0-9]{5}$/', $code)) return null;
        if (!str_contains($code, '-')) $code = substr($code, 0, 5) . '-' . substr($code, 5);
        $hashes = json_decode((string)$json, true) ?: [];
        $h = hash('sha256', $code);
        foreach ($hashes as $i => $stored) {
            if (hash_equals($stored, $h)) {
                unset($hashes[$i]);
                return json_encode(array_values($hashes));
            }
        }
        return null;
    }
}
