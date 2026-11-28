<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Helpers\Response;
use App\Services\SubscriptionService;

final class MarketingController
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function index(): void
    {
        $this->serveFrontend('/index.html');
    }

    public function plans(): void
    {
        try {
            $rows = Database::connection()->query(
                'SELECT name,slug,price_monthly,limits_json FROM subscription_plans WHERE status="active" ORDER BY price_monthly,id'
            )->fetchAll(\PDO::FETCH_ASSOC);
            $plans = [];
            foreach ($rows as $row) {
                $limits = json_decode((string)($row['limits_json'] ?? '{}'), true);
                $limits = is_array($limits) ? $limits : [];
                $cap = static fn(string $key, mixed $fallback = 0): ?int => !array_key_exists($key, $limits)
                    ? (is_null($fallback) ? null : (int)$fallback)
                    : ($limits[$key] === null ? null : max(0, (int)$limits[$key]));
                $orders = $cap('monthly_orders');
                $staff = $cap('staff_limit', !empty($limits['staff_create']) ? null : 0);
                $suppliers = $cap('supplier_limit', ['basic'=>1,'starter'=>1,'standard'=>5,'premium'=>20,'gold'=>50,'enterprise'=>null][(string)$row['slug']] ?? 0);
                $channels = $cap('sales_channels', ['basic'=>1,'starter'=>2,'standard'=>5,'premium'=>10,'gold'=>10,'enterprise'=>null][(string)$row['slug']] ?? 0);
                $plans[] = [
                    'name'=>(string)$row['name'], 'key'=>(string)$row['slug'],
                    'price'=>(int)$row['price_monthly'],
                    'orders'=>$orders === null ? 'Unlimited' : number_format($orders),
                    'ordersNum'=>$orders ?? 999999999,
                    'staff'=>$staff === null ? 'Unlimited' : (string)$staff,
                    'staffNum'=>$staff ?? 999999999,
                    'suppliers'=>$suppliers === null ? 'Unlimited' : (string)$suppliers,
                    'channels'=>$channels === null ? 'Unlimited' : (string)$channels,
                    'features'=>SubscriptionService::featuresForPlanFromLimits((string)$row['slug'], $limits),
                    'featured'=>(string)$row['slug'] === 'standard',
                    'desc'=>(string)($limits['public_description'] ?? 'Plan capacity and tools for your business.'),
                ];
            }
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: public, max-age=60, stale-while-revalidate=300');
            header('X-Content-Type-Options: nosniff');
            echo json_encode(['plans'=>$plans], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\Throwable $error) {
            error_log('Public plan listing unavailable: ' . $error->getMessage());
            http_response_code(503);
            Response::json(['error'=>'Pricing is temporarily unavailable.']);
        }
    }

    public function serveFrontend(string $path): void
    {
        $relative = ltrim($path, '/');
        if ($relative === '' || str_contains($relative, "\0") || str_contains($relative, '..')) {
            http_response_code(404);
            return;
        }
        $directory = realpath($this->basePath . '/public/front-end');
        $file = $directory === false ? false : realpath($directory . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative));
        if ($directory === false || $file === false || !str_starts_with($file, $directory . DIRECTORY_SEPARATOR) || !is_file($file) || !is_readable($file)) {
            http_response_code(404);
            return;
        }
        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'html' => 'text/html; charset=UTF-8', 'css' => 'text/css; charset=UTF-8',
            'js' => 'application/javascript; charset=UTF-8', 'json' => 'application/json; charset=UTF-8',
            'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2',
            default => 'application/octet-stream',
        };
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($file));
        header('Cache-Control: ' . (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['html'], true) ? 'no-cache' : 'public, max-age=3600'));
        header('X-Content-Type-Options: nosniff');
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') readfile($file);
    }
}
