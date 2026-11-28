<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $tiers = [
        'basic' => ['monthly_orders' => 50, 'staff_limit' => 1, 'supplier_limit' => 0, 'sales_channels' => 1, 'staff_create' => true, 'full_features' => false],
        'starter' => ['monthly_orders' => 500, 'staff_limit' => 3, 'supplier_limit' => 1, 'sales_channels' => 2, 'staff_create' => true, 'full_features' => false],
        'standard' => ['monthly_orders' => 1500, 'staff_limit' => 10, 'supplier_limit' => 5, 'sales_channels' => 5, 'staff_create' => true, 'full_features' => false],
        'premium' => ['monthly_orders' => 2500, 'staff_limit' => 20, 'supplier_limit' => 20, 'sales_channels' => 10, 'staff_create' => true, 'full_features' => false],
        'gold' => ['monthly_orders' => 7000, 'staff_limit' => 50, 'supplier_limit' => 50, 'sales_channels' => 10, 'staff_create' => true, 'full_features' => false],
        'enterprise' => ['monthly_orders' => null, 'staff_limit' => null, 'supplier_limit' => null, 'sales_channels' => null, 'staff_create' => true, 'full_features' => true],
    ];

    $update = $db->prepare('UPDATE subscription_plans SET limits_json=:limits WHERE slug=:slug');
    foreach ($tiers as $slug => $limits) {
        $update->execute([
            'slug' => $slug,
            'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
        ]);
    }
};
