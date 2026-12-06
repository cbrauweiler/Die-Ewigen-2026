<?php
declare(strict_types=1);

namespace DieEwigen\Core;

/**
 * Cbor – minimaler CBOR-Decoder (RFC 8949) für WebAuthn: Ganzzahlen, Byte-/Textstrings,
 * Arrays, Maps, true/false/null. Byte-Strings werden als PHP-String (binär) geliefert.
 */
final class Cbor
{
    /** @param bool $allowTrailing true = Rest nach dem ersten Element ignorieren (authData-Extensions) */
    public static function decode(string $data, bool $allowTrailing = false): mixed
    {
        $pos = 0;
        $v = self::item($data, $pos, 0);
        if (!$allowTrailing && $pos !== strlen($data)) throw new \RuntimeException('CBOR: überzählige Daten.');
        return $v;
    }

    private static function item(string $d, int &$p, int $depth): mixed
    {
        if ($depth > 16) throw new \RuntimeException('CBOR: zu tief verschachtelt.');
        if ($p >= strlen($d)) throw new \RuntimeException('CBOR: unerwartetes Ende.');
        $ib = ord($d[$p++]);
        $major = $ib >> 5;
        $info  = $ib & 0x1f;

        if ($major === 7) {
            return match ($info) {
                20 => false, 21 => true, 22, 23 => null,
                default => throw new \RuntimeException('CBOR: nicht unterstützter Wert.'),
            };
        }
        $len = self::length($d, $p, $info);
        switch ($major) {
            case 0: return $len;
            case 1: return -1 - $len;
            case 2:
            case 3:
                if ($p + $len > strlen($d)) throw new \RuntimeException('CBOR: String zu lang.');
                $s = substr($d, $p, $len);
                $p += $len;
                return $s;
            case 4:
                $a = [];
                for ($i = 0; $i < $len; $i++) $a[] = self::item($d, $p, $depth + 1);
                return $a;
            case 5:
                $m = [];
                for ($i = 0; $i < $len; $i++) {
                    $k = self::item($d, $p, $depth + 1);
                    if (!is_int($k) && !is_string($k)) throw new \RuntimeException('CBOR: ungültiger Schlüssel.');
                    $m[$k] = self::item($d, $p, $depth + 1);
                }
                return $m;
            case 6:
                return self::item($d, $p, $depth + 1); // Tag ignorieren
        }
        throw new \RuntimeException('CBOR: unbekannter Typ.');
    }

    private static function length(string $d, int &$p, int $info): int
    {
        if ($info < 24) return $info;
        $n = match ($info) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new \RuntimeException('CBOR: unbestimmte Länge nicht unterstützt.') };
        if ($p + $n > strlen($d)) throw new \RuntimeException('CBOR: unerwartetes Ende.');
        $v = 0;
        for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($d[$p++]);
        if ($v < 0) throw new \RuntimeException('CBOR: Zahl zu groß.');
        return $v;
    }
}
