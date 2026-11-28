<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim(trim($value), "\"'"));
        }
    }
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$name = getenv('DB_DATABASE') ?: '';
$user = getenv('DB_USERNAME') ?: '';
$password = getenv('DB_PASSWORD') ?: '';
if ($name === '' || $user === '') {
    fwrite(STDERR, "Set DB_DATABASE and DB_USERNAME in .env first.\n");
    exit(1);
}

$db = new PDO(
    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$db->beginTransaction();
try {
    $roles = $db->prepare('INSERT INTO roles (name, slug, is_system) VALUES (:name, :slug, 1) ON DUPLICATE KEY UPDATE name = VALUES(name)');
    foreach (['Owner' => 'owner', 'Admin' => 'admin', 'Manager' => 'manager', 'Order Manager' => 'order-manager', 'Inventory Manager' => 'inventory-manager', 'Accountant' => 'accountant', 'Staff' => 'staff'] as $label => $slug) {
        $roles->execute(['name' => $label, 'slug' => $slug]);
    }

    $permissions = $db->prepare('INSERT INTO permissions (name, slug) VALUES (:name, :slug) ON DUPLICATE KEY UPDATE name = VALUES(name)');
    $permissionSlugs = [
        'dashboard.view', 'products.view', 'products.create', 'products.update', 'products.delete',
        'inventory.view', 'inventory.adjust', 'orders.view', 'orders.create', 'orders.update',
        'customers.view', 'customers.manage', 'finance.view', 'finance.manage', 'staff.manage',
        'settings.manage', 'reports.view', 'returns.manage', 'suppliers.manage', 'purchases.manage', 'couriers.manage', 'channels.manage',
    ];
    foreach ($permissionSlugs as $slug) {
        $permissions->execute(['name' => ucwords(str_replace(['.', '_'], ' ', $slug)), 'slug' => $slug]);
    }

    $ownerRole = $db->query('SELECT id FROM roles WHERE slug = "owner"')->fetchColumn();
    $permissionIds = $db->query('SELECT id FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
    $assign = $db->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:role_id, :permission_id)');
    foreach ($permissionIds as $permissionId) {
        $assign->execute(['role_id' => $ownerRole, 'permission_id' => $permissionId]);
    }
    $dashboardPermissionId = $db->query('SELECT id FROM permissions WHERE slug="dashboard.view"')->fetchColumn();
    if ($dashboardPermissionId !== false) {
        $dashboardGrant = $db->prepare('INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (:role_id,:permission_id)');
        foreach ($db->query('SELECT id FROM roles')->fetchAll(PDO::FETCH_COLUMN) as $roleId) {
            $dashboardGrant->execute(['role_id' => $roleId, 'permission_id' => $dashboardPermissionId]);
        }
        $db->prepare('INSERT IGNORE INTO business_role_permissions (business_role_id,permission_id) SELECT br.id,:permission_id FROM business_roles br')
            ->execute(['permission_id' => $dashboardPermissionId]);
    }
    $adminRole = $db->query('SELECT id FROM roles WHERE slug = "admin"')->fetchColumn();
    if ($adminRole !== false) {
        $operationPermissionIds = $db->query(
            'SELECT id FROM permissions
             WHERE slug IN ("inventory.view","inventory.adjust","returns.manage","suppliers.manage","purchases.manage","staff.manage","couriers.manage","channels.manage")'
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach ($operationPermissionIds as $permissionId) {
            $assign->execute(['role_id' => $adminRole, 'permission_id' => $permissionId]);
        }
    }

    $plans = $db->prepare(
        'INSERT INTO subscription_plans (name, slug, price_monthly, price_yearly, limits_json)
         VALUES (:name, :slug, :monthly, :yearly, :limits)
         ON DUPLICATE KEY UPDATE id = id'
    );
    $planData = [
        ['Basic', 'basic', 0, 0, ['monthly_orders' => 50, 'staff_limit' => 1, 'supplier_limit' => 1, 'sales_channels' => 1, 'staff_create' => true, 'full_features' => false]],
        ['Starter', 'starter', 500, 6000, ['monthly_orders' => 500, 'staff_limit' => 3, 'supplier_limit' => 1, 'sales_channels' => 2, 'staff_create' => true, 'full_features' => false]],
        ['Standard', 'standard', 1000, 12000, ['monthly_orders' => 1500, 'staff_limit' => 10, 'supplier_limit' => 5, 'sales_channels' => 5, 'staff_create' => true, 'full_features' => false]],
        ['Premium', 'premium', 2000, 24000, ['monthly_orders' => 2500, 'staff_limit' => 20, 'supplier_limit' => 20, 'sales_channels' => 10, 'staff_create' => true, 'full_features' => false]],
        ['Gold', 'gold', 5000, 60000, ['monthly_orders' => 7000, 'staff_limit' => 50, 'supplier_limit' => 50, 'sales_channels' => 10, 'staff_create' => true, 'full_features' => false]],
        ['Enterprise', 'enterprise', 10000, 120000, ['monthly_orders' => null, 'staff_limit' => null, 'supplier_limit' => null, 'sales_channels' => null, 'staff_create' => true, 'full_features' => true]],
    ];
    foreach ($planData as [$label, $slug, $monthly, $yearly, $limits]) {
        $plans->execute([
            'name' => $label,
            'slug' => $slug,
            'monthly' => $monthly,
            'yearly' => $yearly,
            'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
        ]);
    }

    $couriers = $db->prepare(
        'INSERT INTO courier_providers (name, code, is_live_supported) VALUES (:name, :code, :live_supported)
         ON DUPLICATE KEY UPDATE name = VALUES(name), is_live_supported = VALUES(is_live_supported)'
    );
    foreach (['Pathao', 'Steadfast', 'REDX', 'eCourier', 'Paperfly'] as $provider) {
        $couriers->execute([
            'name' => $provider,
            'code' => strtolower($provider),
            'live_supported' => in_array($provider, ['Pathao', 'Steadfast'], true) ? 1 : 0,
        ]);
    }

    $db->commit();
    fwrite(STDOUT, "Seeded roles, permissions, plans and courier provider names. Pathao and Steadfast live booking are enabled; no API credentials were added.\n");
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $error;
}
