<?php

declare(strict_types=1);

namespace App\Controllers;

final class DashboardController extends Controller
{
    public function index(): void
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'dashboard.view');
        $businessId = (int) $business['id'];

        $metrics = [];
        foreach ([
            'orders' => 'SELECT COUNT(*) FROM orders WHERE business_id = :business_id AND deleted_at IS NULL',
            'products' => 'SELECT COUNT(*) FROM products WHERE business_id = :business_id AND deleted_at IS NULL',
            'customers' => 'SELECT COUNT(*) FROM customers WHERE business_id = :business_id AND deleted_at IS NULL',
            'low_stock' => 'SELECT COUNT(*) FROM stock_levels WHERE business_id = :business_id AND quantity - reserved_quantity <= low_stock_threshold',
        ] as $key => $sql) {
            $statement = $this->db->prepare($sql);
            $statement->execute(['business_id' => $businessId]);
            $metrics[$key] = (int) $statement->fetchColumn();
        }

        $timezone = new \DateTimeZone($business['timezone']);
        $localStart = new \DateTimeImmutable('today', $timezone);
        $utcStart = $localStart->setTimezone(new \DateTimeZone('UTC'));
        $utcEnd = $localStart->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'));
        $today = $this->db->prepare(
            'SELECT COALESCE(SUM(total), 0) FROM orders
             WHERE business_id = :business_id AND order_status = "delivered"
               AND created_at >= :start_at AND created_at < :end_at'
        );
        $today->execute([
            'business_id' => $businessId,
            'start_at' => $utcStart->format('Y-m-d H:i:s'),
            'end_at' => $utcEnd->format('Y-m-d H:i:s'),
        ]);
        $metrics['today_revenue'] = (string) $today->fetchColumn();

        $dailySelect = [];
        $dailyParams = ['business_id' => $businessId];
        $chartDays = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = $localStart->modify('-' . $offset . ' days');
            $nextDay = $day->modify('+1 day');
            $index = 6 - $offset;
            $start = $day->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $end = $nextDay->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $dailySelect[] = 'SUM(CASE WHEN created_at >= :orders_start_' . $index . ' AND created_at < :orders_end_' . $index . ' THEN 1 ELSE 0 END) AS orders_' . $index;
            $dailySelect[] = 'COALESCE(SUM(CASE WHEN created_at >= :revenue_start_' . $index . ' AND created_at < :revenue_end_' . $index . ' AND order_status="delivered" THEN total ELSE 0 END),0) AS revenue_' . $index;
            $dailyParams['orders_start_' . $index] = $start;
            $dailyParams['orders_end_' . $index] = $end;
            $dailyParams['revenue_start_' . $index] = $start;
            $dailyParams['revenue_end_' . $index] = $end;
            $chartDays[] = ['date' => $day->format('Y-m-d'), 'label' => $day->format('D')];
        }
        $rangeStart = $localStart->modify('-6 days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $rangeEnd = $localStart->modify('+1 day')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $dailyParams['range_start'] = $rangeStart;
        $dailyParams['range_end'] = $rangeEnd;
        $dailyQuery = $this->db->prepare(
            'SELECT ' . implode(',', $dailySelect) . ' FROM orders
             WHERE business_id=:business_id AND deleted_at IS NULL
               AND created_at >= :range_start AND created_at < :range_end'
        );
        $dailyQuery->execute($dailyParams);
        $dailyTotals = $dailyQuery->fetch() ?: [];
        $salesActivity = [];
        foreach ($chartDays as $index => $day) {
            $salesActivity[] = $day + [
                'orders' => (int) ($dailyTotals['orders_' . $index] ?? 0),
                'revenue' => (float) ($dailyTotals['revenue_' . $index] ?? 0),
            ];
        }

        $statusQuery = $this->db->prepare(
            'SELECT order_status,COUNT(*) AS order_count FROM orders
             WHERE business_id=:business_id AND deleted_at IS NULL GROUP BY order_status'
        );
        $statusQuery->execute(['business_id' => $businessId]);
        $orderStatuses = $statusQuery->fetchAll();
        $canViewOrders = $this->hasPermission($business, 'orders.view');
        $recentOrders = [];
        if ($canViewOrders) {
            $recentOrdersQuery = $this->db->prepare(
                'SELECT id,order_number,customer_name,total,order_status,created_at
                 FROM orders WHERE business_id=:business_id AND deleted_at IS NULL
                 ORDER BY created_at DESC,id DESC LIMIT 6'
            );
            $recentOrdersQuery->execute(['business_id' => $businessId]);
            $recentOrders = $recentOrdersQuery->fetchAll();
        }

        $this->render('dashboard/index', [
            'business' => $business,
            'metrics' => $metrics,
            'localDate' => $localStart->format('Y-m-d'),
            'salesActivity' => $salesActivity,
            'orderStatuses' => $orderStatuses,
            'recentOrders' => $recentOrders,
            'canViewOrders' => $canViewOrders,
        ]);
    }
}
