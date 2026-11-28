<?php

declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class AnalyticsController extends Controller
{
    public function customers(): void
    {
        [$context, $from, $to] = $this->reportContext();
        $businessId = (int) $context['business']['id'];
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $segment = in_array($_GET['segment'] ?? '', ['all', 'repeat', 'royal', 'single'], true) ? (string) $_GET['segment'] : 'all';
        $where = 'o.business_id=:business_id AND o.deleted_at IS NULL AND o.created_at>=:from_date AND o.created_at<DATE_ADD(:to_date,INTERVAL 1 DAY)';
        $params = ['business_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        $having = [];
        if ($search !== '') { $where .= ' AND (o.customer_name LIKE :search_name OR o.customer_phone LIKE :search_phone)'; $params['search_name'] = '%' . $search . '%'; $params['search_phone'] = '%' . $search . '%'; }
        if ($segment === 'repeat') $having[] = 'order_count>=2';
        if ($segment === 'royal') $having[] = 'order_count>=5';
        if ($segment === 'single') $having[] = 'order_count=1';
        $havingSql = $having ? ' HAVING ' . implode(' AND ', $having) : '';
        $groupSql = 'SELECT MAX(o.customer_name) AS customer_name,o.customer_phone,COUNT(*) AS order_count,SUM(o.order_status="delivered") AS delivered_count,SUM(o.order_status IN ("cancelled","returned")) AS unsuccessful_count,COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN o.total ELSE 0 END),0) AS delivered_value,COALESCE(AVG(o.total),0) AS average_order_value,MAX(o.created_at) AS last_order_at FROM orders o WHERE ' . $where . ' GROUP BY o.customer_phone';
        $summary = $this->db->prepare('SELECT COUNT(*) AS customers,COALESCE(SUM(order_count>1),0) AS repeat_customers,COALESCE(SUM(order_count>=5),0) AS royal_customers,COALESCE(SUM(order_count),0) AS orders,COALESCE(SUM(delivered_value),0) AS delivered_value FROM (' . $groupSql . ') customer_groups');
        $summary->execute($params); $metrics = $summary->fetch(PDO::FETCH_ASSOC) ?: [];
        $count = $this->db->prepare('SELECT COUNT(*) FROM (' . $groupSql . $havingSql . ') filtered_customers'); $count->execute($params);
        if (($_GET['export'] ?? '') === 'csv') {
            $export = $this->db->prepare('SELECT * FROM (' . $groupSql . $havingSql . ') filtered_customers ORDER BY order_count DESC,delivered_value DESC,last_order_at DESC'); $export->execute($params);
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="customer-analytics-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'wb'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Customer', 'Phone', 'Orders', 'Delivered', 'Returned or cancelled', 'Average order value', 'Delivered value', 'Last order']);
            foreach ($export->fetchAll(PDO::FETCH_ASSOC) as $row) fputcsv($out, [$row['customer_name'], $row['customer_phone'], $row['order_count'], $row['delivered_count'], $row['unsuccessful_count'], $row['average_order_value'], $row['delivered_value'], $row['last_order_at']]);
            fclose($out); exit;
        }
        $pagination = $this->pagination((int) $count->fetchColumn());
        $query = $this->db->prepare('SELECT * FROM (' . $groupSql . $havingSql . ') filtered_customers ORDER BY order_count DESC,delivered_value DESC,last_order_at DESC LIMIT ' . (int) $pagination['perPage'] . ' OFFSET ' . (int) $pagination['offset']);
        $query->execute($params);
        $this->renderReport('analytics/customers', ['metrics' => $metrics, 'rows' => $query->fetchAll(PDO::FETCH_ASSOC), 'from' => $from, 'to' => $to, 'search' => $search, 'segment' => $segment, 'pagination' => $pagination, 'paginationPath' => '/analytics/customers', 'activeNav' => 'analytics-customers', 'pageTitle' => 'Customer analytics']);
    }

    public function articles(): void
    {
        [$context, $from, $to] = $this->reportContext();
        $businessId = (int) $context['business']['id'];
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $category = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT); $category = $category && $category > 0 ? (int) $category : null;
        $brand = filter_var($_GET['brand'] ?? null, FILTER_VALIDATE_INT); $brand = $brand && $brand > 0 ? (int) $brand : null;
        $status = in_array($_GET['status'] ?? '', ['all','delivered','returned','cancelled'], true) ? (string) $_GET['status'] : 'all';
        $where = 'o.business_id=:business_order_id AND oi.business_id=:business_item_id AND o.deleted_at IS NULL AND o.created_at>=:from_date AND o.created_at<DATE_ADD(:to_date,INTERVAL 1 DAY)';
        $params = ['business_order_id' => $businessId, 'business_item_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        if ($search !== '') { $where .= ' AND (oi.product_name LIKE :search_name OR oi.sku LIKE :search_sku)'; $params['search_name'] = '%' . $search . '%'; $params['search_sku'] = '%' . $search . '%'; }
        if ($category) { $where .= ' AND p.category_id=:category_id'; $params['category_id'] = $category; }
        if ($brand) { $where .= ' AND p.brand_id=:brand_id'; $params['brand_id'] = $brand; }
        if ($status !== 'all') { $where .= ' AND o.order_status=:order_status'; $params['order_status'] = $status; }
        $join = ' FROM order_items oi JOIN orders o ON o.id=oi.order_id AND o.business_id=oi.business_id LEFT JOIN product_variants pv ON pv.id=oi.variant_id AND pv.business_id=oi.business_id LEFT JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id LEFT JOIN categories c ON c.id=p.category_id AND c.business_id=p.business_id LEFT JOIN brands b ON b.id=p.brand_id AND b.business_id=p.business_id WHERE ' . $where;
        $aggregate = 'SELECT COALESCE(p.id,0) AS product_id,COALESCE(p.name,oi.product_name) AS product_name,COALESCE(p.code,oi.sku,"-") AS product_code,COALESCE(c.name,"Uncategorized") AS category_name,COALESCE(b.name,"-") AS brand_name,COUNT(DISTINCT o.id) AS order_count,COALESCE(SUM(oi.quantity),0) AS units,COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN oi.quantity ELSE 0 END),0) AS delivered_units,COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN oi.line_total ELSE 0 END),0) AS delivered_sales,COALESCE(SUM(CASE WHEN o.order_status="returned" THEN oi.quantity ELSE 0 END),0) AS returned_units,COALESCE(SUM(CASE WHEN o.order_status="cancelled" THEN oi.quantity ELSE 0 END),0) AS cancelled_units' . $join . ' GROUP BY p.id,COALESCE(p.name,oi.product_name),COALESCE(p.code,oi.sku,"-"),c.name,b.name';
        $summary = $this->db->prepare('SELECT COUNT(DISTINCT oi.product_name) AS products,COALESCE(SUM(oi.quantity),0) AS units,COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN oi.line_total ELSE 0 END),0) AS delivered_sales,COUNT(DISTINCT o.id) AS orders' . $join);
        $summary->execute($params); $metrics = $summary->fetch(PDO::FETCH_ASSOC) ?: [];
        $count = $this->db->prepare('SELECT COUNT(*) FROM (' . $aggregate . ') article_rows'); $count->execute($params);
        if (($_GET['export'] ?? '') === 'csv') {
            $export = $this->db->prepare('SELECT * FROM (' . $aggregate . ') article_rows ORDER BY delivered_sales DESC,units DESC'); $export->execute($params);
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="article-breakdown-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'wb'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Product', 'Code / SKU', 'Brand', 'Category', 'Orders', 'Units ordered', 'Delivered units', 'Returned units', 'Cancelled units', 'Delivered sales']);
            foreach ($export->fetchAll(PDO::FETCH_ASSOC) as $row) fputcsv($out, [$row['product_name'], $row['product_code'], $row['brand_name'], $row['category_name'], $row['order_count'], $row['units'], $row['delivered_units'], $row['returned_units'], $row['cancelled_units'], $row['delivered_sales']]);
            fclose($out); exit;
        }
        $pagination = $this->pagination((int) $count->fetchColumn());
        $query = $this->db->prepare('SELECT * FROM (' . $aggregate . ') article_rows ORDER BY delivered_sales DESC,units DESC LIMIT ' . (int) $pagination['perPage'] . ' OFFSET ' . (int) $pagination['offset']);
        $query->execute($params);
        $filterQuery = $this->db->prepare('SELECT id,name FROM categories WHERE business_id=:business_id AND status="active" ORDER BY name'); $filterQuery->execute(['business_id' => $businessId]); $categories = $filterQuery->fetchAll(PDO::FETCH_ASSOC);
        $filterQuery = $this->db->prepare('SELECT id,name FROM brands WHERE business_id=:business_id AND status="active" ORDER BY name'); $filterQuery->execute(['business_id' => $businessId]); $brands = $filterQuery->fetchAll(PDO::FETCH_ASSOC);
        $this->renderReport('analytics/articles', ['metrics' => $metrics, 'rows' => $query->fetchAll(PDO::FETCH_ASSOC), 'from' => $from, 'to' => $to, 'search' => $search, 'category' => $category, 'brand' => $brand, 'status' => $status, 'categories' => $categories, 'brands' => $brands, 'pagination' => $pagination, 'paginationPath' => '/analytics/articles', 'activeNav' => 'analytics-articles', 'pageTitle' => 'Article breakdown']);
    }

    public function sizes(): void
    {
        [$context, $from, $to] = $this->reportContext();
        $businessId = (int) $context['business']['id'];
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $where = 'o.business_id=:business_order_id AND oi.business_id=:business_item_id AND o.deleted_at IS NULL AND o.created_at>=:from_date AND o.created_at<DATE_ADD(:to_date,INTERVAL 1 DAY)';
        $params = ['business_order_id' => $businessId, 'business_item_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        if ($search !== '') { $where .= ' AND (oi.product_name LIKE :search_name OR oi.sku LIKE :search_sku)'; $params['search_name'] = '%' . $search . '%'; $params['search_sku'] = '%' . $search . '%'; }
        $query = $this->db->prepare('SELECT oi.product_name,oi.sku,oi.variant_description,oi.quantity,oi.line_total,o.id AS order_id,o.order_status FROM order_items oi JOIN orders o ON o.id=oi.order_id AND o.business_id=oi.business_id WHERE ' . $where . ' ORDER BY oi.id');
        $query->execute($params);
        $sizes = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $size = 'Unspecified';
            foreach (preg_split('/\s*\/\s*/u', (string) ($line['variant_description'] ?? '')) ?: [] as $attribute) {
                if (preg_match('/\A\s*(?:size|সাইজ)\s*:\s*(.*?)\s*\z/ui', $attribute, $match) && $match[1] !== '') { $size = trim($match[1]); break; }
            }
            if (!isset($sizes[$size])) $sizes[$size] = ['size' => $size, 'units' => 0.0, 'delivered_units' => 0.0, 'delivered_sales' => 0.0, 'returned_units' => 0.0, 'cancelled_units' => 0.0, 'orders' => []];
            $sizes[$size]['units'] += (float) $line['quantity'];
            $sizes[$size]['orders'][(int) $line['order_id']] = true;
            if ($line['order_status'] === 'delivered') { $sizes[$size]['delivered_units'] += (float) $line['quantity']; $sizes[$size]['delivered_sales'] += (float) $line['line_total']; }
            if ($line['order_status'] === 'returned') $sizes[$size]['returned_units'] += (float) $line['quantity'];
            if ($line['order_status'] === 'cancelled') $sizes[$size]['cancelled_units'] += (float) $line['quantity'];
        }
        foreach ($sizes as &$sizeRow) $sizeRow['order_count'] = count($sizeRow['orders']); unset($sizeRow);
        $rows = array_values($sizes); usort($rows, static fn (array $a, array $b): int => $b['units'] <=> $a['units']);
        $metrics = ['sizes' => count($rows), 'units' => array_sum(array_column($rows, 'units')), 'delivered_units' => array_sum(array_column($rows, 'delivered_units')), 'delivered_sales' => array_sum(array_column($rows, 'delivered_sales')), 'unspecified_units' => (float) ($sizes['Unspecified']['units'] ?? 0)];
        if (($_GET['export'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="size-breakdown-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'wb'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Size', 'Orders', 'Units ordered', 'Delivered units', 'Returned units', 'Cancelled units', 'Delivered sales']);
            foreach ($rows as $row) fputcsv($out, [$row['size'], count($row['orders']), $row['units'], $row['delivered_units'], $row['returned_units'], $row['cancelled_units'], $row['delivered_sales']]);
            fclose($out); exit;
        }
        $pagination = $this->pagination(count($rows));
        $rows = array_slice($rows, (int) $pagination['offset'], (int) $pagination['perPage']);
        foreach ($rows as &$row) unset($row['orders']); unset($row);
        $this->renderReport('analytics/sizes', ['metrics' => $metrics, 'rows' => $rows, 'from' => $from, 'to' => $to, 'search' => $search, 'pagination' => $pagination, 'paginationPath' => '/analytics/sizes', 'activeNav' => 'analytics-sizes', 'pageTitle' => 'Size breakdown']);
    }

    public function areas(): void
    {
        [$context, $from, $to] = $this->reportContext();
        $businessId = (int) $context['business']['id'];
        $level = ($_GET['level'] ?? 'district') === 'upazila' ? 'upazila' : 'district';
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $where = 'o.business_id=:business_id AND o.deleted_at IS NULL AND o.created_at>=:from_date AND o.created_at<DATE_ADD(:to_date,INTERVAL 1 DAY)';
        $params = ['business_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        if ($search !== '') { $where .= ' AND (o.district_name LIKE :district_search OR o.upazila_name LIKE :upazila_search)'; $params['district_search'] = '%' . $search . '%'; $params['upazila_search'] = '%' . $search . '%'; }
        $areaExpression = $level === 'district' ? 'COALESCE(o.district_name,"Not recorded")' : 'COALESCE(o.upazila_name,"Thana not specified")';
        $groupBy = $level === 'district' ? $areaExpression : 'COALESCE(o.district_name,"Not recorded"),' . $areaExpression;
        $aggregate = 'SELECT ' . $areaExpression . ' AS area,COALESCE(o.district_name,"Not recorded") AS district,COUNT(*) AS orders,SUM(o.order_status="delivered") AS delivered,SUM(o.order_status="cancelled") AS cancelled,SUM(o.order_status="returned") AS returned,COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN o.total ELSE 0 END),0) AS delivered_sales,COALESCE(SUM(o.total),0) AS order_value,COALESCE(AVG(o.total),0) AS average_order_value,MAX(o.created_at) AS latest_order' . ' FROM orders o WHERE ' . $where . ' GROUP BY ' . $groupBy;
        $summary = $this->db->prepare('SELECT COUNT(*) AS areas,COALESCE(SUM(orders),0) AS orders,COALESCE(SUM(delivered),0) AS delivered,COALESCE(SUM(cancelled),0) AS cancelled,COALESCE(SUM(returned),0) AS returned,COALESCE(SUM(delivered_sales),0) AS delivered_sales FROM (' . $aggregate . ') area_rows');
        $summary->execute($params); $metrics = $summary->fetch(PDO::FETCH_ASSOC) ?: [];
        $count = $this->db->prepare('SELECT COUNT(*) FROM (' . $aggregate . ') area_rows'); $count->execute($params);
        if (($_GET['export'] ?? '') === 'csv') {
            $export = $this->db->prepare('SELECT * FROM (' . $aggregate . ') area_rows ORDER BY orders DESC,delivered_sales DESC'); $export->execute($params);
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="area-analytics-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'wb'); fwrite($out, "\xEF\xBB\xBF"); fputcsv($out, ['Area', 'District', 'Orders', 'Delivered', 'Cancelled', 'Returned', 'Delivered sales', 'Order value', 'Average order value', 'Latest order']);
            foreach ($export->fetchAll(PDO::FETCH_ASSOC) as $row) fputcsv($out, [$row['area'], $row['district'], $row['orders'], $row['delivered'], $row['cancelled'], $row['returned'], $row['delivered_sales'], $row['order_value'], $row['average_order_value'], $row['latest_order']]);
            fclose($out); exit;
        }
        $pagination = $this->pagination((int) $count->fetchColumn());
        $query = $this->db->prepare('SELECT * FROM (' . $aggregate . ') area_rows ORDER BY orders DESC,delivered_sales DESC LIMIT ' . (int) $pagination['perPage'] . ' OFFSET ' . (int) $pagination['offset']);
        $query->execute($params);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        $this->renderReport('analytics/areas', ['metrics' => $metrics, 'rows' => $rows, 'from' => $from, 'to' => $to, 'search' => $search, 'level' => $level, 'pagination' => $pagination, 'paginationPath' => '/analytics/areas', 'activeNav' => 'analytics-areas', 'pageTitle' => 'Area analytics']);
    }

    private function reportContext(): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'reports.view');
        $zone = new \DateTimeZone('Asia/Dhaka'); $today = new \DateTimeImmutable('today', $zone);
        $from = (string) ($_GET['from'] ?? $today->modify('first day of this month')->format('Y-m-d'));
        $to = (string) ($_GET['to'] ?? $today->format('Y-m-d'));
        $valid = static function (string $date): bool { $parts = explode('-', $date); return count($parts) === 3 && checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0)); };
        if (!$valid($from)) $from = $today->modify('first day of this month')->format('Y-m-d');
        if (!$valid($to)) $to = $today->format('Y-m-d');
        if ($from > $to) [$from, $to] = [$to, $from];
        return [['business' => $business, 'user_id' => $userId], $from, $to];
    }

    private function renderReport(string $view, array $data): void
    {
        $business = $this->tenant->requireBusiness($this->requireUser());
        $this->render($view, array_merge($data, ['business' => $business, 'authenticated' => true]));
    }
}
