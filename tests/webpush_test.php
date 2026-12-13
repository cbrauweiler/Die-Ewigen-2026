<?php
/**
 * Selbsttest Web Push (ohne DB): verschlüsselt eine Nachricht nach RFC 8291 und
 * entschlüsselt sie wie ein Browser; prüft die ES256-Signaturumwandlung (DER → r||s).
 * Aufruf: php tests/webpush_test.php
 */
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
spl_autoload_register(function (string $c): void {
    if (str_starts_with($c, 'DieEwigen\\')) require ROOT . '/src/' . str_replace('\\', '/', substr($c, 10)) . '.php';
});
use DieEwigen\Core\WebPush;

$fail = 0;
$ok = function (bool $c, string $m) use (&$fail) { echo ($c ? '  ok   ' : '  FAIL ') . $m . "\n"; if (!$c) $fail++; };

for ($run = 0; $run < 20; $run++) {
    // Browser-Seite: Schlüsselpaar + Auth-Secret
    $ua    = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $d     = openssl_pkey_get_details($ua);
    $uaPub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $auth  = random_bytes(16);
    $msg   = json_encode(['title' => '⚔ Angriff ' . $run, 'body' => str_repeat('x', $run * 50)]);

    $blob = WebPush::encrypt($msg, $uaPub, $auth);

    // Entschlüsseln wie der Browser (RFC 8291 Abschnitt 3.4 / RFC 8188)
    $salt  = substr($blob, 0, 16);
    $rs    = unpack('N', substr($blob, 16, 4))[1];
    $idlen = ord($blob[20]);
    $asPub = substr($blob, 21, $idlen);
    $ct    = substr($blob, 21 + $idlen);
    $shared = openssl_pkey_derive(WebPush::pubKeyFromRaw($asPub), $ua);
    $prkKey = hash_hmac('sha256', $shared, $auth, true);
    $ikm    = hash_hmac('sha256', "WebPush: info\0" . $uaPub . $asPub . "\x01", $prkKey, true);
    $prk    = hash_hmac('sha256', $ikm, $salt, true);
    $cek    = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce  = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
    $plain  = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
    if ($run === 0 || $plain !== $msg . "\x02") {
        $ok($rs === 4096 && $idlen === 65, "Kopf (rs={$rs}, idlen={$idlen})");
        $ok($plain === $msg . "\x02", "Entschlüsselt (Lauf {$run})");
    } elseif ($run === 19) {
        $ok(true, '20 Läufe entschlüsselt');
    }
}

// ES256: DER → raw → DER muss verifizieren
$k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$conv = new ReflectionMethod(WebPush::class, 'derToRaw');
$good = 0;
for ($i = 0; $i < 50; $i++) {
    openssl_sign("daten{$i}", $der, $k, OPENSSL_ALGO_SHA256);
    $raw = $conv->invoke(null, $der);
    $int = function (string $b): string { $b = ltrim($b, "\0"); if ($b === '' ) $b = "\0"; if (ord($b[0]) & 0x80) $b = "\0" . $b; return "\x02" . chr(strlen($b)) . $b; };
    $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
    $back = "\x30" . chr(strlen($seq)) . $seq;
    if (strlen($raw) === 64 && openssl_verify("daten{$i}", $back, openssl_pkey_get_details($k)['key'], OPENSSL_ALGO_SHA256) === 1) $good++;
}
$ok($good === 50, "ES256 r||s ({$good}/50)");

echo $fail ? "\n{$fail} Fehler\n" : "\nAlles ok\n";
exit($fail ? 1 : 0);
