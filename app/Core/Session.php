<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name(getenv('SESSION_NAME') ?: 'businessflow_session');
        session_set_cookie_params([
            'httponly' => true,
            'secure' => filter_var(getenv('SESSION_SECURE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
            'samesite' => getenv('SESSION_SAMESITE') ?: 'Lax',
            'path' => '/',
        ]);
        $sessionPath = getenv('SESSION_SAVE_PATH') ?: dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'sessions';
        if (!is_dir($sessionPath) && !@mkdir($sessionPath, 0700, true) && !is_dir($sessionPath)) {
            throw new \RuntimeException('The application session directory could not be created.');
        }
        if (!is_writable($sessionPath) || !session_save_path($sessionPath)) {
            throw new \RuntimeException('The application session directory is not writable.');
        }
        session_start();

        if (!isset($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}
