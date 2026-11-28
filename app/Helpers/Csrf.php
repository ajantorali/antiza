<?php

declare(strict_types=1);

namespace App\Helpers;

final class Csrf
{
    public static function token(): string
    {
        return (string) ($_SESSION['_csrf_token'] ?? '');
    }

    public static function valid(mixed $token): bool
    {
        return is_string($token) && self::token() !== '' && hash_equals(self::token(), $token);
    }

    public static function input(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}
