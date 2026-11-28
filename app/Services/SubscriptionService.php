<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class SubscriptionService
{
    public const FEATURE_CATALOG = [
        'orders' => 'Orders & fulfillment',
        'products' => 'Products & product gallery',
        'inventory' => 'Inventory & warehouses',
        'customers' => 'Customers & delivery history',
        'suppliers' => 'Suppliers & purchasing',
        'couriers' => 'Courier dispatch & tracking',
        'sales_channels' => 'Sales channel management',
        'staff_management' => 'Staff & permissions',
        'finance' => 'Finance & accounts',
        'reports_analytics' => 'Reports & analytics',
        'workspace_settings' => 'Workspace settings & themes',
    ];

    private static array $featureCache = [];

    public static function workspaceSettingsAllowed(PDO $db, int $businessId): bool
    {
        return self::featureAllowed($db, $businessId, 'workspace_settings');
    }

    public static function featureAllowed(PDO $db, int $businessId, string $feature): bool
    {
        if (!array_key_exists($feature, self::FEATURE_CATALOG)) return true;
        $cacheKey = spl_object_id($db) . ':' . $businessId;
        if (!isset(self::$featureCache[$cacheKey])) {
            $query = $db->prepare(
                'SELECT p.slug,p.limits_json,s.status,s.ends_at FROM subscriptions s
                 JOIN subscription_plans p ON p.id=s.plan_id
                 WHERE s.business_id=:business_id ORDER BY s.id DESC LIMIT 1'
            );
            $query->execute(['business_id'=>$businessId]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            if (!$row || !in_array($row['status'], ['active','trial'], true)
                || (!empty($row['ends_at']) && strtotime((string)$row['ends_at'].' UTC') < time())) {
                $basic = $db->query('SELECT slug,limits_json FROM subscription_plans WHERE slug="basic" LIMIT 1')->fetch(PDO::FETCH_ASSOC);
                $row = $basic ?: ['slug'=>'basic','limits_json'=>'{}'];
            }
            $limits = json_decode((string)($row['limits_json'] ?? '{}'), true);
            self::$featureCache[$cacheKey] = self::featuresForPlanFromLimits((string)($row['slug']??'basic'), is_array($limits)?$limits:[]);
        }
        return (bool)(self::$featureCache[$cacheKey][$feature] ?? true);
    }

    public static function permissionFeatureAllowed(PDO $db, int $businessId, string $permission): bool
    {
        $feature = match (true) {
            str_starts_with($permission, 'orders.'), $permission === 'returns.manage' => 'orders',
            str_starts_with($permission, 'products.') => 'products',
            str_starts_with($permission, 'inventory.') => 'inventory',
            str_starts_with($permission, 'customers.') => 'customers',
            str_starts_with($permission, 'suppliers.'), str_starts_with($permission, 'purchases.') => 'suppliers',
            str_starts_with($permission, 'couriers.') => 'couriers',
            $permission === 'channels.manage' => 'sales_channels',
            $permission === 'staff.manage' => 'staff_management',
            str_starts_with($permission, 'finance.') => 'finance',
            $permission === 'reports.view' => 'reports_analytics',
            $permission === 'settings.manage' => 'workspace_settings',
            default => null,
        };
        return $feature === null || self::featureAllowed($db, $businessId, $feature);
    }

    public static function featuresForPlanFromLimits(string $slug, array $limits): array
    {
        $staffLimit = array_key_exists('staff_limit', $limits)
            ? $limits['staff_limit']
            : (!empty($limits['staff_create']) ? null : 0);
        $supplierLimit = array_key_exists('supplier_limit', $limits)
            ? $limits['supplier_limit']
            : (['basic'=>0,'starter'=>1,'standard'=>5,'premium'=>20,'gold'=>50,'enterprise'=>null][$slug] ?? 0);
        $channelLimit = array_key_exists('sales_channels', $limits)
            ? $limits['sales_channels']
            : (['basic'=>1,'starter'=>2,'standard'=>5,'premium'=>10,'gold'=>10,'enterprise'=>null][$slug] ?? 0);
        $defaults = array_fill_keys(array_keys(self::FEATURE_CATALOG), true);
        $defaults['staff_management'] = $staffLimit === null || (int)$staffLimit > 0;
        $defaults['suppliers'] = $supplierLimit === null || (int)$supplierLimit > 0;
        $defaults['sales_channels'] = $channelLimit === null || (int)$channelLimit > 0;
        $defaults['workspace_settings'] = in_array($slug, ['standard','premium','gold','enterprise'], true);
        if (!empty($limits['full_features'])) $defaults = array_fill_keys(array_keys(self::FEATURE_CATALOG), true);
        $configured = is_array($limits['features'] ?? null) ? $limits['features'] : [];
        foreach ($defaults as $key => $default) {
            if (array_key_exists($key, $configured)) $defaults[$key] = (bool)$configured[$key];
        }
        return $defaults;
    }

    public static function summary(PDO $db, int $businessId): array
    {
        $query = $db->prepare(
            'SELECT s.id AS subscription_id,s.status AS subscription_status,s.starts_at,s.ends_at,
                    p.id AS plan_id,p.name AS plan_name,p.slug AS plan_slug,p.price_monthly,p.limits_json
             FROM subscriptions s JOIN subscription_plans p ON p.id=s.plan_id
             WHERE s.business_id=:business_id ORDER BY s.id DESC LIMIT 1'
        );
        $query->execute(['business_id' => $businessId]);
        $row = $query->fetch();
        if (!$row) {
            $query = $db->prepare('SELECT id AS plan_id,name AS plan_name,slug AS plan_slug,price_monthly,limits_json FROM subscription_plans WHERE slug="basic" LIMIT 1');
            $query->execute();
            $row = $query->fetch();
            if (!$row) {
                throw new RuntimeException('Basic subscription plan is not configured.');
            }
            $row['subscription_id'] = null;
            $row['subscription_status'] = 'active';
            $row['starts_at'] = null;
            $row['ends_at'] = null;
        }

        $limits = json_decode((string) ($row['limits_json'] ?? '{}'), true) ?: [];
        if ((($row['subscription_status'] ?? 'active') !== 'active' && ($row['subscription_status'] ?? '') !== 'trial')
            || (!empty($row['ends_at']) && strtotime((string) $row['ends_at'] . ' UTC') < time())) {
            $basicQuery = $db->prepare('SELECT id AS plan_id,name AS plan_name,slug AS plan_slug,price_monthly,limits_json FROM subscription_plans WHERE slug="basic" LIMIT 1');
            $basicQuery->execute();
            $basic = $basicQuery->fetch();
            if ($basic) {
                $limits = json_decode((string) $basic['limits_json'], true) ?: [];
                $row = array_merge($row, $basic, ['subscription_status' => 'expired']);
            }
        }

        $overrideQuery = $db->prepare(
            'SELECT monthly_order_limit,staff_create_allowed,staff_limit_override,reason
             FROM business_subscription_overrides WHERE business_id=:business_id LIMIT 1'
        );
        $overrideQuery->execute(['business_id' => $businessId]);
        $override = $overrideQuery->fetch() ?: [];

        $firstDay = (new \DateTimeImmutable('first day of this month', new \DateTimeZone('UTC')))->format('Y-m-d 00:00:00');
        $ordersQuery = $db->prepare('SELECT COUNT(*) FROM orders WHERE business_id=:business_id AND created_at>=:month_start');
        $ordersQuery->execute(['business_id' => $businessId, 'month_start' => $firstDay]);
        $ordersUsed = (int) $ordersQuery->fetchColumn();

        $staffQuery = $db->prepare(
            'SELECT COUNT(*) FROM business_users bu
             JOIN roles r ON r.id=bu.role_id
             WHERE bu.business_id=:business_id AND bu.status="active" AND r.slug<>"owner"'
        );
        $staffQuery->execute(['business_id' => $businessId]);
        $staffUsed = (int) $staffQuery->fetchColumn();

        $supplierQuery = $db->prepare('SELECT COUNT(*) FROM suppliers WHERE business_id=:business_id AND status="active" AND deleted_at IS NULL');
        $supplierQuery->execute(['business_id' => $businessId]);
        $suppliersUsed = (int) $supplierQuery->fetchColumn();

        $channelQuery = $db->prepare('SELECT COUNT(*) FROM sales_channels WHERE business_id=:business_id AND status="active"');
        $channelQuery->execute(['business_id' => $businessId]);
        $channelsUsed = (int) $channelQuery->fetchColumn();

        $orderLimit = array_key_exists('monthly_order_limit', $override) && $override['monthly_order_limit'] !== null
            ? (int) $override['monthly_order_limit']
            : ($limits['monthly_orders'] ?? null);

        $planStaffLimit = array_key_exists('staff_limit', $limits)
            ? ($limits['staff_limit'] === null ? null : max(0, (int) $limits['staff_limit']))
            : (!empty($limits['staff_create']) ? null : 0);
        if (array_key_exists('staff_create_allowed', $override) && $override['staff_create_allowed'] !== null) {
            $staffLimit = (bool) $override['staff_create_allowed']
                ? (array_key_exists('staff_limit_override', $override) && $override['staff_limit_override'] !== null ? (int) $override['staff_limit_override'] : null)
                : 0;
        } elseif (array_key_exists('staff_limit_override', $override) && $override['staff_limit_override'] !== null) {
            $staffLimit = (int) $override['staff_limit_override'];
        } else {
            $staffLimit = $planStaffLimit;
        }
        $staffCanCreate = $staffLimit === null || $staffUsed < $staffLimit;
        $supplierLimitsByPlan = ['basic' => 1, 'starter' => 1, 'standard' => 5, 'premium' => 20, 'gold' => 50, 'enterprise' => null];
        $supplierLimit = array_key_exists('supplier_limit', $limits)
            ? ($limits['supplier_limit'] === null ? null : max(0, (int) $limits['supplier_limit']))
            : (array_key_exists((string) ($row['plan_slug'] ?? 'basic'), $supplierLimitsByPlan)
                ? $supplierLimitsByPlan[(string) ($row['plan_slug'] ?? 'basic')]
                : 0);
        $channelLimitsByPlan = ['basic' => 1, 'starter' => 2, 'standard' => 5, 'premium' => 10, 'gold' => 10, 'enterprise' => null];
        $channelLimit = array_key_exists('sales_channels', $limits)
            ? ($limits['sales_channels'] === null ? null : max(0, (int) $limits['sales_channels']))
            : (array_key_exists((string) ($row['plan_slug'] ?? 'basic'), $channelLimitsByPlan)
                ? $channelLimitsByPlan[(string) ($row['plan_slug'] ?? 'basic')]
                : 0);

        return [
            'subscription' => $row,
            'plan' => $row,
            'limits' => $limits,
            'override' => $override,
            'orders_used' => $ordersUsed,
            'orders_limit' => $orderLimit,
            'orders_remaining' => $orderLimit === null ? null : max(0, $orderLimit - $ordersUsed),
            'staff_used' => $staffUsed,
            'staff_limit' => $staffLimit,
            'staff_remaining' => $staffLimit === null ? null : max(0, $staffLimit - $staffUsed),
            'staff_create_allowed' => $staffCanCreate,
            'suppliers_used' => $suppliersUsed,
            'suppliers_limit' => $supplierLimit,
            'suppliers_remaining' => $supplierLimit === null ? null : max(0, $supplierLimit - $suppliersUsed),
            'channels_used' => $channelsUsed,
            'channels_limit' => $channelLimit,
            'channels_remaining' => $channelLimit === null ? null : max(0, $channelLimit - $channelsUsed),
            'month_start' => $firstDay,
        ];
    }

    public static function assertCanCreateOrder(PDO $db, int $businessId): void
    {
        $lock = $db->prepare('SELECT id FROM subscriptions WHERE business_id=:business_id FOR UPDATE');
        $lock->execute(['business_id' => $businessId]);
        $lock->fetchColumn();
        $summary = self::summary($db, $businessId);
        $limit = $summary['orders_limit'];
        if ($limit !== null && $summary['orders_used'] >= $limit) {
            throw new RuntimeException('This workspace reached its ' . $summary['plan']['plan_name'] . ' monthly order limit (' . $limit . ' orders). Upgrade the plan or ask the platform administrator for extra access.');
        }
    }

    public static function assertCanCreateStaff(PDO $db, int $businessId): void
    {
        $lock = $db->prepare('SELECT id FROM businesses WHERE id=:business_id FOR UPDATE');
        $lock->execute(['business_id' => $businessId]);
        if (!$lock->fetchColumn()) {
            throw new RuntimeException('Workspace not found.');
        }

        $summary = self::summary($db, $businessId);
        if (!$summary['staff_create_allowed']) {
            $limit = $summary['staff_limit'];
            if ($limit === 0) {
                throw new RuntimeException('The ' . $summary['plan']['plan_name'] . ' plan does not include staff accounts. Upgrade the plan or ask the platform administrator for a staff limit exception.');
            }
            throw new RuntimeException('This workspace reached its staff limit (' . $summary['staff_used'] . '/' . $limit . '). Upgrade the plan or ask the platform administrator for extra staff access.');
        }
    }

    public static function assertCanCreateSupplier(PDO $db, int $businessId): void
    {
        $lock = $db->prepare('SELECT id FROM businesses WHERE id=:business_id FOR UPDATE');
        $lock->execute(['business_id' => $businessId]);
        if (!$lock->fetchColumn()) {
            throw new RuntimeException('Workspace not found.');
        }

        $summary = self::summary($db, $businessId);
        $limit = $summary['suppliers_limit'];
        if ($limit !== null && $summary['suppliers_used'] >= $limit) {
            if ($limit === 0) {
                throw new RuntimeException('The ' . $summary['plan']['plan_name'] . ' plan does not include supplier accounts. Upgrade the plan to manage suppliers.');
            }
            throw new RuntimeException('This workspace reached its supplier limit (' . $summary['suppliers_used'] . '/' . $limit . '). Upgrade the plan to manage more suppliers.');
        }
    }

    public static function assertCanCreateSalesChannel(PDO $db, int $businessId): void
    {
        $lock = $db->prepare('SELECT id FROM businesses WHERE id=:business_id FOR UPDATE');
        $lock->execute(['business_id' => $businessId]);
        if (!$lock->fetchColumn()) {
            throw new RuntimeException('Workspace not found.');
        }

        $summary = self::summary($db, $businessId);
        $limit = $summary['channels_limit'];
        if ($limit !== null && $summary['channels_used'] >= $limit) {
            throw new RuntimeException('The ' . $summary['plan']['plan_name'] . ' plan includes ' . $limit . ' active sales channel' . ($limit === 1 ? '' : 's') . '. Upgrade the plan to add or activate more channels.');
        }
    }
}
