<?php

declare(strict_types=1);

namespace App\Core;

use App\Helpers\Response;

final class Application
{
    public function __construct(private readonly string $basePath)
    {
        $this->loadEnvironment();
        Session::start();
    }

    public function run(): void
    {
        // Keep rendered templates buffered so an exception cannot send a partial
        // page before the centralized error handler sets the response headers.
        ob_start();
        set_exception_handler(function (\Throwable $error): void {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $logDirectory = $this->basePath . '/storage/logs';
            if (!is_dir($logDirectory) && !mkdir($logDirectory, 0770, true) && !is_dir($logDirectory)) {
                error_log('Unable to create application log directory.');
            }
            error_log((string) $error);
            if (is_dir($logDirectory) && is_writable($logDirectory)) {
                file_put_contents($logDirectory . '/app.log', '[' . gmdate('c') . '] ' . $error . PHP_EOL, FILE_APPEND | LOCK_EX);
            }
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
            $message = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN)
                ? htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8')
                : 'An unexpected error occurred. Please try again later.';
            echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Error</title><body><main><h1>Application error</h1><p>' . $message . '</p></main></body></html>';
        });

        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['GET', 'HEAD'], true)
            && preg_match('#(?:\A|/)(?:public/)?assets/css/workspace\.css\z#iD', $uri) === 1) {
            $this->serveWorkspaceStylesheet($method);
            return;
        }
        if (in_array($method, ['GET', 'HEAD'], true)
            && preg_match('#(?:\A|/)(?:public/)?assets/data/(bd-districts|bd-upazilas)\.json\z#iD', $uri, $dataMatch) === 1) {
            $this->serveBangladeshLocationData(strtolower($dataMatch[1]), $method);
            return;
        }
        if (in_array($method, ['GET', 'HEAD'], true)
            && preg_match('#(?:\A|/)(?:public/)?uploads/(products|branding|supplier-receipts)/([a-f0-9]{32})\.(jpg|png|webp)\z#iD', $uri, $imageMatch) === 1) {
            $this->servePublicImage($imageMatch, $method);
            return;
        }

        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
        // PHP's built-in server sets SCRIPT_NAME to the requested asset path
        // when a router script is used. Only treat it as an install prefix when
        // it actually names the front controller.
        if (preg_match('#/index\.php$#iD', $scriptName) === 1) {
            $base = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($base !== '' && str_starts_with($uri, $base)) {
                $uri = substr($uri, strlen($base)) ?: '/';
            }
        }

        // Serve the public marketing site from public/front-end. Only real files
        // inside that directory are eligible; application routes continue below.
        if (in_array($method, ['GET', 'HEAD'], true) && $uri !== '/pricing-data.json') {
            $frontendPath = $uri === '/' ? '/index.html' : rawurldecode($uri);
            if (preg_match('#^(?:/[A-Za-z0-9._-]+|/assets/(?:css|js)/[A-Za-z0-9._-]+)$#D', $frontendPath) === 1) {
                $candidate = realpath($this->basePath . '/public/front-end/' . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $frontendPath), DIRECTORY_SEPARATOR));
                $frontendDirectory = realpath($this->basePath . '/public/front-end');
                if ($candidate !== false && $frontendDirectory !== false
                    && str_starts_with($candidate, $frontendDirectory . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    $controller = new \App\Controllers\MarketingController($this->basePath);
                    $controller->serveFrontend($frontendPath);
                    return;
                }
            }
        }

        // Resolve tenant-prefixed URLs only through an active membership
        // belonging to the signed-in user.
        if (!empty($_SESSION['user_id']) && preg_match('#^/([a-z0-9]+(?:-[a-z0-9]+)*)(/.*)?$#i', $uri, $tenantRoute) === 1) {
            $candidateSlug = strtolower($tenantRoute[1]);
            $tenant = Database::connection()->prepare(
                'SELECT b.id,b.slug FROM businesses b
                 INNER JOIN business_users bu ON bu.business_id=b.id AND bu.user_id=:user_id AND bu.status="active"
                 WHERE b.slug=:slug AND b.status="active" AND b.deleted_at IS NULL LIMIT 1'
            );
            $tenant->execute(['user_id'=>(int)$_SESSION['user_id'],'slug'=>$candidateSlug]);
            $business = $tenant->fetch();
            if ($business) {
                $_SESSION['active_business_id'] = (int)$business['id'];
                $_SESSION['active_business_slug'] = (string)$business['slug'];
                $uri = ($tenantRoute[2] ?? '') !== '' ? $tenantRoute[2] : '/welcome';
            }
        }

        $routes = require $this->basePath . '/routes/web.php';

        foreach ($routes as $route) {
            if ($route['method'] !== $method || $route['path'] !== $uri) {
                continue;
            }

            [$controllerClass, $action] = $route['handler'];
            $controller = new $controllerClass($this->basePath);
            $controller->{$action}();
            return;
        }

        http_response_code(404);
        Response::html('404 - Page not found');
    }

    private function serveWorkspaceStylesheet(string $method): void
    {
        $assetDirectory = realpath($this->basePath . '/public/assets/css');
        $assetPath = $assetDirectory === false ? false : realpath($assetDirectory . DIRECTORY_SEPARATOR . 'workspace.css');
        if ($assetDirectory === false || $assetPath === false
            || !str_starts_with($assetPath, $assetDirectory . DIRECTORY_SEPARATOR) || !is_file($assetPath) || !is_readable($assetPath)) {
            http_response_code(404);
            return;
        }
        header('Content-Type: text/css; charset=UTF-8');
        header('Content-Length: ' . (string) filesize($assetPath));
        // The versioned URL changes whenever the file changes; keep production caching
        // while ensuring browsers do not retain a stale workspace stylesheet.
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        if ($method !== 'HEAD') {
            readfile($assetPath);
        }
    }

    private function serveBangladeshLocationData(string $file, string $method): void
    {
        $assetDirectory = realpath($this->basePath . '/public/assets/data');
        $assetPath = $assetDirectory === false ? false : realpath($assetDirectory . DIRECTORY_SEPARATOR . $file . '.json');
        if ($assetDirectory === false || $assetPath === false
            || !str_starts_with($assetPath, $assetDirectory . DIRECTORY_SEPARATOR) || !is_file($assetPath) || !is_readable($assetPath)) {
            http_response_code(404);
            return;
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Length: ' . (string) filesize($assetPath));
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        if ($method !== 'HEAD') readfile($assetPath);
    }

    /** @param array<int|string, string> $match */
    private function servePublicImage(array $match, string $method): void
    {
        $imageDirectory = realpath($this->basePath . '/public/uploads/' . strtolower($match[1]));
        $imagePath = $imageDirectory === false
            ? false
            : realpath($imageDirectory . DIRECTORY_SEPARATOR . strtolower($match[2]) . '.' . strtolower($match[3]));
        if ($imageDirectory === false || $imagePath === false
            || !str_starts_with($imagePath, $imageDirectory . DIRECTORY_SEPARATOR) || !is_file($imagePath)) {
            http_response_code(404);
            return;
        }
        $mime = match (strtolower($match[3])) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($imagePath));
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        if ($method !== 'HEAD') {
            readfile($imagePath);
        }
    }

    private function loadEnvironment(): void
    {
        $file = $this->basePath . '/.env';
        if (!is_file($file) || !is_readable($file)) {
            return;
        }

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim(trim($value), "\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv($key . '=' . $value);
                $_ENV[$key] = $value;
            }
        }
    }
}
