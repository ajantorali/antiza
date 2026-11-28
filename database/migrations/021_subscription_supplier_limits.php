<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $tiers = [
        'basic' => [50, 0, 0, false, false],
        'starter' => [500, 1, 1, true, false],
        'standard' => [1500, 3, 5, true, false],
        'premium' => [2500, 8, 20, true, false],
        'gold' => [7000, 20, 50, true, false],
        'enterprise' => [null, null, null, true, true],
    ];
    $update = $db->prepare('UPDATE subscription_plans SET limits_json=:limits WHERE slug=:slug');
    foreach ($tiers as $slug => [$orders, $staffLimit, $supplierLimit, $staffCreate, $fullFeatures]) {
        $update->execute([
            'slug' => $slug,
            'limits' => json_encode([
                'monthly_orders' => $orders,
                'staff_limit' => $staffLimit,
                'supplier_limit' => $supplierLimit,
                'staff_create' => $staffCreate,
                'full_features' => $fullFeatures,
            ], JSON_THROW_ON_ERROR),
        ]);
    }
};
