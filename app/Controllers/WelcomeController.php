<?php

declare(strict_types=1);

namespace App\Controllers;

final class WelcomeController extends Controller
{
    public function index(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $userQuery = $this->db->prepare('SELECT name FROM users WHERE id=:user_id AND deleted_at IS NULL LIMIT 1');
        $userQuery->execute(['user_id' => $userId]);
        $businessId = (int) $business['id'];
        $one = function (string $sql) use ($businessId): int {
            $query = $this->db->prepare($sql);
            $query->execute(['business_id' => $businessId]);
            return (int) $query->fetchColumn();
        };
        $metricQuery = function (string $sql, array $extraParams = []) use ($businessId): array {
            $query = $this->db->prepare($sql);
            $params = array_merge(['business_id' => $businessId], $extraParams);
            foreach (array_keys($params) as $name) {
                if (!str_contains($sql, ':' . $name)) unset($params[$name]);
            }
            $query->execute($params);
            return $query->fetch(\PDO::FETCH_ASSOC) ?: [];
        };

        $orders = $metricQuery('SELECT COUNT(*) AS total,
            COALESCE(SUM(order_status IN ("pending","confirmed","processing")),0) AS open_orders,
            COALESCE(SUM(fulfillment_status IN ("unfulfilled","reserved","packed")),0) AS to_fulfill,
            COALESCE(SUM(fulfillment_status="shipped"),0) AS shipped,
            COALESCE(SUM(order_status="delivered" AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(),"%Y-%m-01")),0) AS delivered_month,
            COALESCE(SUM(CASE WHEN order_status="delivered" AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(),"%Y-%m-01") THEN total ELSE 0 END),0) AS sales_month
            FROM orders WHERE business_id=:business_id AND deleted_at IS NULL');
        $products = $metricQuery('SELECT COUNT(*) AS total,COALESCE(SUM(status="active"),0) AS active FROM products WHERE business_id=:business_id AND deleted_at IS NULL');
        $inventory = $metricQuery('SELECT COUNT(DISTINCT variant_id) AS variants,COALESCE(SUM(quantity-reserved_quantity),0) AS available,
            COALESCE(SUM(quantity-reserved_quantity<=low_stock_threshold),0) AS low_stock FROM stock_levels WHERE business_id=:business_id');
        $customers = $metricQuery('SELECT COUNT(*) AS total,
            (SELECT COUNT(*) FROM (SELECT customer_id FROM orders WHERE business_id=:repeat_business AND deleted_at IS NULL AND customer_id IS NOT NULL GROUP BY customer_id HAVING COUNT(*)>1) repeat_customers) AS repeat_customers
            FROM customers WHERE business_id=:business_id AND deleted_at IS NULL', ['repeat_business' => $businessId]);
        $suppliers = $metricQuery('SELECT COUNT(*) AS total,COALESCE(SUM(status="active"),0) AS active FROM suppliers WHERE business_id=:business_id AND deleted_at IS NULL');
        $returns = $metricQuery('SELECT COUNT(*) AS total,COALESCE(SUM(status IN ("requested","approved","inspecting")),0) AS open_returns FROM returns WHERE business_id=:business_id');
        $finance = $metricQuery('SELECT (SELECT COUNT(*) FROM accounts WHERE business_id=:account_business AND status="active") AS accounts,
            (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE business_id=:expense_business AND expense_date >= DATE_FORMAT(CURDATE(),"%Y-%m-01")) AS monthly_expenses', ['account_business' => $businessId, 'expense_business' => $businessId]);
        $subscription = $metricQuery('SELECT p.name AS plan_name,p.limits_json FROM subscriptions s JOIN subscription_plans p ON p.id=s.plan_id WHERE s.business_id=:business_id ORDER BY s.id DESC LIMIT 1');
        $orderUsage = $one('SELECT COUNT(*) FROM orders WHERE business_id=:business_id AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(),"%Y-%m-01") AND deleted_at IS NULL');
        $orderLimit = null;
        if ($subscription) {
            $planLimits = json_decode((string) ($subscription['limits_json'] ?? '{}'), true) ?: [];
            $orderLimit = $planLimits['monthly_orders'] ?? null;
        }
        $staffCount = $one('SELECT COUNT(*) FROM business_users bu JOIN roles r ON r.id=bu.role_id WHERE bu.business_id=:business_id AND bu.status="active" AND r.slug<>"owner"');
        $channelCount = $one('SELECT COUNT(*) FROM sales_channels WHERE business_id=:business_id AND status="active"');
        $imageCount = $one('SELECT COUNT(*) FROM product_images WHERE business_id=:business_id');
        $attributeCount = $one('SELECT COUNT(*) FROM product_attributes WHERE business_id=:business_id');
        $categoryCount = $one('SELECT COUNT(*) FROM categories WHERE business_id=:business_id AND deleted_at IS NULL');
        $brandCount = $one('SELECT COUNT(*) FROM brands WHERE business_id=:business_id AND deleted_at IS NULL');
        $invoiceCount = $metricQuery('SELECT COUNT(*) AS total,COALESCE(SUM(pdf_path IS NULL OR pdf_path=""),0) AS not_printed FROM invoices WHERE business_id=:business_id');
        $couriers = $metricQuery('SELECT (SELECT COUNT(*) FROM courier_accounts WHERE business_id=:accounts_business AND enabled=1) AS accounts,
            (SELECT COUNT(*) FROM shipments WHERE business_id=:shipments_business AND status NOT IN ("delivered","cancelled","returned")) AS in_transit', ['accounts_business' => $businessId, 'shipments_business' => $businessId]);
        $ticketCount = $one('SELECT COUNT(*) FROM support_tickets WHERE business_id=:business_id AND status IN ("open","pending")');
        $logoSet = !empty($business['logo_path']);
        $pageInfo = [
            '/dashboard' => [number_format((int) $orders['total']) . ' total orders', number_format((int) $orders['open_orders']) . ' need attention'],
            '/orders' => [number_format((int) $orders['total']) . ' orders', number_format((int) $orders['open_orders']) . ' pending / in progress'],
            '/orders/new' => ['Quick order entry', 'Customer / products / delivery'],
            '/products' => [number_format((int) $products['total']) . ' products', number_format((int) $products['active']) . ' active'],
            '/base-units' => [number_format($attributeCount) . ' product attributes', number_format($categoryCount) . ' categories / ' . number_format($brandCount) . ' brands'],
            '/product-gallery' => [number_format((int) $products['total']) . ' products', number_format($imageCount) . ' product photos'],
            '/channels' => [number_format($channelCount) . ' active sales channels', 'Track order sources'],
            '/fulfillment' => [number_format((int) $orders['to_fulfill']) . ' to fulfill', number_format((int) $orders['shipped']) . ' shipped'],
            '/invoices' => [number_format((int) $invoiceCount['total']) . ' invoices', number_format((int) $invoiceCount['not_printed']) . ' awaiting print'],
            '/inventory' => [number_format((int) $inventory['available']) . ' pcs available', number_format((int) $inventory['low_stock']) . ' low-stock variants'],
            '/customers' => [number_format((int) $customers['total']) . ' customers', number_format((int) $customers['repeat_customers']) . ' repeat customers'],
            '/suppliers' => [number_format((int) $suppliers['active']) . ' active suppliers', number_format((int) $suppliers['total']) . ' supplier records'],
            '/returns' => [number_format((int) $returns['open_returns']) . ' returns to review', number_format((int) $returns['total']) . ' return records'],
            '/couriers' => [number_format((int) $couriers['accounts']) . ' enabled courier accounts', number_format((int) $couriers['in_transit']) . ' parcels in transit'],
            '/finance' => [number_format((int) $finance['accounts']) . ' active accounts', 'This month expenses: ' . $business['currency'] . ' ' . number_format((float) $finance['monthly_expenses'], 0)],
            '/staff' => [number_format($staffCount) . ' active staff', 'Manage team access and roles'],
            '/reports' => [number_format((int) $orders['delivered_month']) . ' delivered this month', 'Sales: ' . $business['currency'] . ' ' . number_format((float) $orders['sales_month'], 0)],
            '/settings' => [$logoSet ? 'Workspace logo configured' : 'Workspace logo not set', 'Invoice and document preferences'],
            '/subscription' => [$subscription['plan_name'] ?? 'Basic plan', number_format($orderUsage) . ' orders used this month' . ($orderLimit === null ? '' : ' / ' . number_format((int) $orderLimit))],
            '/support' => [number_format($ticketCount) . ' open support tickets', 'View replies and submit a request'],
        ];

        $this->render('dashboard/welcome', [
            'authenticated' => true,
            'activeNav' => 'welcome',
            'business' => $business,
            'userName' => (string) ($userQuery->fetchColumn() ?: 'there'),
            'pageInfo' => $pageInfo,
        ]);
    }
}
