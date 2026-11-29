<?php

namespace DieEwigen\Core;

/**
 * Csrf – einfacher Session-gebundener CSRF-Token.
 * Erwartet eine bereits gestartete Session (über Auth).
 *
 * View:       <?= \DieEwigen\Core\Csrf::field() ?>
 * Controller: Csrf::verifyOrFail();
 */
class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES) . '">';
    }

    public static function verify(?string $token): bool
    {
        return is_string($token)
            && !empty($_SESSION[self::KEY])
            && hash_equals($_SESSION[self::KEY], $token);
    }

    public static function verifyOrFail(): void
    {
        if (!self::verify($_POST['_csrf'] ?? null)) {
            http_response_code(419);
            echo 'Ungültiges Sicherheits-Token. Bitte Seite neu laden und erneut versuchen.';
            exit;
        }
    }
}
