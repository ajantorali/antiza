<?php

declare(strict_types=1);

namespace App\Helpers;

final class Url
{
    public static function to(string $path): string
    {
        $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '';
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
        $publicMarker = strpos($requestPath, '/public/');
        if ($publicMarker !== false) {
            $base = substr($requestPath, 0, $publicMarker + strlen('/public'));
        } elseif (preg_match('#^(.*?/public)(?:/|$)#', $scriptName, $match) === 1) {
            $base = $match[1];
        } elseif (preg_match('#/index\.php$#', $scriptName) === 1) {
            $base = str_replace('\\', '/', dirname($scriptName));
        } else {
            $base = '';
        }
        $base = rtrim($base, '/');
        $path = '/' . ltrim($path, '/');
        $routePath = parse_url($path, PHP_URL_PATH) ?: '/';
        $query = parse_url($path, PHP_URL_QUERY);
        $fragment = parse_url($path, PHP_URL_FRAGMENT);
        $slug = (string) ($_SESSION['active_business_slug'] ?? '');
        $systemRoute = preg_match('#^/(?:login|register|approval-pending|account-suspended|logout|super-admin|webhooks|assets|uploads)(?:/|$)#i', $routePath) === 1;
        if ($slug !== '' && isset($_SESSION['user_id']) && !$systemRoute && $routePath !== '/') {
            $routePath = '/' . rawurlencode($slug) . ($routePath === '/welcome' ? '' : $routePath);
        }
        return ($base === '' ? '' : $base) . $routePath
            . ($query !== null ? '?' . $query : '')
            . ($fragment !== null ? '#' . $fragment : '');
    }
}
