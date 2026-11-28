<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = "business_subscription_overrides"
           AND COLUMN_NAME = "staff_limit_override"'
    );
    $column->execute();
    if (!$column->fetchColumn()) {
        $db->exec('ALTER TABLE business_subscription_overrides ADD COLUMN staff_limit_override INT UNSIGNED NULL AFTER staff_create_allowed');
    }

    $tiers = [
        'basic' => [50, 0, false, false],
        'starter' => [500, 1, true, false],
        'standard' => [1500, 3, true, false],
        'premium' => [2500, 8, true, false],
        'gold' => [7000, 20, true, false],
        'enterprise' => [null, null, true, true],
    ];
    $update = $db->prepare('UPDATE subscription_plans SET limits_json=:limits WHERE slug=:slug');
    foreach ($tiers as $slug => [$orders, $staffLimit, $staffCreate, $fullFeatures]) {
        $update->execute([
            'slug' => $slug,
            'limits' => json_encode([
                'monthly_orders' => $orders,
                'staff_limit' => $staffLimit,
                'staff_create' => $staffCreate,
                'full_features' => $fullFeatures,
            ], JSON_THROW_ON_ERROR),
        ]);
    }
};
