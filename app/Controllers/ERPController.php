<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\WorkspaceTheme;
use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use PDO;
use Throwable;
use App\Services\CredentialVault;
use App\Services\SteadfastCourierClient;
use App\Services\ActivityLogger;
use Picqer\Barcode\BarcodeGeneratorSVG;

final class ERPController extends Controller
{
    private const MAX_DOCUMENT_LOGO_BYTES = 5242880;

    public function orders(): void
    {
        $context = $this->context('orders.view');
        $businessId = (int) $context['business']['id'];
        $search = trim((string) ($_GET['q'] ?? ''));
        $statusFilter = (string) ($_GET['status'] ?? '');
        $sort = (string) ($_GET['sort'] ?? 'newest');
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : '';
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : '';
        $productFilter = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['default' => 0, 'min_range' => 0]]);
        $allowedStatuses = ['pending_stock','pending','confirmed','processing','ready_to_ship','shipped','delivered','cancelled','returned'];
        $orderBy = match ($sort) {
            'oldest' => 'o.created_at ASC',
            'total_high' => 'o.total DESC',
            'total_low' => 'o.total ASC',
            'customer' => 'o.customer_name ASC',
            default => 'o.created_at DESC',
        };
        $where = 'o.business_id=:business_id AND o.deleted_at IS NULL';
        $params = ['business_id' => $businessId];
        if ($search !== '') {
            $where .= ' AND (o.order_number LIKE :search_number OR o.customer_name LIKE :search_name OR o.customer_phone LIKE :search_phone
                OR EXISTS (SELECT 1 FROM sales_channels sc WHERE sc.id=o.channel_id AND sc.business_id=o.business_id AND sc.name LIKE :search_channel)
                OR EXISTS (SELECT 1 FROM sales_channel_sources ss WHERE ss.id=o.source_id AND ss.business_id=o.business_id AND ss.name LIKE :search_source)
                OR EXISTS (SELECT 1 FROM business_users sb INNER JOIN users su ON su.id=sb.user_id WHERE sb.id=o.taken_by_membership_id AND sb.business_id=o.business_id AND su.name LIKE :search_taken_by))';
            $params['search_number'] = '%' . $search . '%';
            $params['search_name'] = '%' . $search . '%';
            $params['search_phone'] = '%' . $search . '%';
            $params['search_channel'] = '%' . $search . '%';
            $params['search_source'] = '%' . $search . '%';
            $params['search_taken_by'] = '%' . $search . '%';
        }
        if ($statusFilter === 'pending_stock') {
            $where .= ' AND o.order_status="pending" AND o.fulfillment_status="unfulfilled"
                AND NOT EXISTS (SELECT 1 FROM shipments pending_shipment WHERE pending_shipment.business_id=o.business_id AND pending_shipment.order_id=o.id)';
        } elseif (in_array($statusFilter, $allowedStatuses, true)) {
            $where .= ' AND o.order_status=:status';
            $params['status'] = $statusFilter;
        }
        if ($dateFrom !== '') {
            $where .= ' AND o.created_at>=:date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== '') {
            $where .= ' AND o.created_at<:date_to';
            $params['date_to'] = date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00';
        }
        if ($productFilter > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM order_items filter_oi INNER JOIN product_variants filter_pv ON filter_pv.id=filter_oi.variant_id AND filter_pv.business_id=filter_oi.business_id WHERE filter_oi.business_id=o.business_id AND filter_oi.order_id=o.id AND filter_pv.product_id=:filter_product_id)';
            $params['filter_product_id'] = $productFilter;
        }
        $productOptionsQuery = $this->db->prepare('SELECT id,name,code FROM products WHERE business_id=:business_id AND deleted_at IS NULL ORDER BY name');
        $productOptionsQuery->execute(['business_id' => $businessId]);
        $countQuery = $this->db->prepare('SELECT COUNT(*) FROM orders o WHERE ' . $where);
        $countQuery->execute($params);
        $pagination = $this->pagination((int) $countQuery->fetchColumn());
        $orders = $this->db->prepare(
            'SELECT o.*,
                    (SELECT c.name FROM sales_channels c WHERE c.id=o.channel_id AND c.business_id=o.business_id) AS channel_name,
                    (SELECT s.name FROM sales_channel_sources s WHERE s.id=o.source_id AND s.business_id=o.business_id) AS source_name,
                    COALESCE(
                      (SELECT u.name FROM business_users bu INNER JOIN users u ON u.id=bu.user_id WHERE bu.id=o.taken_by_membership_id AND bu.business_id=o.business_id),
                      (SELECT creator.name FROM users creator WHERE creator.id=o.created_by),
                      "Unassigned"
                    ) AS taken_by_name,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id=o.id) AS item_count,
                    (SELECT i.id FROM invoices i WHERE i.order_id=o.id AND i.business_id=:invoice_id_business_id ORDER BY i.id DESC LIMIT 1) AS invoice_id,
                    (SELECT i.invoice_number FROM invoices i WHERE i.order_id=o.id AND i.business_id=:invoice_number_business_id ORDER BY i.id DESC LIMIT 1) AS invoice_number,
                    (SELECT h.notes FROM order_status_histories h
                     WHERE h.business_id=:history_business_id AND h.order_id=o.id AND h.to_status="cancelled"
                     ORDER BY h.id DESC LIMIT 1) AS cancellation_note,
                    (SELECT s.id FROM shipments s WHERE s.order_id=o.id AND s.business_id=:shipment_id_business_id ORDER BY s.id DESC LIMIT 1) AS shipment_id,
                    (SELECT s.consignment_id FROM shipments s WHERE s.order_id=o.id AND s.business_id=:consignment_business_id ORDER BY s.id DESC LIMIT 1) AS consignment_id,
                    (SELECT s.status FROM shipments s WHERE s.order_id=o.id AND s.business_id=:shipment_status_business_id ORDER BY s.id DESC LIMIT 1) AS shipment_status,
                    (SELECT cp.code FROM shipments s
                     LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
                     LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
                     WHERE s.order_id=o.id AND s.business_id=:provider_business_id ORDER BY s.id DESC LIMIT 1) AS shipment_provider
             FROM orders o
             WHERE ' . $where . ' ORDER BY ' . $orderBy . ' LIMIT ' . (int)$pagination['perPage'] . ' OFFSET ' . (int)$pagination['offset']
        );
        $params += [
            'invoice_id_business_id' => $businessId,
            'invoice_number_business_id' => $businessId,
            'history_business_id' => $businessId,
            'shipment_id_business_id' => $businessId,
            'consignment_business_id' => $businessId,
            'shipment_status_business_id' => $businessId,
            'provider_business_id' => $businessId,
        ];
        $orders->execute($params);
        $orderRows = $orders->fetchAll();
        $orderItems = [];
        if ($orderRows) {
            $itemParams = ['business_id' => $businessId];
            $orderPlaceholders = [];
            foreach ($orderRows as $index => $orderRow) {
                $placeholder = ':order_id_' . $index;
                $orderPlaceholders[] = $placeholder;
                $itemParams['order_id_' . $index] = (int) $orderRow['id'];
            }
            $items = $this->db->prepare(
                'SELECT oi.order_id,oi.product_name,oi.sku,oi.variant_description,oi.quantity,pv.product_id
                 FROM order_items oi
                 LEFT JOIN product_variants pv ON pv.id=oi.variant_id AND pv.business_id=oi.business_id
                 WHERE oi.business_id=:business_id AND oi.order_id IN (' . implode(',', $orderPlaceholders) . ')
                 ORDER BY oi.order_id,oi.id'
            );
            $items->execute($itemParams);
            foreach ($items->fetchAll() as $item) {
                $orderId = (int) $item['order_id'];
                $groupKey = !empty($item['product_id']) ? 'product:' . (int) $item['product_id'] : 'name:' . mb_strtolower(trim((string) $item['product_name']), 'UTF-8');
                if (!isset($orderItems[$orderId][$groupKey])) {
                    $orderItems[$orderId][$groupKey] = ['product_name' => $item['product_name'], 'quantity' => 0.0, 'variations' => []];
                }
                $orderItems[$orderId][$groupKey]['quantity'] += (float) $item['quantity'];
                $description = trim((string) ($item['variant_description'] ?? ''));
                $sku = trim((string) ($item['sku'] ?? ''));
                $variationKey = mb_strtolower($description . '|' . $sku, 'UTF-8');
                if (!isset($orderItems[$orderId][$groupKey]['variations'][$variationKey])) {
                    $attributes = [];
                    foreach (preg_split('/\s*\/\s*/u', $description) ?: [] as $part) {
                        $pair = array_map('trim', explode(':', $part, 2));
                        if (count($pair) !== 2 || $pair[1] === '') continue;
                        $attributeName = mb_strtolower($pair[0], 'UTF-8');
                        $label = match ($attributeName) {
                            'size', 'সাইজ' => 'Size',
                            'color', 'colour', 'কালার', 'রং' => 'Color',
                            default => trim($pair[0]),
                        };
                        $attributes[$label] = $pair[1];
                    }
                    $orderItems[$orderId][$groupKey]['variations'][$variationKey] = [
                        'attributes' => $attributes,
                        'description' => $description,
                        'sku' => $sku,
                        'quantity' => 0.0,
                    ];
                }
                $orderItems[$orderId][$groupKey]['variations'][$variationKey]['quantity'] += (float) $item['quantity'];
            }
        }
        foreach ($orderRows as &$orderRow) {
            $groupedItems = array_values($orderItems[(int) $orderRow['id']] ?? []);
            foreach ($groupedItems as &$groupedItem) $groupedItem['variations'] = array_values($groupedItem['variations']);
            unset($groupedItem);
            $orderRow['items'] = $groupedItems;
        }
        unset($orderRow);

        $metrics = [];
        foreach ([
            'pending' => 'order_status="pending"',
            'reserved' => 'fulfillment_status="reserved"',
            'packed' => 'fulfillment_status="packed"',
            'shipped' => 'fulfillment_status="shipped"',
        ] as $key => $condition) {
            $count = $this->db->prepare(
                'SELECT COUNT(*) FROM orders WHERE business_id=:business_id AND deleted_at IS NULL AND ' . $condition
            );
            $count->execute(['business_id' => $businessId]);
            $metrics[$key] = (int) $count->fetchColumn();
        }
        $orderError = (string) ($_SESSION['order_error'] ?? '');
        $orderSuccess = (string) ($_SESSION['order_success'] ?? '');
        unset($_SESSION['order_error'], $_SESSION['order_success']);
        $this->renderPage('operations/orders', [
            'orders' => $orderRows,
            'metrics' => $metrics,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'sort' => $sort,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'productFilter' => (int) $productFilter,
            'productOptions' => $productOptionsQuery->fetchAll(PDO::FETCH_ASSOC),
            'error' => $orderError,
            'success' => $orderSuccess,
            'pagination' => $pagination,
            'paginationPath' => '/orders',
        ], 'orders');
    }

    public function orderTracking(): void
    {
        $context = $this->context('orders.view');
        $businessId = (int) $context['business']['id'];
        $orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId === null || $orderId < 1) {
            http_response_code(404);
            Response::html('Order not found', 404);
            return;
        }
        $orderQuery = $this->db->prepare(
            'SELECT o.*,i.id AS invoice_id,i.invoice_number,
                    COALESCE(c.name,"No channel") AS channel_name,ss.name AS source_name,
                    COALESCE(taker.name,creator.name,"Unassigned") AS taken_by_name,
                    s.id AS shipment_id,s.consignment_id,s.tracking_url,s.status AS shipment_status,
                    s.courier_charge,s.cod_amount,s.delivery_charge AS courier_delivery_charge,
                    cp.name AS courier_name,ca.name AS courier_account_name
             FROM orders o
             LEFT JOIN invoices i ON i.id=(SELECT MAX(ix.id) FROM invoices ix WHERE ix.business_id=o.business_id AND ix.order_id=o.id)
             LEFT JOIN sales_channels c ON c.id=o.channel_id AND c.business_id=o.business_id
             LEFT JOIN sales_channel_sources ss ON ss.id=o.source_id AND ss.business_id=o.business_id
             LEFT JOIN business_users bu ON bu.id=o.taken_by_membership_id AND bu.business_id=o.business_id
             LEFT JOIN users taker ON taker.id=bu.user_id
             LEFT JOIN users creator ON creator.id=o.created_by
             LEFT JOIN shipments s ON s.id=(SELECT MAX(sx.id) FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)
             LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
             LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE o.id=:id AND o.business_id=:business_id AND o.deleted_at IS NULL LIMIT 1'
        );
        $orderQuery->execute(['id' => $orderId, 'business_id' => $businessId]);
        $order = $orderQuery->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            http_response_code(404);
            Response::html('Order not found', 404);
            return;
        }
        $items = $this->db->prepare(
            'SELECT product_name,sku,variant_description,quantity,unit_price,line_total
             FROM order_items WHERE business_id=:business_id AND order_id=:order_id ORDER BY id'
        );
        $items->execute(['business_id' => $businessId, 'order_id' => $orderId]);
        $statusHistory = $this->db->prepare(
            'SELECT h.from_status,h.to_status,h.notes,h.created_at,u.name AS actor_name
             FROM order_status_histories h LEFT JOIN users u ON u.id=h.created_by
             WHERE h.business_id=:business_id AND h.order_id=:order_id ORDER BY h.created_at DESC,h.id DESC'
        );
        $statusHistory->execute(['business_id' => $businessId, 'order_id' => $orderId]);
        $activity = $this->db->prepare(
            'SELECT a.event_key,a.summary,a.metadata_json,a.created_at,u.name AS actor_name
             FROM business_activity_logs a LEFT JOIN users u ON u.id=a.actor_user_id
             WHERE a.business_id=:business_id AND a.subject_type="order" AND a.subject_id=:subject_id
             ORDER BY a.created_at DESC,a.id DESC LIMIT 100'
        );
        $activity->execute(['business_id' => $businessId, 'subject_id' => (string) $orderId]);
        $tracking = [];
        if (!empty($order['shipment_id'])) {
            $trackingQuery = $this->db->prepare(
                'SELECT status,description,occurred_at FROM tracking_events WHERE shipment_id=:shipment_id ORDER BY occurred_at DESC,id DESC'
            );
            $trackingQuery->execute(['shipment_id' => $order['shipment_id']]);
            $tracking = $trackingQuery->fetchAll(PDO::FETCH_ASSOC);
        }

        $this->renderPage('operations/order-tracking', [
            'order' => $order,
            'items' => $items->fetchAll(PDO::FETCH_ASSOC),
            'statusHistory' => $statusHistory->fetchAll(PDO::FETCH_ASSOC),
            'activityHistory' => $activity->fetchAll(PDO::FETCH_ASSOC),
            'trackingHistory' => $tracking,
        ], 'orders');
    }

    public function customerOrderHistory(): void
    {
        $context = $this->context('orders.create');
        $businessId = (int) $context['business']['id'];
        $digits = preg_replace('/\D+/', '', (string) ($_GET['phone'] ?? '')) ?: '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            Response::json(['total' => 0, 'orders' => []]);
            return;
        }
        $suffix = substr($digits, -10);
        $phoneSql = "RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(o.customer_phone,' ',''),'-',''),'+',''),'(',''),')',''),'.',''),'/',''),10)=:phone_suffix";
        $count = $this->db->prepare('SELECT COUNT(*) FROM orders o WHERE o.business_id=:business_id AND o.deleted_at IS NULL AND ' . $phoneSql);
        $count->execute(['business_id' => $businessId, 'phone_suffix' => $suffix]);
        $total = (int) $count->fetchColumn();
        if ($total === 0) {
            Response::json(['total' => 0, 'orders' => []]);
            return;
        }
        $query = $this->db->prepare(
            'SELECT o.id,o.order_number,o.created_at,o.order_status,o.fulfillment_status,o.total,
                    s.status AS shipment_status,s.consignment_id,s.tracking_url,
                    COALESCE(cp.name,ca.name) AS courier_name
             FROM orders o
             LEFT JOIN shipments s ON s.id=(SELECT MAX(sx.id) FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)
             LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
             LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE o.business_id=:business_id AND o.deleted_at IS NULL AND ' . $phoneSql . '
             ORDER BY o.created_at DESC,o.id DESC LIMIT 10'
        );
        $query->execute(['business_id' => $businessId, 'phone_suffix' => $suffix]);
        $orders = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($orders) {
            $params = ['business_id' => $businessId];
            $placeholders = [];
            foreach ($orders as $index => $order) {
                $key = 'order_id_' . $index;
                $placeholders[] = ':' . $key;
                $params[$key] = (int) $order['id'];
            }
            $items = $this->db->prepare(
                'SELECT order_id,product_name,variant_description,sku,quantity
                 FROM order_items WHERE business_id=:business_id AND order_id IN (' . implode(',', $placeholders) . ') ORDER BY order_id,id'
            );
            $items->execute($params);
            $itemsByOrder = [];
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $itemsByOrder[(int) $item['order_id']][] = [
                    'product' => $item['product_name'], 'variant' => $item['variant_description'] ?: '',
                    'sku' => $item['sku'] ?: '', 'quantity' => (float) $item['quantity'],
                ];
            }
            foreach ($orders as &$order) $order['items'] = $itemsByOrder[(int) $order['id']] ?? [];
            unset($order);
        }
        Response::json(['total' => $total, 'orders' => $orders]);
    }
    public function newOrder(): void
    {
        $context = $this->context('orders.create');
        $warehouse = $this->db->prepare(
            'SELECT id FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY id LIMIT 1'
        );
        $warehouse->execute(['business_id' => (int) $context['business']['id']]);
        $warehouseId = $warehouse->fetchColumn();
        $variants = $this->db->prepare(
            'SELECT pv.id,pv.product_id,pv.sku,pv.selling_price,pv.attribute_combination_json,
                    p.name AS product_name,p.code AS product_code,COALESCE(sl.available_stock,0) AS available_stock
             FROM product_variants pv
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             LEFT JOIN (
                 SELECT business_id,variant_id,SUM(quantity-reserved_quantity) AS available_stock
                 FROM stock_levels WHERE warehouse_id=:warehouse_id GROUP BY business_id,variant_id
             ) sl ON sl.business_id=pv.business_id AND sl.variant_id=pv.id
             WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL
               AND pv.status="active" AND p.deleted_at IS NULL AND p.status="active"
             ORDER BY p.name,pv.sku'
        );
        $variants->execute([
            'business_id' => (int) $context['business']['id'],
            'warehouse_id' => $warehouseId ?: 0,
        ]);
        $attribution = $this->loadOrderAttribution((int) $context['business']['id'], (int) $context['user_id']);
        $error = (string) ($_SESSION['order_error'] ?? '');
        unset($_SESSION['order_error']);
        $this->renderPage('operations/order-new', [
            'variants' => $variants->fetchAll(),
            'error' => $error,
            'order' => null,
            'initialItems' => [['variant_id' => '', 'quantity' => '1']],
            'isEdit' => false,
            ...$attribution,
        ], 'orders');
    }

    public function editOrder(): void
    {
        $context = $this->context('orders.update');
        $businessId = (int) $context['business']['id'];
        $orderId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId < 1) {
            $_SESSION['order_error'] = 'Choose a valid order to edit.';
            Response::redirect(Url::to('/orders'));
        }

        $orderQuery = $this->db->prepare(
            'SELECT o.* FROM orders o
             WHERE o.id=:id AND o.business_id=:order_business_id AND o.deleted_at IS NULL
               AND o.order_status IN ("pending","confirmed")
               AND o.fulfillment_status IN ("unfulfilled","reserved")
               AND NOT EXISTS (
                 SELECT 1 FROM shipments s WHERE s.order_id=o.id AND s.business_id=:shipment_business_id
               )'
        );
        $orderQuery->execute([
            'id' => $orderId,
            'order_business_id' => $businessId,
            'shipment_business_id' => $businessId,
        ]);
        $order = $orderQuery->fetch();
        if (!$order) {
            $_SESSION['order_error'] = 'Only unshipped orders without a courier booking can be edited.';
            Response::redirect(Url::to('/orders'));
        }

        $items = $this->db->prepare(
            'SELECT variant_id,quantity FROM order_items
             WHERE business_id=:business_id AND order_id=:order_id ORDER BY id'
        );
        $items->execute(['business_id' => $businessId, 'order_id' => $orderId]);
        $initialItems = $items->fetchAll();
        if (!$initialItems) {
            $initialItems = [['variant_id' => '', 'quantity' => '1']];
        }

        $variants = $this->db->prepare(
            'SELECT pv.id,pv.product_id,pv.sku,pv.selling_price,pv.attribute_combination_json,
                    p.name AS product_name,p.code AS product_code,
                    COALESCE(sl.quantity-sl.reserved_quantity,0)+COALESCE(own.quantity,0) AS available_stock
             FROM product_variants pv
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             LEFT JOIN stock_levels sl
               ON sl.business_id=pv.business_id AND sl.warehouse_id=:warehouse_id AND sl.variant_id=pv.id
             LEFT JOIN (
               SELECT variant_id,SUM(quantity) AS quantity
               FROM stock_reservations
               WHERE business_id=:reservation_business_id AND reference_type="order"
                 AND reference_id=:order_id AND status="reserved"
               GROUP BY variant_id
             ) own ON own.variant_id=pv.id
             WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
               AND (
                 (pv.status="active" AND p.status="active")
                 OR pv.id IN (
                   SELECT oi.variant_id FROM order_items oi
                   WHERE oi.business_id=:items_business_id AND oi.order_id=:items_order_id
                 )
               )
             ORDER BY p.name,pv.sku'
        );
        $variants->execute([
            'warehouse_id' => $order['warehouse_id'],
            'reservation_business_id' => $businessId,
            'order_id' => $orderId,
            'business_id' => $businessId,
            'items_business_id' => $businessId,
            'items_order_id' => $orderId,
        ]);
        $attribution = $this->loadOrderAttribution($businessId, (int) $context['user_id'], $order);
        $error = (string) ($_SESSION['order_error'] ?? '');
        unset($_SESSION['order_error']);
        $this->renderPage('operations/order-new', [
            'variants' => $variants->fetchAll(),
            'error' => $error,
            'order' => $order,
            'initialItems' => $initialItems,
            'isEdit' => true,
            ...$attribution,
        ], 'orders');
    }

    public function createOrder(): void
    {
        $context = $this->context('orders.create');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['order_error'] = 'Your session expired. Please submit the order again.';
            Response::redirect(Url::to('/orders/new'));
            return;
        }
        $customerName = trim((string) ($_POST['customer_name'] ?? ''));
        $phone = trim((string) ($_POST['customer_phone'] ?? ''));
        $address = trim((string) ($_POST['shipping_address'] ?? ''));
        try {
            $location = $this->resolveBangladeshOrderLocation((string) ($_POST['district_name'] ?? ''), (string) ($_POST['upazila_name'] ?? ''));
            $address = $this->appendOrderLocationToAddress($address, $location['upazila_name'], $location['district_name']);
        } catch (\RuntimeException $error) {
            $_SESSION['order_error'] = $error->getMessage();
            Response::redirect(Url::to('/orders/new'));
            return;
        }
        $deliveryInput = trim((string) ($_POST['delivery_charge'] ?? '0'));
        $discountInput = trim((string) ($_POST['discount'] ?? '0'));
        $attributionInput = [
            'channel_id' => $_POST['channel_id'] ?? null,
            'source_id' => $_POST['source_id'] ?? null,
        ];
        $submittedItems = $_POST['items'] ?? null;
        if (!is_array($submittedItems) && isset($_POST['variant_id'], $_POST['quantity'])) {
            $submittedItems = [[
                'variant_id' => $_POST['variant_id'],
                'quantity' => $_POST['quantity'],
            ]];
        }
        if (!is_array($submittedItems) || $customerName === '' || mb_strlen($customerName, 'UTF-8') > 150
            || $phone === '' || strlen($phone) > 32 || $address === ''
            || !$this->isOrderDecimal($deliveryInput) || !$this->isOrderDecimal($discountInput)) {
            $_SESSION['order_error'] = 'Enter the customer details, a delivery address, and valid order amounts.';
            Response::redirect(Url::to('/orders/new'));
            return;
        }

        $requestedItems = [];
        foreach ($submittedItems as $submittedItem) {
            if (!is_array($submittedItem)) {
                $_SESSION['order_error'] = 'One or more order items are invalid.';
                Response::redirect(Url::to('/orders/new'));
                return;
            }
            $variantId = filter_var($submittedItem['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $quantityInput = trim((string) ($submittedItem['quantity'] ?? ''));
            if ($variantId === false || $variantId <= 0 || !$this->isOrderQuantity($quantityInput)) {
                $_SESSION['order_error'] = 'Choose a product variant and enter a whole-number quantity greater than zero for every item.';
                Response::redirect(Url::to('/orders/new'));
                return;
            }
            $requestedItems[$variantId] = ($requestedItems[$variantId] ?? 0) + (float) $quantityInput;
        }
        if ($requestedItems === [] || count($requestedItems) > 100) {
            $_SESSION['order_error'] = 'An order must contain between 1 and 100 distinct product variants.';
            Response::redirect(Url::to('/orders/new'));
            return;
        }
        ksort($requestedItems, SORT_NUMERIC);

        try {
            $this->db->beginTransaction();
            \App\Services\SubscriptionService::assertCanCreateOrder($this->db,$businessId);
            $attribution = $this->resolveOrderAttribution($businessId, (int) $context['user_id'], $attributionInput);
            $warehouseQuery = $this->db->prepare(
                'SELECT id FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY id LIMIT 1'
            );
            $warehouseQuery->execute(['business_id' => $businessId]);
            $warehouseId = $warehouseQuery->fetchColumn();
            if (!$warehouseId) {
                throw new \RuntimeException('No active warehouse is configured for this business.');
            }

            $variantQuery = $this->db->prepare(
                'SELECT pv.id,pv.sku,pv.selling_price,pv.attribute_combination_json,
                        p.name AS product_name
                 FROM product_variants pv
                 INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
                 WHERE pv.id=:id AND pv.business_id=:business_id AND pv.deleted_at IS NULL
                   AND pv.status="active" AND p.deleted_at IS NULL AND p.status="active"
                 FOR UPDATE'
            );
            $stockQuery = $this->db->prepare(
                'SELECT id,warehouse_id,reserved_quantity,quantity FROM stock_levels
                 WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id
                 FOR UPDATE'
            );
            $items = [];
            $allAvailable = true;
            $subtotal = 0.0;
            foreach ($requestedItems as $variantId => $quantity) {
                $variantQuery->execute(['id' => $variantId, 'business_id' => $businessId]);
                $item = $variantQuery->fetch();
                if (!$item) {
                    throw new \RuntimeException('A selected product variant is no longer available.');
                }
                $stockQuery->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $warehouseId,
                    'variant_id' => $variantId,
                ]);
                $level = $stockQuery->fetch();
                $available = $level
                    ? (float) $level['quantity'] - (float) $level['reserved_quantity']
                    : 0.0;
                if (!$level || $available + 0.0000001 < $quantity) {
                    $allAvailable = false;
                }
                $lineTotal = (float) $item['selling_price'] * $quantity;
                $subtotal += $lineTotal;
                $item['quantity'] = $quantity;
                $item['line_total'] = $lineTotal;
                $item['stock_level'] = $level;
                $item['variant_description'] = $this->variantDescription($item['attribute_combination_json']);
                $items[] = $item;
            }
            $discount = (float) $discountInput;
            $delivery = (float) $deliveryInput;
            if ($discount > $subtotal) {
                throw new \RuntimeException('The order discount cannot be greater than the item subtotal.');
            }
            $total = max(0, $subtotal - $discount + $delivery);

            $customer = $this->db->prepare(
                'INSERT INTO customers (business_id,name,phone) VALUES (:business_id,:name,:phone)
                 ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id), name=:name2'
            );
            $customer->execute([
                'business_id' => $businessId, 'name' => $customerName, 'phone' => $phone, 'name2' => $customerName,
            ]);
            $customerId = (int) $this->db->lastInsertId();

            $initializeSequence = $this->db->prepare("INSERT IGNORE INTO business_order_sequences (business_id,next_order_number)
                SELECT :business_id,GREATEST(COALESCE(MAX(CASE WHEN o.order_number REGEXP '^[0-9]+$' THEN CAST(o.order_number AS UNSIGNED) END),0),COUNT(o.id))+1
                FROM orders o WHERE o.business_id=:orders_business_id");
            $initializeSequence->execute(['business_id' => $businessId, 'orders_business_id' => $businessId]);
            $sequenceQuery = $this->db->prepare('SELECT next_order_number FROM business_order_sequences WHERE business_id=:business_id FOR UPDATE');
            $sequenceQuery->execute(['business_id' => $businessId]);
            $sequenceNumber = (int) $sequenceQuery->fetchColumn();
            if ($sequenceNumber < 1 || $sequenceNumber >= PHP_INT_MAX) {
                throw new \RuntimeException('Could not allocate the next order number.');
            }
            $this->db->prepare('UPDATE business_order_sequences SET next_order_number=:next_number WHERE business_id=:business_id')
                ->execute(['next_number' => $sequenceNumber + 1, 'business_id' => $businessId]);
            $orderNumber = (string) $sequenceNumber;
            $orderStatus = $allAvailable ? 'confirmed' : 'pending';
            $fulfillmentStatus = $allAvailable ? 'reserved' : 'unfulfilled';
            $order = $this->db->prepare(
                'INSERT INTO orders
                 (business_id,customer_id,warehouse_id,order_number,order_status,fulfillment_status,
                  customer_name,customer_phone,shipping_address,district_name,upazila_name,subtotal,discount,delivery_charge,total,created_by,
                  channel_id,source_id,taken_by_membership_id)
                 VALUES (:business_id,:customer_id,:warehouse_id,:order_number,:status,:fulfillment,
                         :customer_name,:phone,:address,:district_name,:upazila_name,:subtotal,:discount,:delivery,:total,:created_by,
                         :channel_id,:source_id,:taken_by_membership_id)'
            );
            $order->execute([
                'business_id' => $businessId, 'customer_id' => $customerId, 'warehouse_id' => $warehouseId,
                'order_number' => $orderNumber, 'status' => $orderStatus, 'fulfillment' => $fulfillmentStatus,
                'customer_name' => $customerName, 'phone' => $phone, 'address' => $address,
                'district_name' => $location['district_name'], 'upazila_name' => $location['upazila_name'] ?: null,
                'subtotal' => $subtotal, 'discount' => $discount, 'delivery' => $delivery, 'total' => $total,
                'created_by' => $context['user_id'],
                'channel_id' => $attribution['channel_id'],
                'source_id' => $attribution['source_id'],
                'taken_by_membership_id' => $attribution['taken_by_membership_id'],
            ]);
            $orderId = (int) $this->db->lastInsertId();

            $orderItem = $this->db->prepare(
                'INSERT INTO order_items
                 (business_id,order_id,variant_id,product_name,sku,variant_description,quantity,unit_price,line_total)
                 VALUES (:business_id,:order_id,:variant_id,:product_name,:sku,:variant_description,:quantity,:unit_price,:line_total)'
            );
            $reservation = $this->db->prepare(
                'INSERT INTO stock_reservations (business_id,warehouse_id,variant_id,quantity,reference_type,reference_id,status)
                 VALUES (:business_id,:warehouse_id,:variant_id,:quantity,"order",:reference_id,"reserved")'
            );
            $movement = $this->db->prepare(
                'INSERT INTO stock_movements (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,reference_type,reference_id,notes,created_by)
                 VALUES (:business_id,:warehouse_id,:variant_id,"reserved",-:quantity,:balance,"order",:reference_id,"Reserved for order",:created_by)'
            );
            foreach ($items as $item) {
                $orderItem->execute([
                    'business_id' => $businessId,
                    'order_id' => $orderId,
                    'variant_id' => $item['id'],
                    'product_name' => $item['product_name'],
                    'sku' => $item['sku'],
                    'variant_description' => $item['variant_description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['selling_price'],
                    'line_total' => $item['line_total'],
                ]);
                if (!$allAvailable) {
                    continue;
                }
                $level = $item['stock_level'];
                $reserved = (float) $level['reserved_quantity'] + $item['quantity'];
                $this->db->prepare(
                    'UPDATE stock_levels SET reserved_quantity=:reserved WHERE id=:id AND business_id=:business_id'
                )->execute([
                    'reserved' => $reserved,
                    'id' => $level['id'],
                    'business_id' => $businessId,
                ]);
                $reservation->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $level['warehouse_id'],
                    'variant_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'reference_id' => $orderId,
                ]);
                $movement->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $level['warehouse_id'],
                    'variant_id' => $item['id'],
                    'quantity' => $item['quantity'],
                    'balance' => (float) $level['quantity'] - $reserved,
                    'reference_id' => $orderId,
                    'created_by' => $context['user_id'],
                ]);
            }
            $this->createInvoiceForOrder($businessId, $orderId);
            $history = $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,NULL,:status,:notes,:created_by)'
            );
            $history->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'status' => $orderStatus,
                'notes' => $allAvailable ? 'Order created and stock reserved' : 'Order created; waiting for stock',
                'created_by' => $context['user_id'],
            ]);
            ActivityLogger::record($this->db,$businessId,(int)$context['user_id'],'order.created','Created order '.$orderNumber,'order',$orderId,['status'=>$orderStatus,'item_count'=>count($items)]);
            $invoiceQuery = $this->db->prepare(
                'SELECT id,invoice_number FROM invoices WHERE business_id=:business_id AND order_id=:order_id ORDER BY id DESC LIMIT 1'
            );
            $invoiceQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $invoice = $invoiceQuery->fetch();
            $this->db->commit();
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['order_error'] = $error->getMessage();
            Response::redirect(Url::to('/orders/new'));
            return;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        $_SESSION['order_success'] = $allAvailable
            ? 'Order ' . $orderNumber . ' submitted successfully. Memo ' . $invoice['invoice_number'] . ' is ready to print from the order desk.'
            : 'Order ' . $orderNumber . ' submitted as pending stock. Memo ' . $invoice['invoice_number'] . ' is ready; fulfillment will wait until stock is available.';
        Response::redirect(Url::to('/orders'));
    }

    public function updateOrder(): void
    {
        $context = $this->context('orders.update');
        $businessId = (int) $context['business']['id'];
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $returnTo = $orderId !== false && $orderId > 0
            ? '/orders/edit?id=' . $orderId
            : '/orders';
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['order_error'] = 'Your session expired. Please submit the order again.';
            Response::redirect(Url::to($returnTo));
        }

        $customerName = trim((string) ($_POST['customer_name'] ?? ''));
        $phone = trim((string) ($_POST['customer_phone'] ?? ''));
        $address = trim((string) ($_POST['shipping_address'] ?? ''));
        try {
            $location = $this->resolveBangladeshOrderLocation((string) ($_POST['district_name'] ?? ''), (string) ($_POST['upazila_name'] ?? ''));
            $address = $this->appendOrderLocationToAddress($address, $location['upazila_name'], $location['district_name']);
        } catch (\RuntimeException $error) {
            $_SESSION['order_error'] = $error->getMessage();
            Response::redirect(Url::to($returnTo));
            return;
        }
        $deliveryInput = trim((string) ($_POST['delivery_charge'] ?? '0'));
        $discountInput = trim((string) ($_POST['discount'] ?? '0'));
        $attributionInput = [
            'channel_id' => $_POST['channel_id'] ?? null,
            'source_id' => $_POST['source_id'] ?? null,
        ];
        $submittedItems = $_POST['items'] ?? null;
        if (
            $orderId === false || $orderId < 1 || !is_array($submittedItems)
            || $customerName === '' || mb_strlen($customerName, 'UTF-8') > 150
            || $phone === '' || strlen($phone) > 32 || $address === '' || mb_strlen($address, 'UTF-8') > 1000
            || !$this->isOrderDecimal($deliveryInput) || !$this->isOrderDecimal($discountInput)
        ) {
            $_SESSION['order_error'] = 'Enter valid customer details, order items, and order amounts.';
            Response::redirect(Url::to($returnTo));
        }

        $requestedItems = [];
        foreach ($submittedItems as $submittedItem) {
            if (!is_array($submittedItem)) {
                $_SESSION['order_error'] = 'One or more order items are invalid.';
                Response::redirect(Url::to($returnTo));
            }
            $variantId = filter_var($submittedItem['variant_id'] ?? null, FILTER_VALIDATE_INT);
            $rawQuantity = $submittedItem['quantity'] ?? null;
            if (
                $variantId === false || $variantId < 1 || !is_scalar($rawQuantity)
                || !$this->isOrderQuantity(trim((string) $rawQuantity))
            ) {
                $_SESSION['order_error'] = 'Choose a product variant and enter a whole-number quantity greater than zero for every item.';
                Response::redirect(Url::to($returnTo));
            }
            $requestedItems[$variantId] = ($requestedItems[$variantId] ?? 0) + (float) $rawQuantity;
        }
        if ($requestedItems === [] || count($requestedItems) > 100) {
            $_SESSION['order_error'] = 'An order must contain between 1 and 100 distinct product variants.';
            Response::redirect(Url::to($returnTo));
        }
        ksort($requestedItems, SORT_NUMERIC);

        try {
            $this->db->beginTransaction();
            $orderQuery = $this->db->prepare(
                'SELECT id,order_number,warehouse_id,order_status,fulfillment_status,paid_amount,channel_id,source_id,taken_by_membership_id,
                        customer_name,customer_phone,shipping_address,subtotal,discount,delivery_charge,total
                 FROM orders WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $orderQuery->execute(['id' => $orderId, 'business_id' => $businessId]);
            $order = $orderQuery->fetch();
            if (
                !$order || !in_array($order['order_status'], ['pending', 'confirmed'], true)
                || !in_array($order['fulfillment_status'], ['unfulfilled', 'reserved'], true)
            ) {
                throw new \RuntimeException('Only pending or confirmed orders that have not been packed can be edited.');
            }
            $previousItemsQuery = $this->db->prepare(
                'SELECT product_name,sku,variant_description,quantity,unit_price,line_total
                 FROM order_items WHERE business_id=:business_id AND order_id=:order_id ORDER BY id'
            );
            $previousItemsQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $previousItems = $previousItemsQuery->fetchAll(PDO::FETCH_ASSOC);
            $attribution = $this->resolveOrderAttribution($businessId, (int) $context['user_id'], $attributionInput, $order);
            $shipment = $this->db->prepare(
                'SELECT 1 FROM shipments WHERE business_id=:business_id AND order_id=:order_id LIMIT 1'
            );
            $shipment->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            if ($shipment->fetchColumn()) {
                throw new \RuntimeException('An order with a courier shipment cannot be edited.');
            }
            $warehouse = $this->db->prepare(
                'SELECT id FROM warehouses WHERE id=:id AND business_id=:business_id AND status="active"'
            );
            $warehouse->execute(['id' => $order['warehouse_id'], 'business_id' => $businessId]);
            if (!$warehouse->fetchColumn()) {
                throw new \RuntimeException('The order warehouse is no longer active; contact an administrator before editing this order.');
            }

            $reservationsQuery = $this->db->prepare(
                'SELECT id,variant_id,quantity FROM stock_reservations
                 WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id
                   AND status="reserved" ORDER BY variant_id,id FOR UPDATE'
            );
            $reservationsQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $oldReservations = $reservationsQuery->fetchAll();
            $ownedReservations = [];
            $variantIdsToLock = array_map('intval', array_keys($requestedItems));
            foreach ($oldReservations as $reservation) {
                $variantId = (int) $reservation['variant_id'];
                $ownedReservations[$variantId] = ($ownedReservations[$variantId] ?? 0.0) + (float) $reservation['quantity'];
                $variantIdsToLock[] = $variantId;
            }
            $variantIdsToLock = array_values(array_unique($variantIdsToLock));
            sort($variantIdsToLock, SORT_NUMERIC);
            $variantQuery = $this->db->prepare(
                'SELECT pv.id,pv.sku,pv.selling_price,pv.attribute_combination_json,p.name AS product_name
                 FROM product_variants pv
                 INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
                 WHERE pv.id=:id AND pv.business_id=:business_id AND pv.deleted_at IS NULL
                   AND p.deleted_at IS NULL
                   AND (
                     (pv.status="active" AND p.status="active")
                     OR EXISTS (
                       SELECT 1 FROM order_items existing_item
                       WHERE existing_item.business_id=:existing_business_id
                         AND existing_item.order_id=:existing_order_id
                         AND existing_item.variant_id=pv.id
                     )
                   ) FOR UPDATE'
            );
            $variantDetails = [];
            foreach ($requestedItems as $variantId => $quantity) {
                $variantQuery->execute([
                    'id' => $variantId,
                    'business_id' => $businessId,
                    'existing_business_id' => $businessId,
                    'existing_order_id' => $orderId,
                ]);
                $item = $variantQuery->fetch();
                if (!$item) {
                    throw new \RuntimeException('A selected product variant is no longer available.');
                }
                $item['quantity'] = $quantity;
                $item['line_total'] = (float) $item['selling_price'] * $quantity;
                $item['variant_description'] = $this->variantDescription($item['attribute_combination_json']);
                $variantDetails[$variantId] = $item;
            }

            $stockLevels = [];
            $stockQuery = $this->db->prepare(
                'SELECT id,quantity,reserved_quantity FROM stock_levels
                 WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
            );
            foreach ($variantIdsToLock as $variantId) {
                $stockQuery->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $order['warehouse_id'],
                    'variant_id' => $variantId,
                ]);
                $stockLevels[$variantId] = $stockQuery->fetch() ?: null;
            }
            foreach ($ownedReservations as $variantId => $ownedQuantity) {
                $level = $stockLevels[$variantId] ?? null;
                if (
                    !$level || (float) $level['reserved_quantity'] > (float) $level['quantity'] + 0.0000001
                    || $ownedQuantity > (float) $level['reserved_quantity'] + 0.0000001
                ) {
                    throw new \RuntimeException('Stock reservations are inconsistent. Contact an administrator before editing this order.');
                }
            }

            $items = [];
            $allAvailable = true;
            $subtotal = 0.0;
            foreach ($requestedItems as $variantId => $quantity) {
                $item = $variantDetails[$variantId];
                $level = $stockLevels[$variantId] ?? null;
                if (
                    $level && (
                        (float) $level['reserved_quantity'] > (float) $level['quantity'] + 0.0000001
                        || (float) ($ownedReservations[$variantId] ?? 0) > (float) $level['reserved_quantity'] + 0.0000001
                    )
                ) {
                    throw new \RuntimeException('Stock reservations are inconsistent. Contact an administrator before editing this order.');
                }
                $available = $level
                    ? (float) $level['quantity'] - (float) $level['reserved_quantity']
                        + (float) ($ownedReservations[$variantId] ?? 0)
                    : 0.0;
                if (!$level || $available + 0.0000001 < $quantity) {
                    $allAvailable = false;
                }
                $subtotal += $item['line_total'];
                $items[] = $item;
            }

            $discount = (float) $discountInput;
            $delivery = (float) $deliveryInput;
            if ($discount > $subtotal) {
                throw new \RuntimeException('The order discount cannot be greater than the item subtotal.');
            }
            $total = max(0, $subtotal - $discount + $delivery);
            if ((float) $order['paid_amount'] > $total + 0.0000001) {
                throw new \RuntimeException('The updated total cannot be less than the amount already paid.');
            }

            $customer = $this->db->prepare(
                'INSERT INTO customers (business_id,name,phone) VALUES (:business_id,:name,:phone)
                 ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=:name2'
            );
            $customer->execute([
                'business_id' => $businessId,
                'name' => $customerName,
                'phone' => $phone,
                'name2' => $customerName,
            ]);
            $customerId = (int) $this->db->lastInsertId();

            $releaseStock = $this->db->prepare(
                'UPDATE stock_levels SET reserved_quantity=:reserved
                 WHERE id=:id AND business_id=:business_id'
            );
            $releaseReservation = $this->db->prepare(
                'UPDATE stock_reservations SET status="released"
                 WHERE id=:id AND business_id=:business_id'
            );
            $movement = $this->db->prepare(
                'INSERT INTO stock_movements
                 (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
                  reference_type,reference_id,notes,created_by)
                 VALUES (:business_id,:warehouse_id,:variant_id,:movement_type,:delta,:balance,
                         "order",:order_id,:notes,:created_by)'
            );
            $reservedAfterRelease = [];
            foreach ($oldReservations as $reservation) {
                $variantId = (int) $reservation['variant_id'];
                $level = $stockLevels[$variantId];
                if (!$level) {
                    throw new \RuntimeException('Reserved stock level missing for this order.');
                }
                $newReserved = max(0, (float) $level['reserved_quantity'] - (float) $reservation['quantity']);
                $releaseStock->execute([
                    'reserved' => number_format($newReserved, 4, '.', ''),
                    'id' => $level['id'],
                    'business_id' => $businessId,
                ]);
                $level['reserved_quantity'] = $newReserved;
                $stockLevels[$variantId] = $level;
                $reservedAfterRelease[$variantId] = $newReserved;
                $releaseReservation->execute(['id' => $reservation['id'], 'business_id' => $businessId]);
                $movement->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $order['warehouse_id'],
                    'variant_id' => $variantId,
                    'movement_type' => 'released',
                    'delta' => $reservation['quantity'],
                    'balance' => (float) $level['quantity'] - $newReserved,
                    'order_id' => $orderId,
                    'notes' => 'Reservation released while editing order',
                    'created_by' => $context['user_id'],
                ]);
            }

            $invoiceQuery = $this->db->prepare(
                'SELECT id FROM invoices WHERE business_id=:business_id AND order_id=:order_id FOR UPDATE'
            );
            $invoiceQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $invoiceIds = array_map('intval', $invoiceQuery->fetchAll(\PDO::FETCH_COLUMN));
            if ($invoiceIds !== []) {
                $invoicePlaceholders = [];
                $invoiceParameters = [];
                foreach ($invoiceIds as $index => $invoiceId) {
                    $key = 'invoice_id_' . $index;
                    $invoicePlaceholders[] = ':' . $key;
                    $invoiceParameters[$key] = $invoiceId;
                }
                $this->db->prepare(
                    'DELETE FROM invoice_items WHERE invoice_id IN (' . implode(',', $invoicePlaceholders) . ')'
                )->execute($invoiceParameters);
            }
            $this->db->prepare(
                'DELETE FROM order_items WHERE business_id=:business_id AND order_id=:order_id'
            )->execute(['business_id' => $businessId, 'order_id' => $orderId]);

            $insertItem = $this->db->prepare(
                'INSERT INTO order_items
                 (business_id,order_id,variant_id,product_name,sku,variant_description,quantity,unit_price,line_total)
                 VALUES (:business_id,:order_id,:variant_id,:product_name,:sku,:variant_description,:quantity,:unit_price,:line_total)'
            );
            foreach ($items as $index => $item) {
                $insertItem->execute([
                    'business_id' => $businessId,
                    'order_id' => $orderId,
                    'variant_id' => $item['id'],
                    'product_name' => $item['product_name'],
                    'sku' => $item['sku'],
                    'variant_description' => $item['variant_description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['selling_price'],
                    'line_total' => $item['line_total'],
                ]);
                $items[$index]['order_item_id'] = (int) $this->db->lastInsertId();
            }

            $orderStatus = $allAvailable ? 'confirmed' : 'pending';
            $fulfillmentStatus = $allAvailable ? 'reserved' : 'unfulfilled';
            $this->db->prepare(
                'UPDATE orders SET customer_id=:customer_id,customer_name=:customer_name,customer_phone=:phone,
                 shipping_address=:address,district_name=:district_name,upazila_name=:upazila_name,subtotal=:subtotal,discount=:discount,delivery_charge=:delivery,
                 total=:total,order_status=:status,fulfillment_status=:fulfillment,
                 channel_id=:channel_id,source_id=:source_id
                 WHERE id=:id AND business_id=:business_id'
            )->execute([
                'customer_id' => $customerId,
                'customer_name' => $customerName,
                'phone' => $phone,
                'address' => $address,
                'district_name' => $location['district_name'],
                'upazila_name' => $location['upazila_name'] ?: null,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery' => $delivery,
                'total' => $total,
                'status' => $orderStatus,
                'fulfillment' => $fulfillmentStatus,
                'channel_id' => $attribution['channel_id'],
                'source_id' => $attribution['source_id'],
                'id' => $orderId,
                'business_id' => $businessId,
            ]);

            if ($allAvailable) {
                $insertReservation = $this->db->prepare(
                    'INSERT INTO stock_reservations
                     (business_id,warehouse_id,variant_id,quantity,reference_type,reference_id,status)
                     VALUES (:business_id,:warehouse_id,:variant_id,:quantity,"order",:order_id,"reserved")'
                );
                foreach ($items as $item) {
                    $variantId = (int) $item['id'];
                    $level = $stockLevels[$variantId];
                    $newReserved = (float) ($reservedAfterRelease[$variantId] ?? $level['reserved_quantity'])
                        + (float) $item['quantity'];
                    $this->db->prepare(
                        'UPDATE stock_levels SET reserved_quantity=:reserved
                         WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'reserved' => number_format($newReserved, 4, '.', ''),
                        'id' => $level['id'],
                        'business_id' => $businessId,
                    ]);
                    $insertReservation->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $order['warehouse_id'],
                        'variant_id' => $variantId,
                        'quantity' => $item['quantity'],
                        'order_id' => $orderId,
                    ]);
                    $movement->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $order['warehouse_id'],
                        'variant_id' => $variantId,
                        'movement_type' => 'reserved',
                        'delta' => '-' . number_format((float) $item['quantity'], 4, '.', ''),
                        'balance' => (float) $level['quantity'] - $newReserved,
                        'order_id' => $orderId,
                        'notes' => 'Stock reserved after order edit',
                        'created_by' => $context['user_id'],
                    ]);
                }
            }

            if ($invoiceIds !== []) {
                $this->db->prepare(
                    'UPDATE invoices SET subtotal=:subtotal,discount=:discount,delivery_charge=:delivery,
                     total=:total,paid_amount=:paid
                     WHERE business_id=:business_id AND order_id=:order_id'
                )->execute([
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'delivery' => $delivery,
                    'total' => $total,
                    'paid' => $order['paid_amount'],
                    'business_id' => $businessId,
                    'order_id' => $orderId,
                ]);
                $invoiceItem = $this->db->prepare(
                    'INSERT INTO invoice_items
                     (invoice_id,order_item_id,product_name,variant_description,sku,quantity,unit_price,line_total)
                     VALUES (:invoice_id,:order_item_id,:product_name,:variant_description,:sku,:quantity,:unit_price,:line_total)'
                );
                foreach ($invoiceIds as $invoiceId) {
                    foreach ($items as $item) {
                        $invoiceItem->execute([
                            'invoice_id' => $invoiceId,
                            'order_item_id' => $item['order_item_id'],
                            'product_name' => $item['product_name'],
                            'variant_description' => $item['variant_description'],
                            'sku' => $item['sku'],
                            'quantity' => $item['quantity'],
                            'unit_price' => $item['selling_price'],
                            'line_total' => $item['line_total'],
                        ]);
                    }
                }
            } else {
                $this->createInvoiceForOrder($businessId, $orderId);
            }

            $this->db->prepare(
                'INSERT INTO order_status_histories
                 (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,:from_status,:to_status,:notes,:created_by)'
            )->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'from_status' => $order['order_status'],
                'to_status' => $orderStatus,
                'notes' => $allAvailable ? 'Order details edited; stock reserved' : 'Order details edited; waiting for stock',
                'created_by' => $context['user_id'],
            ]);
            ActivityLogger::record(
                $this->db,
                $businessId,
                (int) $context['user_id'],
                'order.updated',
                'Edited order ' . $order['order_number'],
                'order',
                $orderId,
                [
                    'before' => [
                        'customer_name' => $order['customer_name'],
                        'customer_phone' => $order['customer_phone'],
                        'shipping_address' => $order['shipping_address'],
                        'subtotal' => (float) $order['subtotal'],
                        'discount' => (float) $order['discount'],
                        'delivery_charge' => (float) $order['delivery_charge'],
                        'total' => (float) $order['total'],
                        'channel_id' => $order['channel_id'],
                        'source_id' => $order['source_id'],
                        'items' => $previousItems,
                    ],
                    'after' => [
                        'customer_name' => $customerName,
                        'customer_phone' => $phone,
                        'shipping_address' => $address,
                        'subtotal' => $subtotal,
                        'discount' => $discount,
                        'delivery_charge' => $delivery,
                        'total' => $total,
                        'channel_id' => $attribution['channel_id'],
                        'source_id' => $attribution['source_id'],
                        'items' => array_map(static fn (array $item): array => [
                            'product_name' => $item['product_name'],
                            'sku' => $item['sku'],
                            'variant_description' => $item['variant_description'],
                            'quantity' => (float) $item['quantity'],
                            'unit_price' => (float) $item['selling_price'],
                            'line_total' => (float) $item['line_total'],
                        ], $items),
                    ],
                ]
            );
            $this->db->commit();
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['order_error'] = $error->getMessage();
            Response::redirect(Url::to($returnTo));
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        $_SESSION['order_success'] = 'Order updated successfully. Stock reservation and invoice details have been refreshed.';
        Response::redirect(Url::to('/orders'));
    }

    public function scanPackForm(): void
    {
        $context = $this->context('orders.view');
        $businessId = (int) $context['business']['id'];
        $tab = ($_GET['tab'] ?? 'fulfilled') === 'sent' ? 'sent' : 'fulfilled';
        $error = (string) ($_SESSION['order_error'] ?? '');
        $success = (string) ($_SESSION['order_success'] ?? '');
        unset($_SESSION['order_error'], $_SESSION['order_success']);
        $fulfilledWhere = 'o.business_id=:business_id AND o.deleted_at IS NULL AND o.fulfillment_status="packed"
            AND NOT EXISTS (SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)
            AND NOT EXISTS (SELECT 1 FROM courier_dispatch_jobs dj WHERE dj.business_id=o.business_id AND dj.order_id=o.id AND dj.status IN ("queued","processing"))';
        $sentWhere = 'o.business_id=:business_id AND o.deleted_at IS NULL
            AND EXISTS (SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)';
        $fulfilledCountQuery = $this->db->prepare('SELECT COUNT(*) FROM orders o WHERE ' . $fulfilledWhere);
        $fulfilledCountQuery->execute(['business_id' => $businessId]);
        $fulfilledCount = (int) $fulfilledCountQuery->fetchColumn();
        $sentCountQuery = $this->db->prepare('SELECT COUNT(*) FROM orders o WHERE ' . $sentWhere);
        $sentCountQuery->execute(['business_id' => $businessId]);
        $sentCount = (int) $sentCountQuery->fetchColumn();
        $where = $tab === 'sent' ? $sentWhere : $fulfilledWhere;
        $count = $this->db->prepare('SELECT COUNT(*) FROM orders o WHERE ' . $where);
        $count->execute(['business_id' => $businessId]);
        $pagination = $this->pagination((int)$count->fetchColumn());
        $orders = $this->db->prepare(
            'SELECT o.id,o.order_number,o.customer_name,o.customer_phone,o.total,o.order_status,o.fulfillment_status,
                    (SELECT i.id FROM invoices i WHERE i.order_id=o.id AND i.business_id=o.business_id ORDER BY i.id DESC LIMIT 1) AS invoice_id,
                    (SELECT i.invoice_number FROM invoices i WHERE i.order_id=o.id AND i.business_id=o.business_id ORDER BY i.id DESC LIMIT 1) AS invoice_number,
                    (SELECT h.created_at FROM order_status_histories h
                     WHERE h.business_id=o.business_id AND h.order_id=o.id AND h.to_status="ready_to_ship"
                     ORDER BY h.id DESC LIMIT 1) AS fulfilled_at,
                    (SELECT u.name FROM order_status_histories h
                     LEFT JOIN users u ON u.id=h.created_by
                     WHERE h.business_id=o.business_id AND h.order_id=o.id AND h.to_status="ready_to_ship"
                     ORDER BY h.id DESC LIMIT 1) AS fulfilled_by,
                    s.id AS shipment_id,s.consignment_id,s.status AS shipment_status,s.cod_amount,s.courier_charge,
                    cp.name AS courier_name,ca.name AS courier_account
             FROM orders o
             LEFT JOIN shipments s ON s.id=(SELECT sx.id FROM shipments sx WHERE sx.order_id=o.id AND sx.business_id=o.business_id ORDER BY sx.id DESC LIMIT 1)
             LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=o.business_id
             LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ' . $where . '
             ORDER BY o.updated_at DESC LIMIT ' . (int)$pagination['perPage'] . ' OFFSET ' . (int)$pagination['offset']
        );
        $orders->execute(['business_id' => $businessId]);
        $courierAccounts = $this->db->prepare(
            'SELECT ca.id,ca.name,cp.name AS provider_name,cp.code AS provider_code FROM courier_accounts ca
             INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ca.business_id=:business_id AND ca.enabled=1 AND ca.deleted_at IS NULL AND cp.code IN ("steadfast","pathao")
             ORDER BY FIELD(cp.code,"steadfast","pathao"),ca.id DESC'
        );
        $courierAccounts->execute(['business_id' => $businessId]);
        $dispatchBatches = $this->db->prepare(
            'SELECT b.id,b.status,b.total_count,b.sent_count,b.failed_count,b.created_at,b.started_at,b.completed_at,
                    cp.name AS provider_name,ca.name AS account_name,u.name AS created_by_name
             FROM courier_dispatch_batches b
             INNER JOIN courier_accounts ca ON ca.id=b.courier_account_id AND ca.business_id=b.business_id
             INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             LEFT JOIN users u ON u.id=b.created_by
             WHERE b.business_id=:business_id ORDER BY b.id DESC LIMIT 10'
        );
        $dispatchBatches->execute(['business_id' => $businessId]);
        $dispatchBatchRows = $dispatchBatches->fetchAll(PDO::FETCH_ASSOC);
        $dispatchIssuesByBatch = [];
        if ($dispatchBatchRows) {
            $batchSlots = [];
            $batchParams = [];
            foreach ($dispatchBatchRows as $index => $batchRow) {
                $key = 'batch_' . $index;
                $batchSlots[] = ':' . $key;
                $batchParams[$key] = (int) $batchRow['id'];
            }
            $issueQuery = $this->db->prepare(
                'SELECT j.batch_id,j.status,j.last_error,o.order_number
                 FROM courier_dispatch_jobs j INNER JOIN orders o ON o.id=j.order_id AND o.business_id=j.business_id
                 WHERE j.business_id=:business_id AND j.status IN ("failed","uncertain") AND j.batch_id IN (' . implode(',', $batchSlots) . ')
                 ORDER BY j.id DESC'
            );
            $issueQuery->execute(['business_id' => $businessId] + $batchParams);
            foreach ($issueQuery->fetchAll(PDO::FETCH_ASSOC) as $issue) {
                $dispatchIssuesByBatch[(int) $issue['batch_id']][] = $issue;
            }
        }
        $this->renderPage('operations/order-scan', [
            'error' => $error,
            'success' => $success,
            'orders' => $orders->fetchAll(),
            'courierAccounts' => $courierAccounts->fetchAll(),
            'pagination' => $pagination,
            'paginationPath' => '/fulfillment',
            'fulfillmentTab' => $tab,
            'fulfilledCount' => $fulfilledCount,
            'sentCount' => $sentCount,
            'dispatchBatches' => $dispatchBatchRows,
            'dispatchIssuesByBatch' => $dispatchIssuesByBatch,
        ], 'fulfillment');
    }

    public function dispatchBulkShipments(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['order_error'] = 'Your session expired. Select the orders and try again.';
            Response::redirect(Url::to('/fulfillment'));
        }
        $orderIds = $_POST['order_ids'] ?? [];
        if (!is_array($orderIds)) $orderIds = [];
        $orderIds = array_values(array_unique(array_filter(array_map(static function (mixed $id): int {
            $value = filter_var($id, FILTER_VALIDATE_INT);
            return $value !== false && $value > 0 ? (int) $value : 0;
        }, $orderIds))));
        $accountId = filter_var($_POST['courier_account_id'] ?? null, FILTER_VALIDATE_INT);
        $zone = (string) ($_POST['delivery_zone'] ?? 'outside_dhaka');
        $weight = trim((string) ($_POST['pathao_item_weight'] ?? '0.5'));
        if (!$orderIds || count($orderIds) > 100 || $accountId === false || $accountId < 1
            || !in_array($zone, ['inside_dhaka', 'outside_dhaka', 'remote'], true)
            || !is_numeric($weight) || (float) $weight < 0.1 || (float) $weight > 1000) {
            $_SESSION['order_error'] = 'Select between 1 and 100 packed orders, a courier account, delivery zone, and valid parcel weight.';
            Response::redirect(Url::to('/fulfillment'));
        }
        try {
            $this->db->beginTransaction();
            $accountQuery = $this->db->prepare(
                'SELECT ca.id,cp.code AS provider_code FROM courier_accounts ca
                 INNER JOIN courier_providers cp ON cp.id=ca.provider_id
                 WHERE ca.id=:id AND ca.business_id=:business_id AND ca.enabled=1 AND ca.deleted_at IS NULL'
            );
            $accountQuery->execute(['id' => $accountId, 'business_id' => $businessId]);
            $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
            if (!$account || !in_array($account['provider_code'], ['steadfast', 'pathao'], true)) {
                throw new \RuntimeException('Choose an enabled Steadfast or Pathao account for bulk dispatch.');
            }
            if ($account['provider_code'] === 'pathao' && ((float) $weight < 0.5 || (float) $weight > 10)) {
                throw new \RuntimeException('Pathao parcel weight must be between 0.5 and 10 kg.');
            }

            $slots = [];
            $orderParams = ['business_id' => $businessId];
            foreach ($orderIds as $index => $id) {
                $key = 'order_' . $index;
                $slots[] = ':' . $key;
                $orderParams[$key] = $id;
            }
            $eligible = $this->db->prepare(
                'SELECT o.id FROM orders o WHERE o.business_id=:business_id AND o.deleted_at IS NULL
                 AND o.fulfillment_status="packed" AND o.order_status<>"cancelled"
                 AND NOT EXISTS (SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)
                 AND o.id IN (' . implode(',', $slots) . ') ORDER BY o.id FOR UPDATE'
            );
            $eligible->execute($orderParams);
            $eligibleIds = array_map('intval', $eligible->fetchAll(PDO::FETCH_COLUMN));
            sort($eligibleIds);
            $requestedIds = $orderIds;
            sort($requestedIds);
            if ($eligibleIds !== $requestedIds) {
                throw new \RuntimeException('One or more selected orders are no longer packed or already have a courier shipment. Refresh the page and select again.');
            }

            $queued = $this->db->prepare('SELECT order_id FROM courier_dispatch_jobs WHERE business_id=:business_id AND status IN ("queued","processing") AND order_id IN (' . implode(',', $slots) . ') FOR UPDATE');
            $queued->execute($orderParams);
            if ($queued->fetchColumn() !== false) {
                throw new \RuntimeException('One or more selected orders are already in a courier dispatch queue.');
            }

            $batch = $this->db->prepare(
                'INSERT INTO courier_dispatch_batches (business_id,courier_account_id,created_by,delivery_zone,parcel_weight_kg,total_count)
                 VALUES (:business_id,:account_id,:created_by,:zone,:weight,:total_count)'
            );
            $batch->execute(['business_id' => $businessId, 'account_id' => $accountId, 'created_by' => $context['user_id'], 'zone' => $zone, 'weight' => $weight, 'total_count' => count($orderIds)]);
            $batchId = (int) $this->db->lastInsertId();
            $job = $this->db->prepare(
                'INSERT INTO courier_dispatch_jobs (batch_id,business_id,order_id,courier_account_id,delivery_zone,parcel_weight_kg)
                 VALUES (:batch_id,:business_id,:order_id,:account_id,:zone,:weight)'
            );
            foreach ($orderIds as $id) {
                $job->execute(['batch_id' => $batchId, 'business_id' => $businessId, 'order_id' => $id, 'account_id' => $accountId, 'zone' => $zone, 'weight' => $weight]);
            }
            $this->db->commit();
            $_SESSION['order_success'] = count($orderIds) . ' parcel(s) added to the dispatch queue. The worker sends them one at a time, 2 seconds apart.';
        } catch (\PDOException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $_SESSION['order_error'] = $error->getMessage();
        }
        Response::redirect(Url::to('/fulfillment'));
    }

    public function scanAndPackOrder(): void
    {
        $context = $this->context('orders.update');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['order_error'] = 'Your session expired. Scan the invoice again.';
            Response::redirect(Url::to('/fulfillment'));
        }
        $barcode = trim((string) ($_POST['barcode'] ?? ''));
        if ($barcode === '' || strlen($barcode) > 50) {
            $_SESSION['order_error'] = 'Scan or enter a valid invoice barcode.';
            Response::redirect(Url::to('/fulfillment'));
        }

        try {
            $this->db->beginTransaction();
            $lookup = $this->db->prepare(
                'SELECT i.invoice_number,o.id,o.order_number,o.order_status,o.fulfillment_status,o.warehouse_id
                 FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.business_id=i.business_id
                 WHERE i.business_id=:business_id AND i.invoice_number=:invoice_number
                   AND o.deleted_at IS NULL FOR UPDATE'
            );
            $lookup->execute(['business_id' => $businessId, 'invoice_number' => $barcode]);
            $order = $lookup->fetch();
            if (!$order) {
                throw new \RuntimeException('No invoice matches that barcode in this business.');
            }
            if (in_array($order['fulfillment_status'], ['shipped','delivered','returned','cancelled'], true)
                || in_array($order['order_status'], ['shipped','delivered','returned','cancelled'], true)) {
                throw new \RuntimeException('This order is no longer eligible for packing.');
            }
            if ($order['fulfillment_status'] === 'packed') {
                $this->db->commit();
                $_SESSION['order_success'] = 'Invoice ' . $order['invoice_number'] . ' is already packed.';
                Response::redirect(Url::to('/fulfillment'));
            }

            $lineQuery = $this->db->prepare(
                'SELECT variant_id,quantity,product_name FROM order_items
                 WHERE business_id=:business_id AND order_id=:order_id ORDER BY variant_id'
            );
            $lineQuery->execute(['business_id' => $businessId, 'order_id' => $order['id']]);
            $itemsByVariant = [];
            foreach ($lineQuery->fetchAll() as $item) {
                $variantId = (int) $item['variant_id'];
                if (!isset($itemsByVariant[$variantId])) {
                    $itemsByVariant[$variantId] = $item;
                } else {
                    $itemsByVariant[$variantId]['quantity'] += (float) $item['quantity'];
                }
            }
            $items = array_values($itemsByVariant);
            if (!$items) {
                throw new \RuntimeException('This order has no items to pack.');
            }

            $warehouseId = $order['warehouse_id'];
            if (!$warehouseId) {
                $warehouseQuery = $this->db->prepare(
                    'SELECT id FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY id LIMIT 1'
                );
                $warehouseQuery->execute(['business_id' => $businessId]);
                $warehouseId = $warehouseQuery->fetchColumn();
            }
            if (!$warehouseId) {
                throw new \RuntimeException('No active warehouse is configured for this business.');
            }

            $existingQuery = $this->db->prepare(
                'SELECT variant_id,SUM(quantity) AS quantity FROM stock_reservations
                 WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id AND status="reserved"
                 GROUP BY variant_id'
            );
            $existingQuery->execute(['business_id' => $businessId, 'order_id' => $order['id']]);
            $reservedByVariant = [];
            foreach ($existingQuery->fetchAll() as $reservationRow) {
                $reservedByVariant[(int) $reservationRow['variant_id']] = (float) $reservationRow['quantity'];
            }

            $toReserve = [];
            $stockQuery = $this->db->prepare(
                'SELECT id,warehouse_id,quantity,reserved_quantity FROM stock_levels
                 WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
            );
            foreach ($items as $item) {
                $variantId = (int) $item['variant_id'];
                $needed = max(0, (float) $item['quantity'] - ($reservedByVariant[$variantId] ?? 0));
                if ($needed <= 0.0000001) {
                    continue;
                }
                $stockQuery->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $warehouseId,
                    'variant_id' => $variantId,
                ]);
                $level = $stockQuery->fetch();
                if (!$level || (float) $level['quantity'] - (float) $level['reserved_quantity'] + 0.0000001 < $needed) {
                    throw new \RuntimeException('Not enough stock for ' . $item['product_name'] . '. The order stays pending.');
                }
                $toReserve[] = ['item' => $item, 'level' => $level, 'needed' => $needed];
            }

            foreach ($toReserve as $reservationData) {
                $item = $reservationData['item'];
                $level = $reservationData['level'];
                $needed = $reservationData['needed'];
                $newReserved = (float) $level['reserved_quantity'] + $needed;
                $this->db->prepare(
                    'UPDATE stock_levels SET reserved_quantity=:reserved WHERE id=:id AND business_id=:business_id'
                )->execute(['reserved' => $newReserved, 'id' => $level['id'], 'business_id' => $businessId]);
                $this->db->prepare(
                    'INSERT INTO stock_reservations (business_id,warehouse_id,variant_id,quantity,reference_type,reference_id,status)
                     VALUES (:business_id,:warehouse_id,:variant_id,:quantity,"order",:reference_id,"reserved")'
                )->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $level['warehouse_id'],
                    'variant_id' => $item['variant_id'],
                    'quantity' => $needed,
                    'reference_id' => $order['id'],
                ]);
                $this->db->prepare(
                    'INSERT INTO stock_movements
                     (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,reference_type,reference_id,notes,created_by)
                     VALUES (:business_id,:warehouse_id,:variant_id,"reserved",-:quantity,:balance,"order",:reference_id,"Reserved during barcode packing",:created_by)'
                )->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $level['warehouse_id'],
                    'variant_id' => $item['variant_id'],
                    'quantity' => $needed,
                    'balance' => (float) $level['quantity'] - $newReserved,
                    'reference_id' => $order['id'],
                    'created_by' => $context['user_id'],
                ]);
            }
            $this->db->prepare(
                'UPDATE orders SET order_status="ready_to_ship",fulfillment_status="packed",warehouse_id=:warehouse_id
                 WHERE id=:id AND business_id=:business_id'
            )->execute([
                'warehouse_id' => $warehouseId,
                'id' => $order['id'],
                'business_id' => $businessId,
            ]);
            $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,:from_status,"ready_to_ship","Packed by invoice barcode scan",:created_by)'
            )->execute([
                'business_id' => $businessId,
                'order_id' => $order['id'],
                'from_status' => $order['order_status'],
                'created_by' => $context['user_id'],
            ]);
            ActivityLogger::record($this->db,$businessId,(int)$context['user_id'],'order.packed','Packed order '.$order['order_number'],'order',(int)$order['id'],['invoice_number'=>$order['invoice_number']]);
            $this->db->commit();
            $_SESSION['order_success'] = 'Invoice ' . $order['invoice_number'] . ' packed and ready for courier.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['order_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/fulfillment'));
    }

    public function cancelFulfillment(): void
    {
        $context = $this->context('orders.update');
        $businessId = (int) $context['business']['id'];
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        if (!Csrf::valid($_POST['_csrf_token'] ?? null) || $orderId === false || $orderId < 1) {
            $_SESSION['order_error'] = 'Choose a valid fulfilled order.';
            Response::redirect(Url::to('/fulfillment?tab=fulfilled'));
        }

        try {
            $this->db->beginTransaction();
            $orderQuery = $this->db->prepare(
                'SELECT id,order_number,order_status,fulfillment_status FROM orders
                 WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $orderQuery->execute(['id' => $orderId, 'business_id' => $businessId]);
            $order = $orderQuery->fetch();
            if (!$order || $order['fulfillment_status'] !== 'packed') {
                throw new \RuntimeException('Only fulfilled orders waiting for a courier can be reverted.');
            }
            $shipmentQuery = $this->db->prepare('SELECT id FROM shipments WHERE business_id=:business_id AND order_id=:order_id LIMIT 1');
            $shipmentQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            if ($shipmentQuery->fetchColumn()) {
                throw new \RuntimeException('This order already has a courier shipment and cannot be reverted here.');
            }

            $previousStatusQuery = $this->db->prepare(
                'SELECT from_status FROM order_status_histories
                 WHERE business_id=:business_id AND order_id=:order_id AND to_status="ready_to_ship"
                 ORDER BY id DESC LIMIT 1'
            );
            $previousStatusQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $restoreOrderStatus = (string) ($previousStatusQuery->fetchColumn() ?: 'processing');
            if (!in_array($restoreOrderStatus, ['pending', 'confirmed', 'processing'], true)) {
                $restoreOrderStatus = 'processing';
            }

            $reservationsQuery = $this->db->prepare(
                'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                 WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id
                   AND status="reserved" ORDER BY variant_id,id FOR UPDATE'
            );
            $reservationsQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            foreach ($reservationsQuery->fetchAll() as $reservation) {
                $stockQuery = $this->db->prepare(
                    'SELECT id,quantity,reserved_quantity FROM stock_levels
                     WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
                );
                $stockQuery->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $reservation['warehouse_id'],
                    'variant_id' => $reservation['variant_id'],
                ]);
                $stock = $stockQuery->fetch();
                if (!$stock || (float) $stock['reserved_quantity'] < (float) $reservation['quantity']) {
                    throw new \RuntimeException('Reserved stock could not be reconciled. Contact an administrator before reverting fulfillment.');
                }
                $reservedAfter = (float) $stock['reserved_quantity'] - (float) $reservation['quantity'];
                $this->db->prepare('UPDATE stock_levels SET reserved_quantity=:reserved WHERE id=:id AND business_id=:business_id')
                    ->execute(['reserved' => $reservedAfter, 'id' => $stock['id'], 'business_id' => $businessId]);
                $this->db->prepare('UPDATE stock_reservations SET status="released" WHERE id=:id AND business_id=:business_id')
                    ->execute(['id' => $reservation['id'], 'business_id' => $businessId]);
                $this->db->prepare(
                    'INSERT INTO stock_movements
                     (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,reference_type,reference_id,notes,created_by)
                     VALUES (:business_id,:warehouse_id,:variant_id,"released",:quantity,:balance,"order",:order_id,"Fulfillment reverted before courier booking",:created_by)'
                )->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $reservation['warehouse_id'],
                    'variant_id' => $reservation['variant_id'],
                    'quantity' => $reservation['quantity'],
                    'balance' => (float) $stock['quantity'] - $reservedAfter,
                    'order_id' => $orderId,
                    'created_by' => $context['user_id'],
                ]);
            }

            $this->db->prepare(
                'UPDATE orders SET order_status=:status,fulfillment_status="unfulfilled"
                 WHERE id=:id AND business_id=:business_id'
            )->execute(['status' => $restoreOrderStatus, 'id' => $orderId, 'business_id' => $businessId]);
            $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,"ready_to_ship",:to_status,"Fulfillment cancelled before courier booking",:created_by)'
            )->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'to_status' => $restoreOrderStatus,
                'created_by' => $context['user_id'],
            ]);
            ActivityLogger::record($this->db, $businessId, (int) $context['user_id'], 'order.fulfillment_reverted', 'Reverted fulfillment for order ' . $order['order_number'], 'order', $orderId);
            $this->db->commit();
            $_SESSION['order_success'] = 'Fulfillment cancelled. The order is back in the packing queue and its stock reservation was released.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['order_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/fulfillment?tab=fulfilled'));
    }

    public function updateOrderStatus(): void
    {
        $context = $this->context('orders.update');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) { Response::redirect(Url::to('/orders')); }
        $id = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['order_status'] ?? '');
        $cancellationNote = trim((string) ($_POST['note'] ?? ''));
        $allowed = ['pending','confirmed','processing','ready_to_ship','shipped','delivered','cancelled','returned'];
        if ($id === false || !in_array($status, $allowed, true)) { Response::redirect(Url::to('/orders')); }
        if ($status === 'cancelled' && ($cancellationNote === '' || mb_strlen($cancellationNote, 'UTF-8') > 1000)) {
            $_SESSION['order_error'] = 'Enter a cancellation note (up to 1,000 characters).';
            Response::redirect(Url::to('/orders'));
        }
        $this->db->beginTransaction();
        $old = $this->db->prepare('SELECT order_status,fulfillment_status FROM orders WHERE id=:id AND business_id=:business_id FOR UPDATE');
        $old->execute(['id' => $id, 'business_id' => (int) $context['business']['id']]);
        $orderState = $old->fetch();
        if ($orderState) {
            $from = $orderState['order_status'];
            if ($status === 'cancelled') {
                $shipment = $this->db->prepare(
                    'SELECT id FROM shipments WHERE business_id=:business_id AND order_id=:order_id LIMIT 1'
                );
                $shipment->execute([
                    'business_id' => (int) $context['business']['id'],
                    'order_id' => $id,
                ]);
                if (
                    in_array($from, ['shipped','delivered','returned','cancelled'], true)
                    || in_array($orderState['fulfillment_status'], ['packed','shipped','delivered','returned','cancelled'], true)
                    || $shipment->fetchColumn()
                ) {
                    $this->db->rollBack();
                    $_SESSION['order_error'] = 'Orders that are packed or already sent to a courier cannot be cancelled here.';
                    Response::redirect(Url::to('/orders'));
                }
            }
            if ($status === 'ready_to_ship' && $orderState['fulfillment_status'] !== 'packed') {
                $this->db->rollBack();
                $_SESSION['order_error'] = 'Scan the invoice barcode to pack an order before dispatch.';
                Response::redirect(Url::to('/orders'));
            }
            if ($status === 'shipped' && $orderState['fulfillment_status'] !== 'shipped') {
                $this->db->rollBack();
                $_SESSION['order_error'] = 'Book the packed order with a courier before marking it shipped.';
                Response::redirect(Url::to('/orders'));
            }
            $fulfillment = match ($status) {
                'shipped' => 'shipped',
                'delivered' => 'delivered',
                'returned' => 'returned',
                'cancelled' => 'cancelled',
                default => $orderState['fulfillment_status'],
            };
            $update = $this->db->prepare('UPDATE orders SET order_status=:status, fulfillment_status=:fulfillment WHERE id=:id AND business_id=:business_id');
            $update->execute(['status' => $status, 'fulfillment' => $fulfillment, 'id' => $id, 'business_id' => (int) $context['business']['id']]);
            $history = $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,:from,:to,:notes,:created_by)'
            );
            $history->execute([
                'business_id' => (int) $context['business']['id'],
                'order_id' => $id,
                'from' => $from,
                'to' => $status,
                'notes' => $status === 'cancelled' ? $cancellationNote : null,
                'created_by' => $context['user_id'],
            ]);
            ActivityLogger::record($this->db,(int)$context['business']['id'],(int)$context['user_id'],'order.status_changed','Changed order '.$id.' from '.$from.' to '.$status,'order',$id,['from_status'=>$from,'to_status'=>$status,'note'=>$status==='cancelled'?$cancellationNote:null]);

            if ($status === 'cancelled' && $from !== 'cancelled') {
                $reservations = $this->db->prepare(
                    'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                     WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id AND status="reserved"'
                );
                $reservations->execute(['business_id'=>(int)$context['business']['id'],'order_id'=>$id]);
                foreach ($reservations->fetchAll() as $reservation) {
                    $stock = $this->db->prepare(
                        'SELECT id,reserved_quantity,quantity FROM stock_levels
                         WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
                    );
                    $stock->execute([
                        'business_id'=>(int)$context['business']['id'],
                        'warehouse_id'=>$reservation['warehouse_id'],
                        'variant_id'=>$reservation['variant_id'],
                    ]);
                    $level = $stock->fetch();
                    if ($level) {
                        $reserved = max(0, (float)$level['reserved_quantity'] - (float)$reservation['quantity']);
                        $release = $this->db->prepare(
                            'UPDATE stock_levels SET reserved_quantity=:reserved
                             WHERE id=:id AND business_id=:business_id'
                        );
                        $release->execute(['reserved'=>$reserved,'id'=>$level['id'],'business_id'=>(int)$context['business']['id']]);
                        $mark = $this->db->prepare(
                            'UPDATE stock_reservations SET status="released"
                             WHERE id=:id AND business_id=:business_id'
                        );
                        $mark->execute(['id'=>$reservation['id'],'business_id'=>(int)$context['business']['id']]);
                        $movement = $this->db->prepare(
                            'INSERT INTO stock_movements
                             (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,reference_type,reference_id,notes,created_by)
                             VALUES (:business_id,:warehouse_id,:variant_id,"released",:quantity,:balance,"order",:reference_id,"Reservation released",:created_by)'
                        );
                        $movement->execute([
                            'business_id'=>(int)$context['business']['id'],
                            'warehouse_id'=>$reservation['warehouse_id'],
                            'variant_id'=>$reservation['variant_id'],
                            'quantity'=>$reservation['quantity'],
                            'balance'=>(float)$level['quantity'] - $reserved,
                            'reference_id'=>$id,
                            'created_by'=>$context['user_id'],
                        ]);
                    }
                }
            }

            if ($status === 'delivered' && $from !== 'delivered') {
                $reservations = $this->db->prepare(
                    'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                     WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id AND status="reserved"'
                );
                $reservations->execute(['business_id'=>(int)$context['business']['id'],'order_id'=>$id]);
                foreach ($reservations->fetchAll() as $reservation) {
                    $stock = $this->db->prepare(
                        'SELECT id,reserved_quantity,quantity FROM stock_levels
                         WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
                    );
                    $stock->execute([
                        'business_id'=>(int)$context['business']['id'],
                        'warehouse_id'=>$reservation['warehouse_id'],
                        'variant_id'=>$reservation['variant_id'],
                    ]);
                    $level = $stock->fetch();
                    if ($level) {
                        $quantity = max(0, (float)$level['quantity'] - (float)$reservation['quantity']);
                        $reserved = max(0, (float)$level['reserved_quantity'] - (float)$reservation['quantity']);
                        $consume = $this->db->prepare(
                            'UPDATE stock_levels SET quantity=:quantity,reserved_quantity=:reserved
                             WHERE id=:id AND business_id=:business_id'
                        );
                        $consume->execute([
                            'quantity'=>$quantity,
                            'reserved'=>$reserved,
                            'id'=>$level['id'],
                            'business_id'=>(int)$context['business']['id'],
                        ]);
                        $mark = $this->db->prepare(
                            'UPDATE stock_reservations SET status="consumed"
                             WHERE id=:id AND business_id=:business_id'
                        );
                        $mark->execute(['id'=>$reservation['id'],'business_id'=>(int)$context['business']['id']]);
                        $movement = $this->db->prepare(
                            'INSERT INTO stock_movements
                             (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,reference_type,reference_id,notes,created_by)
                             VALUES (:business_id,:warehouse_id,:variant_id,"sold",-:quantity,:balance,"order",:reference_id,"Delivered sale stock deduction",:created_by)'
                        );
                        $movement->execute([
                            'business_id'=>(int)$context['business']['id'],
                            'warehouse_id'=>$reservation['warehouse_id'],
                            'variant_id'=>$reservation['variant_id'],
                            'quantity'=>$reservation['quantity'],
                            'balance'=>$quantity,
                            'reference_id'=>$id,
                            'created_by'=>$context['user_id'],
                        ]);
                    }
                }
            }
        }
        $this->db->commit();
        Response::redirect(Url::to('/orders'));
    }

    public function undoOrderCancellation(): void
    {
        $context = $this->context('orders.update');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/orders'));
        }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false || $orderId <= 0) {
            Response::redirect(Url::to('/orders'));
        }

        try {
            $this->db->beginTransaction();
            $orderQuery = $this->db->prepare(
                'SELECT order_status,fulfillment_status FROM orders
                 WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $orderQuery->execute(['id' => $orderId, 'business_id' => $businessId]);
            $order = $orderQuery->fetch();
            if (!$order || $order['order_status'] !== 'cancelled') {
                throw new \RuntimeException('Only a cancelled order can be restored.');
            }
            $shipment = $this->db->prepare(
                'SELECT id FROM shipments WHERE business_id=:business_id AND order_id=:order_id LIMIT 1'
            );
            $shipment->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            if ($shipment->fetchColumn()) {
                throw new \RuntimeException('This order already has a courier shipment and cannot be restored here.');
            }

            $cancellation = $this->db->prepare(
                'SELECT from_status FROM order_status_histories
                 WHERE business_id=:business_id AND order_id=:order_id AND to_status="cancelled"
                 ORDER BY id DESC LIMIT 1'
            );
            $cancellation->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $previousStatus = $cancellation->fetchColumn();
            $allowedPreviousStatuses = ['pending','confirmed','processing','ready_to_ship'];
            if (!is_string($previousStatus) || !in_array($previousStatus, $allowedPreviousStatuses, true)) {
                throw new \RuntimeException('The previous order status could not be restored safely.');
            }

            $releasedQuery = $this->db->prepare(
                'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                 WHERE business_id=:business_id AND reference_type="order" AND reference_id=:order_id AND status="released"
                 ORDER BY warehouse_id,variant_id,id FOR UPDATE'
            );
            $releasedQuery->execute(['business_id' => $businessId, 'order_id' => $orderId]);
            $releasedReservations = $releasedQuery->fetchAll();
            $stockQuery = $this->db->prepare(
                'SELECT id,quantity,reserved_quantity FROM stock_levels
                 WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id FOR UPDATE'
            );
            $groupedReservations = [];
            foreach ($releasedReservations as $reservation) {
                $key = $reservation['warehouse_id'] . ':' . $reservation['variant_id'];
                if (!isset($groupedReservations[$key])) {
                    $groupedReservations[$key] = [
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                        'quantity' => 0.0,
                        'reservations' => [],
                    ];
                }
                $groupedReservations[$key]['quantity'] += (float) $reservation['quantity'];
                $groupedReservations[$key]['reservations'][] = $reservation;
            }
            $restore = [];
            foreach ($groupedReservations as $group) {
                $stockQuery->execute([
                    'business_id' => $businessId,
                    'warehouse_id' => $group['warehouse_id'],
                    'variant_id' => $group['variant_id'],
                ]);
                $level = $stockQuery->fetch();
                if (!$level || (float) $level['quantity'] - (float) $level['reserved_quantity'] + 0.0000001 < $group['quantity']) {
                    throw new \RuntimeException('There is no longer enough available stock to undo this cancellation.');
                }
                $restore[] = ['group' => $group, 'level' => $level];
            }

            foreach ($restore as $item) {
                $group = $item['group'];
                $level = $item['level'];
                $reserved = (float) $level['reserved_quantity'] + $group['quantity'];
                $this->db->prepare(
                    'UPDATE stock_levels SET reserved_quantity=:reserved WHERE id=:id AND business_id=:business_id'
                )->execute([
                    'reserved' => $reserved,
                    'id' => $level['id'],
                    'business_id' => $businessId,
                ]);
                foreach ($group['reservations'] as $reservation) {
                    $this->db->prepare(
                        'UPDATE stock_reservations SET status="reserved"
                         WHERE id=:id AND business_id=:business_id AND status="released"'
                    )->execute(['id' => $reservation['id'], 'business_id' => $businessId]);
                    $this->db->prepare(
                        'INSERT INTO stock_movements
                         (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
                          reference_type,reference_id,notes,created_by)
                         VALUES (:business_id,:warehouse_id,:variant_id,"reserved",-:quantity,:balance,
                                 "order",:reference_id,"Stock reservation restored after cancellation undo",:created_by)'
                    )->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                        'quantity' => $reservation['quantity'],
                        'balance' => (float) $level['quantity'] - $reserved,
                        'reference_id' => $orderId,
                        'created_by' => $context['user_id'],
                    ]);
                }
            }

            if ($previousStatus === 'ready_to_ship' && $restore === []) {
                throw new \RuntimeException('This packed order has no released stock reservation to restore.');
            }
            $fulfillmentStatus = $restore === []
                ? 'unfulfilled'
                : ($previousStatus === 'ready_to_ship' ? 'packed' : 'reserved');
            $this->db->prepare(
                'UPDATE orders SET order_status=:status,fulfillment_status=:fulfillment
                 WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $previousStatus,
                'fulfillment' => $fulfillmentStatus,
                'id' => $orderId,
                'business_id' => $businessId,
            ]);
            $this->db->prepare(
                'INSERT INTO order_status_histories (business_id,order_id,from_status,to_status,notes,created_by)
                 VALUES (:business_id,:order_id,"cancelled",:to_status,"Cancellation undone",:created_by)'
            )->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'to_status' => $previousStatus,
                'created_by' => $context['user_id'],
            ]);
            $this->db->commit();
            $_SESSION['order_success'] = 'Order cancellation undone.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['order_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/orders'));
    }

    public function invoices(): void
    {
        $context = $this->context('orders.view');
        $businessId = (int) $context['business']['id'];
        $tab = in_array($_GET['tab'] ?? '', ['new', 'all', 'pending-stock', 'fulfilled', 'courier-sent', 'cancelled'], true) ? (string) ($_GET['tab'] ?? 'new') : 'new';
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120, 'UTF-8');
        $from = trim((string) ($_GET['from'] ?? '')); $to = trim((string) ($_GET['to'] ?? ''));
        $validDate = static function (string $date): bool { $parts = explode('-', $date); return count($parts) === 3 && checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0)); };
        if ($from !== '' && !$validDate($from)) $from = '';
        if ($to !== '' && !$validDate($to)) $to = '';
        if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
        $baseWhere = 'i.business_id=:business_id AND o.business_id=:order_business_id';
        $baseParams = ['business_id' => $businessId, 'order_business_id' => $businessId];
        if ($search !== '') {
            $baseWhere .= ' AND (i.invoice_number LIKE :search_invoice OR o.order_number LIKE :search_order OR o.customer_name LIKE :search_name OR o.customer_phone LIKE :search_phone)';
            $baseParams += ['search_invoice' => '%' . $search . '%', 'search_order' => '%' . $search . '%', 'search_name' => '%' . $search . '%', 'search_phone' => '%' . $search . '%'];
        }
        if ($from !== '') { $baseWhere .= ' AND o.created_at>=:date_from'; $baseParams['date_from'] = $from . ' 00:00:00'; }
        if ($to !== '') { $baseWhere .= ' AND o.created_at<DATE_ADD(:date_to,INTERVAL 1 DAY)'; $baseParams['date_to'] = $to; }
        $countsQuery = $this->db->prepare('SELECT COUNT(*) AS all_count,
                COALESCE(SUM(o.order_status NOT IN ("cancelled","pending") AND NOT EXISTS(SELECT 1 FROM shipments sn WHERE sn.business_id=o.business_id AND sn.order_id=o.id) AND (i.first_printed_at IS NULL OR o.fulfillment_status<>"packed")),0) AS new_invoice,
                COALESCE(SUM(o.order_status="pending" AND o.fulfillment_status="unfulfilled" AND NOT EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)),0) AS pending_stock,
                COALESCE(SUM(o.fulfillment_status="packed" AND o.order_status<>"cancelled" AND NOT EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)),0) AS fulfilled,
                COALESCE(SUM(o.order_status<>"cancelled" AND EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)),0) AS courier_sent,
                COALESCE(SUM(o.order_status="cancelled"),0) AS cancelled
             FROM invoices i JOIN orders o ON o.id=i.order_id AND o.business_id=i.business_id WHERE ' . $baseWhere);
        $countsQuery->execute($baseParams); $tabCounts = $countsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $tabWhere = match ($tab) {
            'new' => ' AND o.order_status NOT IN ("cancelled","pending") AND NOT EXISTS(SELECT 1 FROM shipments sn WHERE sn.business_id=o.business_id AND sn.order_id=o.id) AND (i.first_printed_at IS NULL OR o.fulfillment_status<>"packed")',
            'pending-stock' => ' AND o.order_status="pending" AND o.fulfillment_status="unfulfilled" AND NOT EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)',
            'fulfilled' => ' AND o.fulfillment_status="packed" AND o.order_status<>"cancelled" AND NOT EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)',
            'courier-sent' => ' AND o.order_status<>"cancelled" AND EXISTS(SELECT 1 FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id)',
            'cancelled' => ' AND o.order_status="cancelled"',
            default => '',
        };
        $where = $baseWhere . $tabWhere;
        $count = $this->db->prepare('SELECT COUNT(*) FROM invoices i JOIN orders o ON o.id=i.order_id AND o.business_id=i.business_id WHERE ' . $where);
        $count->execute($baseParams);
        $pagination = $this->pagination((int)$count->fetchColumn());
        $invoices = $this->db->prepare(
            'SELECT i.*,o.order_number,o.customer_name,o.customer_phone,o.shipping_address,o.district_name,o.upazila_name,o.created_at AS order_date,
                    o.order_status,o.fulfillment_status,
                    (SELECT sx.consignment_id FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id ORDER BY sx.id DESC LIMIT 1) AS consignment_id,
                    (SELECT sx.status FROM shipments sx WHERE sx.business_id=o.business_id AND sx.order_id=o.id ORDER BY sx.id DESC LIMIT 1) AS shipment_status
             FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.business_id=i.business_id
             WHERE ' . $where . ' ORDER BY i.created_at DESC LIMIT ' . (int)$pagination['perPage'] . ' OFFSET ' . (int)$pagination['offset']
        );
        $invoices->execute($baseParams);
        $this->renderPage('operations/invoices', [
            'invoices' => $invoices->fetchAll(),
            'pagination' => $pagination,
            'paginationPath' => '/invoices',
            'invoiceTab' => $tab, 'invoiceTabCounts' => $tabCounts,
            'invoiceSearch' => $search, 'invoiceFrom' => $from, 'invoiceTo' => $to,
            'success' => (string) ($_SESSION['invoice_success'] ?? ''),
            'error' => (string) ($_SESSION['invoice_error'] ?? ''),
        ], 'invoices');
        unset($_SESSION['invoice_success'], $_SESSION['invoice_error']);
    }

    public function createInvoice(): void
    {
        $context = $this->context('orders.create');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) { Response::redirect(Url::to('/invoices')); }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        if ($orderId === false) { Response::redirect(Url::to('/invoices')); }
        try {
            $this->db->beginTransaction();
            $order = $this->db->prepare(
                'SELECT id FROM orders WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL FOR UPDATE'
            );
            $order->execute(['id' => $orderId, 'business_id' => $businessId]);
            if (!$order->fetchColumn()) {
                throw new \RuntimeException('Order not found.');
            }
            $invoiceId = $this->createInvoiceForOrder($businessId, $orderId);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/invoices/print?id=' . $invoiceId));
    }

    public function printInvoice(): void
    {
        $context = $this->context('orders.view');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id === null || $id <= 0) {
            http_response_code(404);
            Response::html('Invoice not found', 404);
            return;
        }
        $this->renderInvoiceLabels([(int) $id], $context);
    }

    public function printSelectedInvoices(): void
    {
        $context = $this->context('orders.view');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['invoice_error'] = 'Your session expired. Select the invoices again.';
            Response::redirect(Url::to('/invoices'));
            return;
        }
        $submittedIds = $_POST['invoice_ids'] ?? null;
        if (!is_array($submittedIds) || $submittedIds === []) {
            $_SESSION['invoice_error'] = 'Select at least one invoice to print.';
            Response::redirect(Url::to('/invoices'));
            return;
        }
        $ids = [];
        foreach ($submittedIds as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                $_SESSION['invoice_error'] = 'One or more selected invoices are invalid.';
                Response::redirect(Url::to('/invoices'));
                return;
            }
            $ids[$id] = $id;
        }
        if (count($ids) > 250) {
            $_SESSION['invoice_error'] = 'Print no more than 250 invoice labels at a time.';
            Response::redirect(Url::to('/invoices'));
            return;
        }
        $this->renderInvoiceLabels(array_values($ids), $context, true);
    }

    public function documentSettings(): void
    {
        $context = $this->context('settings.manage');
        $this->requirePermission($context['business'], 'settings.manage');
        $this->requireWorkspaceSettingsPlan($context['business']);
        $businessId = (int) $context['business']['id'];
        $businessQuery = $this->db->prepare('SELECT logo_path FROM businesses WHERE id=:business_id');
        $businessQuery->execute(['business_id' => $businessId]);
        $business = array_merge($context['business'], $businessQuery->fetch() ?: []);
        $galleryColumnsQuery = $this->db->prepare('SELECT setting_value FROM business_settings WHERE business_id=:business_id AND setting_key="gallery_columns" LIMIT 1');
        $galleryColumnsQuery->execute(['business_id' => $businessId]);
        $galleryColumns = (int) ($galleryColumnsQuery->fetchColumn() ?: 4);
        $this->renderPage('operations/document-settings', [
            'business' => $business,
            'documentSettings' => $this->loadDocumentSettings($businessId),
            'workspaceThemes' => WorkspaceTheme::all(),
            'galleryColumns' => max(1, min(6, $galleryColumns)),
            'success' => (string) ($_SESSION['settings_success'] ?? ''),
            'error' => (string) ($_SESSION['settings_error'] ?? ''),
        ], 'settings');
        unset($_SESSION['settings_success'], $_SESSION['settings_error']);
    }

    public function saveDocumentSettings(): void
    {
        $context = $this->context('settings.manage');
        $this->requirePermission($context['business'], 'settings.manage');
        $this->requireWorkspaceSettingsPlan($context['business']);
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['settings_error'] = 'Your session expired. Please save your changes again.';
            Response::redirect(Url::to('/settings'));
            return;
        }

        $businessId = (int) $context['business']['id'];
        $settings = [
            'invoice_title' => trim((string) ($_POST['invoice_title'] ?? '')),
            'invoice_memo' => trim((string) ($_POST['invoice_memo'] ?? '')),
            'pdf_memo' => trim((string) ($_POST['pdf_memo'] ?? '')),
            'workspace_theme' => trim((string) ($_POST['workspace_theme'] ?? 'ocean')),
            'gallery_columns' => (string) filter_var($_POST['gallery_columns'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['default' => 4, 'min_range' => 1, 'max_range' => 6]]),
        ];
        if (!array_key_exists($settings['workspace_theme'], WorkspaceTheme::all())) {
            $_SESSION['settings_error'] = 'Choose one of the available workspace themes.';
            Response::redirect(Url::to('/settings'));
            return;
        }
        if ($settings['invoice_title'] === '' || mb_strlen($settings['invoice_title'], 'UTF-8') > 40
            || mb_strlen($settings['invoice_memo'], 'UTF-8') > 500
            || mb_strlen($settings['pdf_memo'], 'UTF-8') > 1000) {
            $_SESSION['settings_error'] = 'Enter an invoice title (up to 40 characters); invoice and general PDF memos must be 500 and 1,000 characters or fewer.';
            Response::redirect(Url::to('/settings'));
            return;
        }

        $newLogoPaths = [];
        try {
            $invoiceLogo = $this->validateDocumentLogo($_FILES['invoice_logo'] ?? null);
            $systemLogo = $this->validateDocumentLogo($_FILES['system_logo'] ?? null);
            if ($invoiceLogo !== null) {
                $newLogoPaths['invoice_logo_path'] = $this->storeDocumentLogo($invoiceLogo);
            }
            if ($systemLogo !== null) {
                $newLogoPaths['system_logo_path'] = $this->storeDocumentLogo($systemLogo);
            }

            $oldSettings = $this->loadDocumentSettings($businessId);
            $oldSystemLogo = (string) ($context['business']['logo_path'] ?? '');
            $removeInvoiceLogo = isset($_POST['remove_invoice_logo']);
            $removeSystemLogo = isset($_POST['remove_system_logo']);
            $invoiceLogoPath = $removeInvoiceLogo ? '' : ($newLogoPaths['invoice_logo_path'] ?? $oldSettings['invoice_logo_path']);
            $systemLogoPath = $removeSystemLogo ? '' : ($newLogoPaths['system_logo_path'] ?? $oldSystemLogo);

            $this->db->beginTransaction();
            $updateSetting = $this->db->prepare(
                'INSERT INTO business_settings (business_id,setting_key,setting_value)
                 VALUES (:business_id,:setting_key,:setting_value)
                 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
            );
            foreach ($settings + ['invoice_logo_path' => $invoiceLogoPath] as $key => $value) {
                $updateSetting->execute([
                    'business_id' => $businessId,
                    'setting_key' => $key,
                    'setting_value' => $value,
                ]);
            }
            $this->db->prepare('UPDATE businesses SET logo_path=:logo_path WHERE id=:business_id')
                ->execute(['logo_path' => $systemLogoPath !== '' ? $systemLogoPath : null, 'business_id' => $businessId]);
            $this->db->commit();

            if ($removeInvoiceLogo || isset($newLogoPaths['invoice_logo_path'])) {
                $this->removeDocumentLogo($oldSettings['invoice_logo_path']);
            }
            if ($removeSystemLogo || isset($newLogoPaths['system_logo_path'])) {
                $this->removeDocumentLogo($oldSystemLogo);
            }
            $_SESSION['settings_success'] = 'Workspace settings saved.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($newLogoPaths as $path) {
                $this->removeDocumentLogo($path);
            }
            $_SESSION['settings_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            foreach ($newLogoPaths as $path) {
                $this->removeDocumentLogo($path);
            }
            throw $error;
        }
        Response::redirect(Url::to('/settings'));
    }

    private function renderInvoiceLabels(array $ids, array $context, bool $redirectOnMissing = false): void
    {
        $businessId = (int) $context['business']['id'];
        $params = ['business_id' => $businessId];
        $placeholders = [];
        foreach (array_values($ids) as $index => $id) {
            $placeholder = ':invoice_id_' . $index;
            $placeholders[] = $placeholder;
            $params['invoice_id_' . $index] = $id;
        }
        $invoiceQuery = $this->db->prepare(
            'SELECT i.*,o.order_number,o.customer_name,o.customer_phone,o.shipping_address,
                    o.order_status,o.fulfillment_status,o.created_at AS order_date
             FROM invoices i INNER JOIN orders o ON o.id=i.order_id AND o.business_id=i.business_id
             WHERE i.business_id=:business_id AND i.id IN (' . implode(',', $placeholders) . ')'
        );
        $invoiceQuery->execute($params);
        $invoiceRows = [];
        foreach ($invoiceQuery->fetchAll() as $row) {
            $invoiceRows[(int) $row['id']] = $row;
        }
        if (count($invoiceRows) !== count($ids)) {
            if ($redirectOnMissing) {
                $_SESSION['invoice_error'] = 'One or more selected invoices were not found in this workspace.';
                Response::redirect(Url::to('/invoices'));
            }
            http_response_code(404);
            Response::html('Invoice not found', 404);
            return;
        }
        foreach ($invoiceRows as $row) {
            if ($row['order_status'] === 'cancelled') {
                if ($redirectOnMissing) {
                    $_SESSION['invoice_error'] = 'Cancelled order invoices cannot be printed.';
                    Response::redirect(Url::to('/invoices?tab=cancelled'));
                }
                http_response_code(403);
                Response::html('Cancelled order invoices cannot be printed.', 403);
                return;
            }
        }
        $printedParams = ['business_id' => $businessId]; $printedIds = [];
        foreach (array_values($ids) as $index => $invoiceId) { $placeholder = ':printed_invoice_' . $index; $printedIds[] = $placeholder; $printedParams['printed_invoice_' . $index] = $invoiceId; }
        $this->db->prepare('UPDATE invoices SET first_printed_at=COALESCE(first_printed_at,UTC_TIMESTAMP()),print_count=print_count+1 WHERE business_id=:business_id AND id IN (' . implode(',', $printedIds) . ')')->execute($printedParams);

        $itemQuery = $this->db->prepare(
            'SELECT * FROM invoice_items WHERE invoice_id IN (' . implode(',', $placeholders) . ')
             ORDER BY invoice_id,id'
        );
        $itemParams = $params;
        unset($itemParams['business_id']);
        $itemQuery->execute($itemParams);
        $itemsByInvoice = [];
        foreach ($itemQuery->fetchAll() as $item) {
            $itemsByInvoice[(int) $item['invoice_id']][] = $item;
        }
        $generator = new BarcodeGeneratorSVG();
        $printInvoices = [];
        foreach ($ids as $id) {
            $row = $invoiceRows[(int) $id];
            $barcodeSvg = $generator->getBarcode($row['invoice_number'], BarcodeGeneratorSVG::TYPE_CODE_128, 2, 42);
            $barcodeSvg = preg_replace('/^<\?xml[^>]*\?>\s*<!DOCTYPE svg[^>]*>\s*/i', '', $barcodeSvg) ?? $barcodeSvg;
            $printInvoices[] = [
                'invoice' => $row,
                'items' => $itemsByInvoice[(int) $id] ?? [],
                'barcodeData' => 'data:image/svg+xml;base64,' . base64_encode($barcodeSvg),
            ];
        }
        $this->render('operations/invoice-print', [
            'business' => $context['business'],
            'documentSettings' => $this->loadDocumentSettings($businessId),
            'printInvoices' => $printInvoices,
            'bulkPrint' => count($ids) > 1,
        ]);
    }

    private function loadDocumentSettings(int $businessId): array
    {
        $settings = [
            'invoice_title' => 'INVOICE',
            'invoice_memo' => 'Thank you for your order.',
            'pdf_memo' => '',
            'invoice_logo_path' => '',
        ];
        $query = $this->db->prepare(
            'SELECT setting_key,setting_value FROM business_settings
             WHERE business_id=:business_id AND setting_key IN ("invoice_title","invoice_memo","pdf_memo","invoice_logo_path")'
        );
        $query->execute(['business_id' => $businessId]);
        foreach ($query->fetchAll() as $row) {
            if (array_key_exists($row['setting_key'], $settings)) {
                $settings[$row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        }
        return $settings;
    }

    private function validateDocumentLogo(mixed $upload): ?array
    {
        if ($upload === null) {
            return null;
        }
        if (!is_array($upload)) {
            throw new \RuntimeException('Choose a valid logo image.');
        }
        $error = filter_var($upload['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Logo files must be 5 MB or smaller.',
                UPLOAD_ERR_PARTIAL => 'The logo upload was incomplete. Please try again.',
                UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is unavailable.',
                UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded logo.',
                default => 'The logo could not be uploaded. Please try again.',
            };
            throw new \RuntimeException($message);
        }
        $temporaryPath = $upload['tmp_name'] ?? null;
        if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
            throw new \RuntimeException('Choose a valid logo image.');
        }
        $size = filesize($temporaryPath);
        if ($size === false || $size <= 0 || $size > self::MAX_DOCUMENT_LOGO_BYTES) {
            throw new \RuntimeException('Logo files must be greater than 0 bytes and no larger than 5 MB.');
        }
        $imageInfo = @getimagesize($temporaryPath);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
        $types = [
            'image/jpeg' => ['extension' => 'jpg', 'type' => IMAGETYPE_JPEG],
            'image/png' => ['extension' => 'png', 'type' => IMAGETYPE_PNG],
            'image/webp' => ['extension' => 'webp', 'type' => IMAGETYPE_WEBP],
        ];
        if (!is_string($mimeType) || !isset($types[$mimeType]) || $imageInfo === false
            || ($imageInfo[2] ?? null) !== $types[$mimeType]['type']
            || ($imageInfo[0] ?? 0) < 1 || ($imageInfo[1] ?? 0) < 1
            || $imageInfo[0] > 8000 || $imageInfo[1] > 8000
            || $imageInfo[0] * $imageInfo[1] > 25000000) {
            throw new \RuntimeException('Use a valid JPEG, PNG, or WebP logo up to 8,000 pixels per side.');
        }
        return ['temporary_path' => $temporaryPath, 'extension' => $types[$mimeType]['extension']];
    }

    private function storeDocumentLogo(array $upload): string
    {
        $directory = $this->basePath . '/public/uploads/branding';
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('The logo directory could not be created.');
        }
        if (!is_writable($directory)) {
            throw new \RuntimeException('The logo directory is not writable by the server.');
        }
        $relativePath = 'uploads/branding/' . bin2hex(random_bytes(16)) . '.' . $upload['extension'];
        if (!move_uploaded_file($upload['temporary_path'], $this->basePath . '/public/' . $relativePath)) {
            throw new \RuntimeException('The server could not save the uploaded logo.');
        }
        return $relativePath;
    }

    private function removeDocumentLogo(string $relativePath): void
    {
        if (preg_match('#\Auploads/branding/[a-f0-9]{32}\.(?:jpg|png|webp)\z#D', $relativePath) !== 1) {
            return;
        }
        $path = $this->basePath . '/public/' . $relativePath;
        if (is_file($path) && !unlink($path)) {
            error_log('Unable to remove a replaced document logo.');
        }
    }

    public function customers(): void
    {
        $context = $this->context('customers.view');
        $businessId = (int) $context['business']['id'];
        $search = trim((string) ($_GET['q'] ?? ''));
        $segment = (string) ($_GET['segment'] ?? '');
        $where = 'c.business_id=:business_id AND c.deleted_at IS NULL';
        $params = ['business_id' => $businessId];
        if ($search !== '') {
            $where .= ' AND (c.phone LIKE :phone_search OR c.name LIKE :name_search)';
            $params['phone_search'] = '%' . $search . '%';
            $params['name_search'] = '%' . $search . '%';
        }
        $orderCountSql = '(SELECT COUNT(DISTINCT o.id) FROM orders o WHERE o.business_id=c.business_id AND o.deleted_at IS NULL AND (o.customer_id=c.id OR (c.phone IS NOT NULL AND c.phone<>"" AND o.customer_phone=c.phone)))';
        $segmentCondition = match ($segment) {
            'repeat' => $orderCountSql . ' > 1',
            'three_four' => $orderCountSql . ' BETWEEN 3 AND 4',
            'royal' => $orderCountSql . ' >= 5',
            default => '',
        };
        if ($segmentCondition !== '') {
            $where .= ' AND ' . $segmentCondition;
        }
        $countQuery = $this->db->prepare('SELECT COUNT(*) FROM customers c WHERE ' . $where);
        $countQuery->execute($params);
        $totalRows = (int) $countQuery->fetchColumn();
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
        $totalPages = max(1, (int) ceil($totalRows / 20));
        $page = min((int) $page, $totalPages);
        $pagination = ['page' => $page, 'perPage' => 20, 'totalRows' => $totalRows, 'totalPages' => $totalPages, 'offset' => ($page - 1) * 20];
        $ordersSumSql = '(SELECT COALESCE(SUM(o.total),0) FROM orders o WHERE o.business_id=c.business_id AND o.deleted_at IS NULL AND (o.customer_id=c.id OR (c.phone IS NOT NULL AND c.phone<>"" AND o.customer_phone=c.phone)))';
        $lastOrderSql = '(SELECT MAX(o.created_at) FROM orders o WHERE o.business_id=c.business_id AND o.deleted_at IS NULL AND (o.customer_id=c.id OR (c.phone IS NOT NULL AND c.phone<>"" AND o.customer_phone=c.phone)))';
        $query = $this->db->prepare(
            'SELECT c.id,c.name,c.phone,c.email,c.status,c.created_at,' . $orderCountSql . ' AS order_count,'
            . $ordersSumSql . ' AS lifetime_value,' . $lastOrderSql . ' AS last_order_at
             FROM customers c WHERE ' . $where . '
             ORDER BY order_count DESC,lifetime_value DESC,c.name ASC
             LIMIT 20 OFFSET ' . (int) $pagination['offset']
        );
        $query->execute($params);
        $customers = $query->fetchAll(PDO::FETCH_ASSOC);
        $summaryQuery = $this->db->prepare(
            'SELECT COUNT(*) AS total_customers,
                    SUM(CASE WHEN order_count>1 THEN 1 ELSE 0 END) AS repeat_customers,
                    SUM(CASE WHEN order_count BETWEEN 3 AND 4 THEN 1 ELSE 0 END) AS three_four_customers,
                    SUM(CASE WHEN order_count>=5 THEN 1 ELSE 0 END) AS royal_customers
             FROM (SELECT c.id,' . $orderCountSql . ' AS order_count FROM customers c WHERE c.business_id=:business_id AND c.deleted_at IS NULL) customer_summary'
        );
        $summaryQuery->execute(['business_id' => $businessId]);
        $this->renderPage('operations/customers', [
            'customers' => $customers,
            'summary' => $summaryQuery->fetch(PDO::FETCH_ASSOC) ?: [],
            'search' => $search,
            'segment' => $segment,
            'pagination' => $pagination,
            'paginationPath' => '/customers',
        ], 'customers');
    }
    public function finance(): void
    {
        $context = $this->context('finance.view');
        $businessId = (int) $context['business']['id'];
        $accounts = $this->db->prepare('SELECT a.*,
                (SELECT COUNT(*) FROM expenses e WHERE e.business_id=a.business_id AND e.account_id=a.id) AS expense_count,
                a.opening_balance + COALESCE((SELECT SUM(t.amount) FROM account_transactions t WHERE t.business_id=a.business_id AND t.account_id=a.id),0)
                  - COALESCE((SELECT SUM(e.amount) FROM expenses e WHERE e.business_id=a.business_id AND e.account_id=a.id),0) AS current_balance
             FROM accounts a WHERE a.business_id=:business_id ORDER BY a.status,a.account_type,a.name');
        $accounts->execute(['business_id'=>$businessId]);
        $from=(string)($_GET['expense_from']??''); $to=(string)($_GET['expense_to']??'');
        if($from!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$from)||strtotime($from)===false))$from='';
        if($to!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$to)||strtotime($to)===false))$to='';
        if($from!==''&&$to!==''&&$from>$to)[$from,$to]=[$to,$from];
        $categoryFilter=trim((string)($_GET['category']??'')); $payeeFilter=trim((string)($_GET['payee']??''));
        $expenseWhere='e.business_id=:business_id'; $expenseParams=['business_id'=>$businessId];
        if($from!==''){$expenseWhere.=' AND e.expense_date>=:expense_from';$expenseParams['expense_from']=$from;}
        if($to!==''){$expenseWhere.=' AND e.expense_date<=:expense_to';$expenseParams['expense_to']=$to;}
        if($categoryFilter!==''){$expenseWhere.=' AND e.category=:category';$expenseParams['category']=$categoryFilter;}
        if($payeeFilter!==''){$expenseWhere.=' AND e.payee=:payee';$expenseParams['payee']=$payeeFilter;}
        $expenses=$this->db->prepare('SELECT e.*,a.name AS account_name FROM expenses e LEFT JOIN accounts a ON a.id=e.account_id AND a.business_id=e.business_id WHERE '.$expenseWhere.' ORDER BY e.expense_date DESC,e.id DESC LIMIT 100');
        $expenses->execute($expenseParams);
        $expenseFilteredTotal=$this->db->prepare('SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE '.$expenseWhere);$expenseFilteredTotal->execute($expenseParams);
        $deposits=$this->db->prepare('SELECT t.transaction_date,t.amount,t.reference,t.notes,a.name AS account_name FROM account_transactions t JOIN accounts a ON a.id=t.account_id AND a.business_id=t.business_id WHERE t.business_id=:business_id ORDER BY t.transaction_date DESC,t.id DESC LIMIT 20');$deposits->execute(['business_id'=>$businessId]);
        $expenseOptions=$this->db->prepare('SELECT DISTINCT category FROM expenses WHERE business_id=:business_id AND category<>"" ORDER BY category');$expenseOptions->execute(['business_id'=>$businessId]);
        $payeeOptions=$this->db->prepare('SELECT DISTINCT payee FROM expenses WHERE business_id=:business_id AND payee IS NOT NULL AND payee<>"" ORDER BY payee');$payeeOptions->execute(['business_id'=>$businessId]);
        $summary = $this->db->prepare('SELECT COALESCE(SUM(CASE WHEN DATE_FORMAT(created_at,"%Y-%m")=DATE_FORMAT(CURRENT_DATE(),"%Y-%m") THEN paid_amount ELSE 0 END),0) AS collected_month, COALESCE(SUM(CASE WHEN DATE_FORMAT(created_at,"%Y-%m")=DATE_FORMAT(CURRENT_DATE(),"%Y-%m") THEN total-paid_amount ELSE 0 END),0) AS receivable FROM orders WHERE business_id=:business_id AND deleted_at IS NULL AND order_status NOT IN ("cancelled","returned")');
        $summary->execute(['business_id'=>$businessId]);
        $expenseSummary = $this->db->prepare('SELECT COALESCE(SUM(CASE WHEN DATE_FORMAT(expense_date,"%Y-%m")=DATE_FORMAT(CURRENT_DATE(),"%Y-%m") THEN amount ELSE 0 END),0) AS spent_month, COALESCE(SUM(amount),0) AS spent_all FROM expenses WHERE business_id=:business_id');
        $expenseSummary->execute(['business_id'=>$businessId]);
        $businessTimezone = new \DateTimeZone((string) $context['business']['timezone']);
        $monthStart = (new \DateTimeImmutable('today', $businessTimezone))->modify('first day of this month')->modify('-5 months');
        $monthEnd = (new \DateTimeImmutable('today', $businessTimezone))->modify('first day of next month');
        $monthlyExpensesQuery = $this->db->prepare(
            'SELECT DATE_FORMAT(expense_date,"%Y-%m") AS month_key,SUM(amount) AS total
             FROM expenses WHERE business_id=:business_id AND expense_date>=:month_start AND expense_date<:month_end
             GROUP BY DATE_FORMAT(expense_date,"%Y-%m") ORDER BY month_key'
        );
        $monthlyExpensesQuery->execute([
            'business_id' => $businessId,
            'month_start' => $monthStart->format('Y-m-d'),
            'month_end' => $monthEnd->format('Y-m-d'),
        ]);
        $monthlyExpenseTotals = [];
        foreach ($monthlyExpensesQuery->fetchAll() as $monthRow) {
            $monthlyExpenseTotals[$monthRow['month_key']] = (float) $monthRow['total'];
        }
        $expenseTrend = [];
        for ($monthIndex = 0; $monthIndex < 6; $monthIndex++) {
            $month = $monthStart->modify('+' . $monthIndex . ' months');
            $monthKey = $month->format('Y-m');
            $expenseTrend[] = ['label' => $month->format('M'), 'key' => $monthKey, 'total' => $monthlyExpenseTotals[$monthKey] ?? 0.0];
        }
        $this->renderPage('operations/finance', [
            'accounts'=>$accounts->fetchAll(), 'expenses'=>$expenses->fetchAll(),
            'summary'=>$summary->fetch() ?: ['collected_month'=>0,'receivable'=>0],
            'expenseSummary'=>$expenseSummary->fetch() ?: ['spent_month'=>0,'spent_all'=>0],
            'expenseFilters'=>['from'=>$from,'to'=>$to,'category'=>$categoryFilter,'payee'=>$payeeFilter],
            'expenseFilteredTotal'=>(float)$expenseFilteredTotal->fetchColumn(),
            'recentDeposits'=>$deposits->fetchAll(),
            'expenseCategoryOptions'=>$expenseOptions->fetchAll(PDO::FETCH_COLUMN),
            'expensePayeeOptions'=>$payeeOptions->fetchAll(PDO::FETCH_COLUMN),
            'expenseTrend' => $expenseTrend,
            'canManageFinance'=>$this->hasPermission($context['business'],'finance.manage'),
        ], 'finance');
    }

    public function saveFinanceAccount(): void
    {
        $context=$this->context('finance.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) { $this->redirect('/finance'); }
        $name=trim((string)($_POST['name']??'')); $code=trim((string)($_POST['code']??''));
        $type=(string)($_POST['account_type']??''); $opening=(string)($_POST['opening_balance']??'0');
        if ($name==='' || mb_strlen($name)>150 || !in_array($type,['asset','liability','equity','income','expense'],true) || !is_numeric($opening) || (float)$opening<0 || (float)$opening>999999999999) { $_SESSION['finance_error']='Enter a valid account name, type and opening balance.'; $this->redirect('/finance'); }
        try {
            $q=$this->db->prepare('INSERT INTO accounts (business_id,name,account_type,code,opening_balance) VALUES (:business_id,:name,:type,:code,:opening)');
            $q->execute(['business_id'=>(int)$context['business']['id'],'name'=>$name,'type'=>$type,'code'=>$code!==''?$code:null,'opening'=>(float)$opening]);
            $_SESSION['finance_success']='Account created.';
        } catch (Throwable $e) { $_SESSION['finance_error']='Could not create this account. Check that the account code is unique.'; }
        $this->redirect('/finance');
    }

    public function createExpense(): void
    {
        $context=$this->context('finance.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) { $this->redirect('/finance'); }
        $businessId=(int)$context['business']['id']; $category=trim((string)($_POST['category']??'')); $payee=trim((string)($_POST['payee']??''));
        $amount=(string)($_POST['amount']??''); $date=(string)($_POST['expense_date']??'');
        $accountId=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT); $method=trim((string)($_POST['payment_method']??''));
        if ($category==='' || mb_strlen($category)>100 || mb_strlen($payee)>150 || !is_numeric($amount) || (float)$amount<=0 || (float)$amount>999999999999 || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || strtotime($date)===false || !in_array($method,['cash','bank_transfer','mobile_banking','card','other'],true)) { $_SESSION['finance_error']='Enter a valid expense date, category, payee, amount and payment method.'; $this->redirect('/finance'); }
        if ($accountId!==false && $accountId!==null) { $check=$this->db->prepare('SELECT 1 FROM accounts WHERE id=:id AND business_id=:business_id'); $check->execute(['id'=>$accountId,'business_id'=>$businessId]); if (!$check->fetchColumn()) { $_SESSION['finance_error']='Select an account from this business.'; $this->redirect('/finance'); } }
        $q=$this->db->prepare('INSERT INTO expenses (business_id,account_id,category,payee,amount,expense_date,description,payment_method,created_by) VALUES (:business_id,:account_id,:category,:payee,:amount,:expense_date,:description,:payment_method,:created_by)');
        $q->execute(['business_id'=>$businessId,'account_id'=>$accountId?:null,'category'=>$category,'payee'=>$payee!==''?$payee:null,'amount'=>(float)$amount,'expense_date'=>$date,'description'=>trim((string)($_POST['description']??'')) ?: null,'payment_method'=>$method,'created_by'=>$context['user_id']]);
        $_SESSION['finance_success']='Expense recorded.';
        $this->redirect('/finance');
    }

    public function addAccountFunds(): void
    {
        $context=$this->context('finance.manage');
        if(!Csrf::valid($_POST['_csrf_token']??null))$this->redirect('/finance');
        $businessId=(int)$context['business']['id'];$accountId=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT);
        $amount=(string)($_POST['amount']??'');$date=(string)($_POST['transaction_date']??'');
        $reference=trim((string)($_POST['reference']??''));$notes=trim((string)($_POST['notes']??''));
        if($accountId===false||$accountId<1||!is_numeric($amount)||(float)$amount<=0||(float)$amount>999999999999||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||strtotime($date)===false||mb_strlen($reference)>150||mb_strlen($notes)>5000){$_SESSION['finance_error']='Enter a valid account deposit amount, date and reference.';$this->redirect('/finance');}
        $check=$this->db->prepare('SELECT id FROM accounts WHERE id=:id AND business_id=:business_id AND status="active"');$check->execute(['id'=>$accountId,'business_id'=>$businessId]);
        if(!$check->fetchColumn()){$_SESSION['finance_error']='Choose an active account belonging to this business.';$this->redirect('/finance');}
        $q=$this->db->prepare('INSERT INTO account_transactions (business_id,account_id,transaction_type,amount,transaction_date,reference,notes,created_by) VALUES (:business_id,:account_id,"deposit",:amount,:transaction_date,:reference,:notes,:created_by)');
        $q->execute(['business_id'=>$businessId,'account_id'=>$accountId,'amount'=>(float)$amount,'transaction_date'=>$date,'reference'=>$reference!==''?$reference:null,'notes'=>$notes!==''?$notes:null,'created_by'=>$context['user_id']]);
        $_SESSION['finance_success']='Funds added to the account.';$this->redirect('/finance');
    }
    public function reports(): void
    {
        $context = $this->context('reports.view');
        $businessId = (int) $context['business']['id'];
        $start=(string)($_GET['from']??date('Y-m-01')); $end=(string)($_GET['to']??date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start) || strtotime($start)===false) $start=date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end) || strtotime($end)===false) $end=date('Y-m-d');
        if ($start>$end) [$start,$end]=[$end,$start];
        $params=['business_id'=>$businessId,'from'=>$start,'to'=>$end];
        $summary=$this->db->prepare('SELECT COUNT(*) AS order_count, COALESCE(SUM(CASE WHEN order_status="delivered" THEN total ELSE 0 END),0) AS delivered_sales, COALESCE(SUM(CASE WHEN order_status NOT IN ("cancelled","returned") THEN paid_amount ELSE 0 END),0) AS collected, COALESCE(SUM(CASE WHEN order_status NOT IN ("cancelled","returned") THEN GREATEST(total-paid_amount,0) ELSE 0 END),0) AS receivable, SUM(order_status="pending") AS pending_count, SUM(order_status="cancelled") AS cancelled_count FROM orders WHERE business_id=:business_id AND deleted_at IS NULL AND DATE(created_at) BETWEEN :from AND :to');
        $summary->execute($params); $metrics=$summary->fetch() ?: [];
        $expenseQuery=$this->db->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE business_id=:business_id AND expense_date BETWEEN :from AND :to'); $expenseQuery->execute($params); $metrics['expenses']=(float)$expenseQuery->fetchColumn();
        $metrics['net_after_expenses']=(float)($metrics['delivered_sales']??0)-$metrics['expenses'];
        $channelQuery=$this->db->prepare('SELECT COALESCE(sc.name,"Unassigned") AS channel, COUNT(*) AS order_count, COALESCE(SUM(CASE WHEN o.order_status="delivered" THEN o.total ELSE 0 END),0) AS delivered_sales, COALESCE(SUM(o.paid_amount),0) AS collected FROM orders o LEFT JOIN sales_channels sc ON sc.id=o.channel_id AND sc.business_id=o.business_id WHERE o.business_id=:business_id AND o.deleted_at IS NULL AND DATE(o.created_at) BETWEEN :from AND :to GROUP BY sc.name ORDER BY order_count DESC LIMIT 20');
        $channelQuery->execute($params);
        $expenseCategories=$this->db->prepare('SELECT category,COUNT(*) AS expense_count,SUM(amount) AS total FROM expenses WHERE business_id=:business_id AND expense_date BETWEEN :from AND :to GROUP BY category ORDER BY total DESC LIMIT 20'); $expenseCategories->execute($params);
        $topProducts=$this->db->prepare('SELECT oi.product_name,SUM(oi.quantity) AS units_sold,SUM(oi.line_total) AS sales FROM order_items oi INNER JOIN orders o ON o.id=oi.order_id AND o.business_id=oi.business_id WHERE oi.business_id=:business_id AND o.deleted_at IS NULL AND o.order_status="delivered" AND DATE(o.created_at) BETWEEN :from AND :to GROUP BY oi.product_name ORDER BY sales DESC LIMIT 10'); $topProducts->execute($params);
        $channelRows=$channelQuery->fetchAll(); $expenseRows=$expenseCategories->fetchAll(); $productRows=$topProducts->fetchAll();
        if (($_GET['export'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="business-report-'.$start.'-'.$end.'.csv"');
            $out=fopen('php://output','wb'); fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['Business report',$context['business']['name'],'Period',$start.' to '.$end]);
            fputcsv($out,['Metric','Value']);
            foreach(['Orders'=>$metrics['order_count']??0,'Delivered sales'=>$metrics['delivered_sales']??0,'Collected'=>$metrics['collected']??0,'Receivable'=>$metrics['receivable']??0,'Expenses'=>$metrics['expenses']??0,'Net after expenses (excludes stock cost)'=>$metrics['net_after_expenses']??0,'Pending orders'=>$metrics['pending_count']??0,'Cancelled orders'=>$metrics['cancelled_count']??0] as $label=>$value) fputcsv($out,[$label,$value]);
            fputcsv($out,[]); fputcsv($out,['Sales by channel']); fputcsv($out,['Channel','Orders','Delivered sales','Collected']);
            foreach($channelRows as $row) fputcsv($out,[$row['channel'],$row['order_count'],$row['delivered_sales'],$row['collected']]);
            fputcsv($out,[]); fputcsv($out,['Expenses by category']); fputcsv($out,['Category','Entries','Total']);
            foreach($expenseRows as $row) fputcsv($out,[$row['category'],$row['expense_count'],$row['total']]);
            fputcsv($out,[]); fputcsv($out,['Top products']); fputcsv($out,['Product','Units sold','Delivered sales']);
            foreach($productRows as $row) fputcsv($out,[$row['product_name'],$row['units_sold'],$row['sales']]);
            fclose($out); exit;
        }
        $this->renderPage('operations/reports', ['metrics'=>$metrics,'from'=>$start,'to'=>$end,'channelRows'=>$channelRows,'expenseCategories'=>$expenseRows,'topProducts'=>$productRows], 'reports');
    }
    public function shipments(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
        $from = (string) ($_GET['from'] ?? (new \DateTimeImmutable('first day of this month', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d'));
        $to = (string) ($_GET['to'] ?? $today);
        $validDate = static function (string $date): bool {
            $parts = explode('-', $date);
            return count($parts) === 3 && checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0));
        };
        if (!$validDate($from)) {
            $from = (new \DateTimeImmutable('first day of this month', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
        }
        if (!$validDate($to)) {
            $to = $today;
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $accountFilter = filter_var($_GET['courier'] ?? null, FILTER_VALIDATE_INT);
        $accountFilter = $accountFilter !== false && $accountFilter !== null && $accountFilter > 0 ? (int) $accountFilter : null;
        $search = trim((string) ($_GET['q'] ?? ''));
        $search = mb_substr($search, 0, 120, 'UTF-8');
        $filterParts = ['s.business_id=:business_id', 'DATE(DATE_ADD(COALESCE(s.booked_at,s.created_at), INTERVAL 6 HOUR)) BETWEEN :from_date AND :to_date'];
        $baseParams = ['business_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        if ($accountFilter !== null) {
            $filterParts[] = 's.courier_account_id=:courier_filter';
            $baseParams['courier_filter'] = $accountFilter;
        }
        $searchParts = $filterParts;
        $searchParams = $baseParams;
        if ($search !== '') {
            $searchParts[] = '(o.order_number LIKE :search_order OR o.customer_name LIKE :search_customer OR o.customer_phone LIKE :search_phone OR s.consignment_id LIKE :search_consignment)';
            foreach (['search_order', 'search_customer', 'search_phone', 'search_consignment'] as $param) {
                $searchParams[$param] = '%' . $search . '%';
            }
        }
        $where = implode(' AND ', $searchParts);

        $error = (string) ($_SESSION['shipment_error'] ?? '');
        $success = (string) ($_SESSION['shipment_success'] ?? '');
        unset($_SESSION['shipment_error'], $_SESSION['shipment_success']);
        $accountsQuery = $this->db->prepare(
            'SELECT ca.id,ca.name,ca.enabled,cp.name AS provider_name
             FROM courier_accounts ca INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ca.business_id=:business_id AND ca.deleted_at IS NULL ORDER BY cp.name,ca.name'
        );
        $accountsQuery->execute(['business_id' => $businessId]);
        $courierAccounts = $accountsQuery->fetchAll();

        $totalQuery = $this->db->prepare(
            'SELECT COUNT(*) AS parcel_count,COALESCE(SUM(o.total),0) AS parcel_amount,
                    COALESCE(SUM(s.cod_amount),0) AS cod_amount,COALESCE(SUM(s.courier_charge),0) AS courier_charges,
                    SUM(CASE WHEN s.courier_charge IS NULL THEN 1 ELSE 0 END) AS charges_pending,
                    COALESCE(SUM(s.delivery_charge),0) AS customer_delivery_charges
             FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id
             WHERE ' . $where
        );
        $totalQuery->execute($searchParams);
        $metrics = $totalQuery->fetch(PDO::FETCH_ASSOC) ?: [];

        $courierTotals = $this->db->prepare(
            'SELECT s.courier_account_id,COALESCE(cp.name,"Unknown courier") AS provider_name,
                    COALESCE(ca.name,"Account removed") AS account_name,COUNT(*) AS parcel_count,
                    COALESCE(SUM(o.total),0) AS parcel_amount,COALESCE(SUM(s.cod_amount),0) AS cod_amount,
                    COALESCE(SUM(s.courier_charge),0) AS courier_charges
             FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id
             LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
             LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ' . $where . '
             GROUP BY s.courier_account_id,cp.name,ca.name ORDER BY parcel_count DESC,provider_name,account_name'
        );
        $courierTotals->execute($searchParams);
        $dailyTotals = $this->db->prepare(
            'SELECT DATE(DATE_ADD(COALESCE(s.booked_at,s.created_at), INTERVAL 6 HOUR)) AS parcel_date,COUNT(*) AS parcel_count,
                    COALESCE(SUM(o.total),0) AS parcel_amount,COALESCE(SUM(s.cod_amount),0) AS cod_amount,
                    COALESCE(SUM(s.courier_charge),0) AS courier_charges
             FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id
             WHERE ' . $where . ' GROUP BY DATE(DATE_ADD(COALESCE(s.booked_at,s.created_at), INTERVAL 6 HOUR)) ORDER BY parcel_date DESC'
        );
        $dailyTotals->execute($searchParams);

        $count = $this->db->prepare(
            'SELECT COUNT(*) FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id WHERE ' . $where
        );
        $count->execute($searchParams);
        $pagination = $this->pagination((int) $count->fetchColumn());
        $shipmentQuery = $this->db->prepare(
            'SELECT s.id,s.order_id,s.courier_account_id,s.consignment_id,s.tracking_url,s.status,s.cod_amount,
                    s.delivery_charge,s.courier_charge,s.delivery_zone,s.parcel_weight_kg,s.booked_at,s.created_at,s.updated_at,
                    o.order_number,o.customer_name,o.customer_phone,o.shipping_address,o.total,
                    ca.name AS account_name,cp.name AS provider_name,cp.code AS provider_code,
                    (SELECT te.description FROM tracking_events te WHERE te.shipment_id=s.id ORDER BY te.occurred_at DESC,te.id DESC LIMIT 1) AS latest_tracking_note
             FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id
             LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
             LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ' . $where . ' ORDER BY COALESCE(s.booked_at,s.created_at) DESC,s.id DESC
             LIMIT ' . (int) $pagination['perPage'] . ' OFFSET ' . (int) $pagination['offset']
        );
        $shipmentQuery->execute($searchParams);
        $shipments = $shipmentQuery->fetchAll(PDO::FETCH_ASSOC);
        $trackingEventsByShipment = [];
        if ($shipments) {
            $eventParams = [];
            $eventKeys = [];
            foreach ($shipments as $index => $shipment) {
                $key = 'shipment_' . $index;
                $eventKeys[] = ':' . $key;
                $eventParams[$key] = (int) $shipment['id'];
            }
            $eventQuery = $this->db->prepare(
                'SELECT shipment_id,status,description,occurred_at FROM tracking_events
                 WHERE shipment_id IN (' . implode(',', $eventKeys) . ') ORDER BY occurred_at DESC,id DESC'
            );
            $eventQuery->execute($eventParams);
            foreach ($eventQuery->fetchAll(PDO::FETCH_ASSOC) as $event) {
                $trackingEventsByShipment[(int) $event['shipment_id']][] = $event;
            }
        }

        $this->renderPage('operations/shipments', [
            'error' => $error,
            'success' => $success,
            'from' => $from,
            'to' => $to,
            'courierFilter' => $accountFilter,
            'search' => $search,
            'courierAccounts' => $courierAccounts,
            'metrics' => $metrics,
            'courierTotals' => $courierTotals->fetchAll(PDO::FETCH_ASSOC),
            'dailyTotals' => $dailyTotals->fetchAll(PDO::FETCH_ASSOC),
            'shipments' => $shipments,
            'trackingEventsByShipment' => $trackingEventsByShipment,
            'pagination' => $pagination,
            'paginationPath' => '/shipments',
        ], 'shipments');
    }

    public function courierTracking(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        $today = (new \DateTimeImmutable('today', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
        $from = (string) ($_GET['from'] ?? (new \DateTimeImmutable('first day of this month', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d'));
        $to = (string) ($_GET['to'] ?? $today);
        $validDate = static function (string $date): bool {
            $parts = explode('-', $date);
            return count($parts) === 3 && checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0));
        };
        if (!$validDate($from)) $from = (new \DateTimeImmutable('first day of this month', new \DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
        if (!$validDate($to)) $to = $today;
        if ($from > $to) [$from, $to] = [$to, $from];

        $tab = (string) ($_GET['tab'] ?? 'processing');
        $tabLabels = ['processing' => 'Processing', 'delivered' => 'Delivered', 'returned' => 'Returned', 'hold' => 'Hold'];
        if (!isset($tabLabels[$tab])) $tab = 'processing';
        $courierId = filter_var($_GET['courier'] ?? null, FILTER_VALIDATE_INT, ['options' => ['default' => 0, 'min_range' => 0]]);
        $productId = filter_var($_GET['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['default' => 0, 'min_range' => 0]]);
        $search = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 120, 'UTF-8');

        $whereParts = ['s.business_id=:business_id', 'DATE(DATE_ADD(COALESCE(s.booked_at,s.created_at),INTERVAL 6 HOUR)) BETWEEN :from_date AND :to_date'];
        $params = ['business_id' => $businessId, 'from_date' => $from, 'to_date' => $to];
        if ($courierId > 0) {
            $whereParts[] = 's.courier_account_id=:courier_id';
            $params['courier_id'] = $courierId;
        }
        if ($productId > 0) {
            $whereParts[] = 'EXISTS (SELECT 1 FROM order_items pi LEFT JOIN product_variants pv ON pv.id=pi.variant_id AND pv.business_id=pi.business_id WHERE pi.business_id=s.business_id AND pi.order_id=s.order_id AND (pv.product_id=:product_variant OR (pi.variant_id IS NULL AND pi.product_name=(SELECT pz.name FROM products pz WHERE pz.id=:product_name AND pz.business_id=s.business_id))))';
            $params['product_variant'] = $productId;
            $params['product_name'] = $productId;
        }
        if ($search !== '') {
            $whereParts[] = '(o.order_number LIKE :q_order OR o.customer_name LIKE :q_customer OR o.customer_phone LIKE :q_phone OR s.consignment_id LIKE :q_tracking OR EXISTS (SELECT 1 FROM order_items qi WHERE qi.business_id=s.business_id AND qi.order_id=s.order_id AND (qi.product_name LIKE :q_product OR qi.sku LIKE :q_sku)))';
            foreach (['q_order','q_customer','q_phone','q_tracking','q_product','q_sku'] as $key) $params[$key] = '%' . $search . '%';
        }
        $baseWhere = implode(' AND ', $whereParts);
        $statuses = [
            'processing' => 'LOWER(s.status) NOT IN ("delivered","partial_delivered","returned","cancelled_return_received") AND LOWER(s.status) NOT LIKE "%hold%" AND LOWER(s.status)<>"held"',
            'delivered' => 'LOWER(s.status) IN ("delivered","partial_delivered")',
            'returned' => 'LOWER(s.status) IN ("returned","cancelled_return_received")',
            'hold' => '(LOWER(s.status) LIKE "%hold%" OR LOWER(s.status)="held")',
        ];
        $tabCountsQuery = $this->db->prepare('SELECT COALESCE(SUM(' . $statuses['processing'] . '),0) AS processing,COALESCE(SUM(' . $statuses['delivered'] . '),0) AS delivered,COALESCE(SUM(' . $statuses['returned'] . '),0) AS returned,COALESCE(SUM(' . $statuses['hold'] . '),0) AS hold FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id WHERE ' . $baseWhere);
        $tabCountsQuery->execute($params);
        $tabCounts = $tabCountsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $where = $baseWhere . ' AND (' . $statuses[$tab] . ')';

        $courierOptionsQuery = $this->db->prepare('SELECT ca.id,ca.name,cp.name AS provider_name FROM courier_accounts ca JOIN courier_providers cp ON cp.id=ca.provider_id WHERE ca.business_id=:business_id AND ca.deleted_at IS NULL ORDER BY cp.name,ca.name');
        $courierOptionsQuery->execute(['business_id' => $businessId]);
        $courierOptions = $courierOptionsQuery->fetchAll(PDO::FETCH_ASSOC);
        $productOptionsQuery = $this->db->prepare('SELECT p.id,p.name,p.code FROM products p WHERE p.business_id=:business_id AND p.deleted_at IS NULL AND EXISTS (SELECT 1 FROM shipments sx JOIN order_items si ON si.business_id=sx.business_id AND si.order_id=sx.order_id LEFT JOIN product_variants sv ON sv.id=si.variant_id AND sv.business_id=si.business_id WHERE sx.business_id=p.business_id AND (sv.product_id=p.id OR (si.variant_id IS NULL AND si.product_name=p.name))) ORDER BY p.name');
        $productOptionsQuery->execute(['business_id' => $businessId]);
        $productOptions = $productOptionsQuery->fetchAll(PDO::FETCH_ASSOC);

        $tabLabels = $tabLabels + ['cancelled' => 'Cancelled / issue'];
        $statusCounts = $tabCounts;
        $statusCounts['cancelled'] = 0;
        // Failed, lost, cancelled and exchange parcels remain visible in their own tab.
        $issueQuery = $this->db->prepare('SELECT COUNT(*) FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id WHERE ' . $baseWhere . ' AND LOWER(s.status) IN ("cancelled","failed","lost","exchange")');
        $issueQuery->execute($params);
        $statusCounts['cancelled'] = (int) $issueQuery->fetchColumn();
        $statuses['cancelled'] = 'LOWER(s.status) IN ("cancelled","failed","lost","exchange")';
        if ($tab === 'cancelled') $where = $baseWhere . ' AND (' . $statuses['cancelled'] . ')';

        $countQuery = $this->db->prepare('SELECT COUNT(*) FROM shipments s INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id WHERE ' . $where);
        $countQuery->execute($params);
        $pagination = $this->pagination((int) $countQuery->fetchColumn());
        $listQuery = $this->db->prepare('SELECT s.id,s.order_id,s.courier_account_id,s.consignment_id,s.tracking_url,s.status,s.cod_amount,s.delivery_charge,s.courier_charge,s.booked_at,s.created_at,s.updated_at,o.order_number,o.customer_name,o.customer_phone,o.shipping_address,o.total,ca.name AS account_name,cp.name AS provider_name,cp.code AS provider_code,(SELECT GROUP_CONCAT(CONCAT(oi.product_name,IF(oi.variant_description IS NULL OR oi.variant_description="","",CONCAT(" (",oi.variant_description,")"))," x ",FORMAT(oi.quantity,0)) ORDER BY oi.id SEPARATOR ", ") FROM order_items oi WHERE oi.business_id=s.business_id AND oi.order_id=s.order_id) AS product_summary FROM shipments s JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id LEFT JOIN courier_providers cp ON cp.id=ca.provider_id WHERE ' . $where . ' ORDER BY COALESCE(s.booked_at,s.created_at) DESC,s.id DESC LIMIT ' . (int) $pagination['perPage'] . ' OFFSET ' . (int) $pagination['offset']);
        $listQuery->execute($params);
        $parcels = $listQuery->fetchAll(PDO::FETCH_ASSOC);
        $eventsByShipment = [];
        if ($parcels) {
            $eventParams = [];
            $eventSlots = [];
            foreach ($parcels as $index => $parcel) { $key = 'parcel_' . $index; $eventSlots[] = ':' . $key; $eventParams[$key] = (int) $parcel['id']; }
            $eventQuery = $this->db->prepare('SELECT shipment_id,status,description,occurred_at FROM tracking_events WHERE shipment_id IN (' . implode(',', $eventSlots) . ') ORDER BY occurred_at DESC,id DESC');
            $eventQuery->execute($eventParams);
            foreach ($eventQuery->fetchAll(PDO::FETCH_ASSOC) as $event) $eventsByShipment[(int) $event['shipment_id']][] = $event;
        }
        $flashError = (string) ($_SESSION['shipment_error'] ?? '');
        $flashSuccess = (string) ($_SESSION['shipment_success'] ?? '');
        unset($_SESSION['shipment_error'], $_SESSION['shipment_success']);
        $this->renderPage('operations/courier-tracking', [
            'error' => $flashError, 'success' => $flashSuccess, 'business' => $context['business'],
            'from' => $from, 'to' => $to, 'tab' => $tab, 'tabLabels' => $tabLabels, 'tabCounts' => $statusCounts,
            'courierFilter' => $courierId, 'productFilter' => $productId, 'search' => $search,
            'courierOptions' => $courierOptions, 'productOptions' => $productOptions,
            'parcels' => $parcels, 'eventsByShipment' => $eventsByShipment,
            'pagination' => $pagination, 'paginationPath' => '/courier-tracking',
        ], 'courier-tracking');
    }

    public function couriers(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        $error = (string) ($_SESSION['courier_error'] ?? '');
        $success = (string) ($_SESSION['courier_success'] ?? '');
        unset($_SESSION['courier_error'], $_SESSION['courier_success']);
        $accounts = $this->db->prepare(
            'SELECT ca.*,cp.name AS provider_name,cp.code AS provider_code
             FROM courier_accounts ca INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ca.business_id=:business_id AND ca.deleted_at IS NULL ORDER BY ca.created_at DESC'
        );
        $accounts->execute(['business_id'=>$businessId]);
        $this->renderPage('operations/couriers', [
            'error'=>$error,
            'success'=>$success,
            'accounts'=>$accounts->fetchAll(),
        ], 'couriers');
    }

    public function saveCourierAccount(): void
    {
        $context = $this->context('couriers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/couriers'));
        }
        $apiKey = trim((string) ($_POST['api_key'] ?? ''));
        $apiSecret = trim((string) ($_POST['api_secret'] ?? ''));
        $webhookToken = trim((string) ($_POST['webhook_token'] ?? ''));
        if ($apiKey === '' || $apiSecret === '' || $webhookToken === '' || strlen($apiKey) > 500 || strlen($apiSecret) > 500 || strlen($webhookToken) > 500 || strpbrk($webhookToken, "\r\n") !== false) {
            $_SESSION['courier_error'] = 'Enter the Steadfast API key, secret, and webhook authentication token.';
            Response::redirect(Url::to('/couriers'));
        }
        try {
            $this->storeCourierAccount(
                (int) $context['business']['id'],
                'steadfast',
                'Steadfast',
                'https://portal.packzy.com/api/v1',
                ['api_key' => $apiKey, 'api_secret' => $apiSecret, 'webhook_token' => $webhookToken]
            );
        } catch (Throwable $error) {
            $_SESSION['courier_error'] = $error->getMessage();
            Response::redirect(Url::to('/couriers'));
        }
        $_SESSION['courier_success'] = 'Steadfast credentials saved securely.';
        Response::redirect(Url::to('/couriers'));
    }

    public function savePathaoCourierAccount(): void
    {
        $context = $this->context('couriers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/couriers'));
        }

        $credentials = [
            'client_id' => trim((string) ($_POST['client_id'] ?? '')),
            'client_secret' => trim((string) ($_POST['client_secret'] ?? '')),
            'username' => trim((string) ($_POST['username'] ?? '')),
            'password' => (string) ($_POST['password'] ?? ''),
            'store_id' => trim((string) ($_POST['store_id'] ?? '')),
        ];
        $storeId = filter_var($credentials['store_id'], FILTER_VALIDATE_INT);
        if (
            $credentials['client_id'] === '' || $credentials['client_secret'] === ''
            || $credentials['username'] === '' || $credentials['password'] === ''
            || $storeId === false || $storeId < 1
            || strlen($credentials['client_id']) > 500 || strlen($credentials['client_secret']) > 500
            || strlen($credentials['username']) > 255 || strlen($credentials['password']) > 1000
        ) {
            $_SESSION['courier_error'] = 'Enter Pathao client credentials, login details, and a valid store ID.';
            Response::redirect(Url::to('/couriers'));
        }

        try {
            $this->storeCourierAccount(
                (int) $context['business']['id'],
                'pathao',
                'Pathao',
                'https://api-hermes.pathao.com/aladdin/api/v1',
                $credentials
            );
        } catch (Throwable $error) {
            $_SESSION['courier_error'] = $error->getMessage();
            Response::redirect(Url::to('/couriers'));
        }

        $_SESSION['courier_success'] = 'Pathao credentials saved securely.';
        Response::redirect(Url::to('/couriers'));
    }

    public function toggleCourierAccount(): void
    {
        $context = $this->context('couriers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/couriers'));
        }
        $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
        if ($accountId === false) {
            Response::redirect(Url::to('/couriers'));
        }
        $update = $this->db->prepare(
            'UPDATE courier_accounts SET enabled=IF(enabled=1,0,1)
             WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
        );
        $update->execute(['id'=>$accountId,'business_id'=>(int)$context['business']['id']]);
        Response::redirect(Url::to('/couriers'));
    }

    public function updateCourierAccountCredentials(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['courier_error'] = 'Your session expired. Please try again.';
            Response::redirect(Url::to('/couriers'));
        }
        $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
        if ($accountId === false || $accountId < 1) {
            $_SESSION['courier_error'] = 'Choose a valid courier account.';
            Response::redirect(Url::to('/couriers'));
        }
        $query = $this->db->prepare(
            'SELECT ca.id,ca.credentials_json,cp.code AS provider_code
             FROM courier_accounts ca INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE ca.id=:id AND ca.business_id=:business_id AND ca.deleted_at IS NULL LIMIT 1'
        );
        $query->execute(['id' => $accountId, 'business_id' => $businessId]);
        $account = $query->fetch(PDO::FETCH_ASSOC);
        if (!$account) {
            $_SESSION['courier_error'] = 'Courier account not found.';
            Response::redirect(Url::to('/couriers'));
        }

        $current = CredentialVault::decrypt((string) ($account['credentials_json'] ?? ''));
        $fields = $account['provider_code'] === 'steadfast'
            ? ['api_key', 'api_secret', 'webhook_token']
            : ($account['provider_code'] === 'pathao'
                ? ['client_id', 'client_secret', 'username', 'password', 'store_id']
                : []);
        if ($fields === []) {
            $_SESSION['courier_error'] = 'This courier provider cannot be edited here.';
            Response::redirect(Url::to('/couriers'));
        }
        $updated = [];
        foreach ($fields as $field) {
            $value = (string) ($_POST[$field] ?? '');
            if ($field !== 'password') $value = trim($value);
            if ($value === '') continue;
            $maxLength = $field === 'password' ? 1000 : ($field === 'username' ? 255 : 500);
            if (strlen($value) > $maxLength || ($field === 'webhook_token' && strpbrk($value, "\r\n") !== false)) {
                $_SESSION['courier_error'] = 'One or more credential fields are invalid or too long.';
                Response::redirect(Url::to('/couriers'));
            }
            $updated[$field] = $value;
        }
        if ($updated === []) {
            $_SESSION['courier_error'] = 'Enter at least one new credential. Leave other fields blank to keep their current values.';
            Response::redirect(Url::to('/couriers'));
        }
        $credentials = array_merge($current, $updated);
        if ($account['provider_code'] === 'pathao') {
            $storeId = filter_var($credentials['store_id'] ?? null, FILTER_VALIDATE_INT);
            if ($storeId === false || $storeId < 1) {
                $_SESSION['courier_error'] = 'Pathao store ID must be a positive number.';
                Response::redirect(Url::to('/couriers'));
            }
            $credentials['store_id'] = (string) $storeId;
            foreach (['client_id', 'client_secret', 'username', 'password'] as $field) {
                if (trim((string) ($credentials[$field] ?? '')) === '') {
                    $_SESSION['courier_error'] = 'Reconnect Pathao with all required credentials.';
                    Response::redirect(Url::to('/couriers'));
                }
            }
        } else {
            foreach (['api_key', 'api_secret', 'webhook_token'] as $field) {
                if (trim((string) ($credentials[$field] ?? '')) === '') {
                    $_SESSION['courier_error'] = 'Reconnect Steadfast with its API key, secret, and webhook token.';
                    Response::redirect(Url::to('/couriers'));
                }
            }
        }
        $save = $this->db->prepare('UPDATE courier_accounts SET credentials_json=:credentials WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL');
        $save->execute([
            'credentials' => CredentialVault::encrypt($credentials),
            'id' => $accountId,
            'business_id' => $businessId,
        ]);
        $_SESSION['courier_success'] = 'Courier credentials updated securely. Existing values were kept for blank fields.';
        Response::redirect(Url::to('/couriers'));
    }

    public function deleteCourierAccount(): void
    {
        $context = $this->context('couriers.manage');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['courier_error'] = 'Your session expired. Please try again.';
            Response::redirect(Url::to('/couriers'));
        }
        $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT);
        if ($accountId === false || $accountId < 1) {
            $_SESSION['courier_error'] = 'Choose a valid courier account.';
            Response::redirect(Url::to('/couriers'));
        }
        $delete = $this->db->prepare(
            'UPDATE courier_accounts SET enabled=0,credentials_json=NULL,deleted_at=UTC_TIMESTAMP()
             WHERE id=:id AND business_id=:business_id AND deleted_at IS NULL'
        );
        $delete->execute(['id' => $accountId, 'business_id' => (int) $context['business']['id']]);
        $_SESSION['courier_success'] = $delete->rowCount() ? 'Courier account removed. Shipment and reconciliation history has been preserved.' : 'Courier account not found.';
        Response::redirect(Url::to('/couriers'));
    }

    public function createShipment(): void
    {
        $context = $this->context('couriers.manage');
        $returnTo = (string) ($_POST['return_to'] ?? '');
        $redirectPath = match ($returnTo) {
            'orders' => '/orders',
            'fulfillment' => '/fulfillment',
            'shipments' => '/shipments',
            default => '/couriers',
        };
        $returnToOrderFlow = in_array($returnTo, ['orders', 'fulfillment'], true);
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to($redirectPath));
        }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $accountId = filter_var($_POST['courier_account_id'] ?? null, FILTER_VALIDATE_INT);
        $deliveryZone = (string) ($_POST['delivery_zone'] ?? 'outside_dhaka');
        $parcelWeightInput = trim((string) ($_POST['pathao_item_weight'] ?? '0.5'));
        if ($orderId === false || $accountId === false || !in_array($deliveryZone,['inside_dhaka','outside_dhaka','remote'],true)
            || !is_numeric($parcelWeightInput) || (float)$parcelWeightInput < 0.1 || (float)$parcelWeightInput > 1000) {
            Response::redirect(Url::to($redirectPath));
        }
        try {
            $booking = (new \App\Services\CourierDispatchService($this->db))->dispatch(
                (int) $context['business']['id'], (int) $orderId, (int) $accountId,
                $deliveryZone, $parcelWeightInput, (int) $context['user_id']
            );
            $message = 'Parcel booked with ' . $booking['provider_name'] . '. Consignment ID: ' . $booking['consignment_id'];
            $_SESSION[$returnToOrderFlow ? 'order_success' : ($returnTo === 'shipments' ? 'shipment_success' : 'courier_success')] = $message;
        } catch (\PDOException $error) {
            throw $error;
        } catch (\RuntimeException $error) {
            $_SESSION[$returnToOrderFlow ? 'order_error' : ($returnTo === 'shipments' ? 'shipment_error' : 'courier_error')] = $error->getMessage();
        }
        Response::redirect(Url::to($redirectPath));
    }

    public function syncShipmentStatus(): void
    {
        $context = $this->context('couriers.manage');
        $businessId = (int) $context['business']['id'];
        $returnPath = (($_POST['return_to'] ?? '') === 'courier-tracking') ? '/courier-tracking' : '/shipments';
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION['shipment_error'] = 'Your session expired. Please try syncing again.';
            Response::redirect(Url::to($returnPath));
        }
        $shipmentId = filter_var($_POST['shipment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($shipmentId === false || $shipmentId < 1) {
            $_SESSION['shipment_error'] = 'Choose a valid shipment to sync.';
            Response::redirect(Url::to($returnPath));
        }

        try {
            $shipmentQuery = $this->db->prepare(
                'SELECT s.id,s.order_id,s.consignment_id,s.status,s.updated_at,o.order_number,
                        ca.credentials_json,cp.code AS provider_code
                 FROM shipments s
                 INNER JOIN orders o ON o.id=s.order_id AND o.business_id=s.business_id
                 LEFT JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
                 LEFT JOIN courier_providers cp ON cp.id=ca.provider_id
                 WHERE s.id=:id AND s.business_id=:business_id'
            );
            $shipmentQuery->execute(['id' => $shipmentId, 'business_id' => $businessId]);
            $shipment = $shipmentQuery->fetch();
            if (!$shipment || $shipment['provider_code'] !== 'steadfast') {
                throw new \RuntimeException('Manual courier status sync is currently available for Steadfast shipments.');
            }

            $credentials = CredentialVault::decrypt($shipment['credentials_json']);
            $client = new SteadfastCourierClient();
            $consignmentId = trim((string) ($shipment['consignment_id'] ?? ''));
            $result = $consignmentId !== ''
                ? $client->getStatusByConsignmentId($credentials, $consignmentId)
                : $client->getStatusByInvoice($credentials, (string) $shipment['order_number']);
            $status = $result['delivery_status'];
            $payload = ['delivery' => $result['payload']];
            $courierCharge = $result['delivery_charge'] ?? null;
            if (in_array($status, ['partial_delivered', 'cancelled'], true) && $consignmentId !== '') {
                $return = $client->getStatusWithReturnByConsignmentId($credentials, $consignmentId);
                $status = $return['return_status'];
                $courierCharge = $return['delivery_charge'] ?? $courierCharge;
                $payload['return'] = $return['payload'];
            }
            $payloadJson = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            $this->db->beginTransaction();
            $lockedShipment = $this->db->prepare(
                'SELECT id,order_id,consignment_id,status,updated_at FROM shipments
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $lockedShipment->execute(['id' => $shipmentId, 'business_id' => $businessId]);
            $lockedShipmentRow = $lockedShipment->fetch();
            if (
                !$lockedShipmentRow || (int) $lockedShipmentRow['order_id'] !== (int) $shipment['order_id']
                || (string) ($lockedShipmentRow['consignment_id'] ?? '') !== $consignmentId
                || (string) $lockedShipmentRow['status'] !== (string) $shipment['status']
                || (string) $lockedShipmentRow['updated_at'] !== (string) $shipment['updated_at']
            ) {
                throw new \RuntimeException('The shipment changed while its status was being fetched. Please sync again.');
            }
            $orderQuery = $this->db->prepare(
                'SELECT order_status FROM orders WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $orderQuery->execute(['id' => $shipment['order_id'], 'business_id' => $businessId]);
            $oldOrderStatus = $orderQuery->fetchColumn();
            if ($oldOrderStatus === false) {
                throw new \RuntimeException('The order linked to this shipment no longer exists.');
            }

            $this->db->prepare(
                'UPDATE shipments SET status=:status,provider_payload=:payload,manual_status_override=0,
                 courier_charge=COALESCE(:courier_charge,courier_charge),
                 delivered_at=CASE WHEN :delivered_status="delivered" THEN COALESCE(delivered_at,UTC_TIMESTAMP()) ELSE delivered_at END,
                 updated_at=UTC_TIMESTAMP()
                 WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $status,
                'payload' => $payloadJson,
                'courier_charge' => $courierCharge,
                'delivered_status' => $status,
                'id' => $shipmentId,
                'business_id' => $businessId,
            ]);
            $this->db->prepare(
                'INSERT INTO tracking_events (shipment_id,status,description,occurred_at,payload_json)
                 VALUES (:shipment_id,:status,:description,UTC_TIMESTAMP(),:payload)'
            )->execute([
                'shipment_id' => $shipmentId,
                'status' => $status,
                'description' => 'Status synced manually from Steadfast',
                'payload' => $payloadJson,
            ]);

            $syncedOrderStatus = match ($status) {
                'delivered' => 'delivered',
                'cancelled_return_received' => 'returned',
                default => null,
            };
            if ($syncedOrderStatus !== null && $oldOrderStatus !== $syncedOrderStatus) {
                $reservations = $this->db->prepare(
                    'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                     WHERE business_id=:business_id AND reference_type="order"
                       AND reference_id=:order_id AND status="reserved" ORDER BY variant_id,id FOR UPDATE'
                );
                $reservations->execute(['business_id' => $businessId, 'order_id' => $shipment['order_id']]);
                foreach ($reservations->fetchAll() as $reservation) {
                    $stock = $this->db->prepare(
                        'SELECT id,quantity,reserved_quantity FROM stock_levels
                         WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id
                         FOR UPDATE'
                    );
                    $stock->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                    ]);
                    $level = $stock->fetch();
                    if (!$level) {
                        throw new \RuntimeException('Reserved stock level missing for this shipment.');
                    }
                    $isDelivered = $syncedOrderStatus === 'delivered';
                    $quantity = $isDelivered
                        ? max(0, (float) $level['quantity'] - (float) $reservation['quantity'])
                        : (float) $level['quantity'];
                    $reserved = max(0, (float) $level['reserved_quantity'] - (float) $reservation['quantity']);
                    $this->db->prepare(
                        'UPDATE stock_levels SET quantity=:quantity,reserved_quantity=:reserved
                         WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'quantity' => $quantity,
                        'reserved' => $reserved,
                        'id' => $level['id'],
                        'business_id' => $businessId,
                    ]);
                    $this->db->prepare(
                        'UPDATE stock_reservations SET status=:status WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'status' => $isDelivered ? 'consumed' : 'released',
                        'id' => $reservation['id'],
                        'business_id' => $businessId,
                    ]);
                    $this->db->prepare(
                        'INSERT INTO stock_movements
                         (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
                          reference_type,reference_id,notes,created_by)
                         VALUES (:business_id,:warehouse_id,:variant_id,:movement_type,:delta,:balance,
                                 "order",:order_id,:notes,:created_by)'
                    )->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                        'movement_type' => $isDelivered ? 'sold' : 'released',
                        'delta' => $isDelivered ? -(float) $reservation['quantity'] : (float) $reservation['quantity'],
                        'balance' => $quantity - $reserved,
                        'order_id' => $shipment['order_id'],
                        'notes' => $isDelivered ? 'Delivered order stock deduction' : 'Returned order reservation released',
                        'created_by' => $context['user_id'],
                    ]);
                }
                $fulfillmentStatus = $syncedOrderStatus === 'returned' ? 'returned' : 'delivered';
                $this->db->prepare(
                    'UPDATE orders SET order_status=:status,fulfillment_status=:fulfillment
                     WHERE id=:id AND business_id=:business_id'
                )->execute([
                    'status' => $syncedOrderStatus,
                    'fulfillment' => $fulfillmentStatus,
                    'id' => $shipment['order_id'],
                    'business_id' => $businessId,
                ]);
                $this->db->prepare(
                    'INSERT INTO order_status_histories
                     (business_id,order_id,from_status,to_status,notes,created_by)
                     VALUES (:business_id,:order_id,:from_status,:to_status,"Synced manually from Steadfast",:created_by)'
                )->execute([
                    'business_id' => $businessId,
                    'order_id' => $shipment['order_id'],
                    'from_status' => $oldOrderStatus,
                    'to_status' => $syncedOrderStatus,
                    'created_by' => $context['user_id'],
                ]);
            }
            $this->db->commit();
            $_SESSION['shipment_success'] = 'Courier status synced: ' . ucwords(str_replace('_', ' ', $status)) . '.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['shipment_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to($returnPath));
    }

    public function steadfastWebhook(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $rawBody = file_get_contents('php://input');
        $signature = strtolower(trim((string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '')));
        $authorization = trim((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        $bearerToken = preg_match('/\ABearer\s+(.+)\z/i', $authorization, $authorizationMatch) === 1
            ? trim($authorizationMatch[1])
            : '';
        $event = is_string($rawBody) ? json_decode($rawBody, true) : null;
        if (!is_array($event) || strlen((string) $rawBody) > 1048576 || !preg_match('/\A[a-f0-9]{64}\z/', $signature) || $bearerToken === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid webhook request.']);
            return;
        }
        $consignmentId = trim((string) ($event['consignment_id'] ?? ''));
        $notificationType = trim((string) ($event['notification_type'] ?? ''));
        $idempotencyKey = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
        if ($consignmentId === '' || strlen($consignmentId) > 150 || strlen($idempotencyKey) > 150 || $idempotencyKey === '') {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Missing consignment or idempotency key.']);
            return;
        }
        $lookup = $this->db->prepare(
            'SELECT s.id AS shipment_id,s.business_id,s.status AS current_status,ca.id AS courier_account_id,ca.credentials_json
             FROM shipments s INNER JOIN courier_accounts ca ON ca.id=s.courier_account_id AND ca.business_id=s.business_id
             INNER JOIN courier_providers cp ON cp.id=ca.provider_id
             WHERE cp.code="steadfast" AND s.consignment_id=:consignment_id LIMIT 2'
        );
        $lookup->execute(['consignment_id' => $consignmentId]);
        $matches = $lookup->fetchAll(PDO::FETCH_ASSOC);
        $verified = null;
        foreach ($matches as $candidate) {
            $credentials = CredentialVault::decrypt((string) $candidate['credentials_json']);
            $token = trim((string) ($credentials['webhook_token'] ?? ''));
            if ($token !== '' && hash_equals($token, $bearerToken) && hash_equals(hash_hmac('sha256', $rawBody, $token), $signature)) {
                $verified = $candidate;
                break;
            }
        }
        if ($verified === null) {
            http_response_code($matches === [] ? 404 : 401);
            echo json_encode(['status' => 'error', 'message' => 'Shipment not found or signature invalid.']);
            return;
        }

        $existing = $this->db->prepare('SELECT id FROM courier_webhooks WHERE courier_account_id=:account_id AND idempotency_key=:key LIMIT 1');
        $existing->execute(['account_id' => $verified['courier_account_id'], 'key' => $idempotencyKey]);
        if ($existing->fetchColumn()) {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'duplicate' => true]);
            return;
        }
        if ($notificationType !== 'delivery_status') {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'ignored' => true]);
            return;
        }
        $charge = $event['delivery_charge'] ?? null;
        if (!is_numeric($charge) || (float) $charge < 0 || !is_finite((float) $charge)) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'Courier event has no valid delivery_charge.']);
            return;
        }
        $providerStatus = strtolower(trim((string) ($event['status'] ?? 'unknown')));
        $status = match ($providerStatus) {
            'pending' => 'submitted',
            'delivered' => 'delivered',
            'partial_delivered' => 'partial_delivered',
            'cancelled' => 'cancelled',
            default => 'unknown',
        };
        $payloadJson = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        try {
            $this->db->beginTransaction();
            $hook = $this->db->prepare(
                'INSERT INTO courier_webhooks (courier_account_id,idempotency_key,payload_json,signature_valid,processed)
                 VALUES (:account_id,:key,:payload,1,0)'
            );
            $hook->execute(['account_id' => $verified['courier_account_id'], 'key' => $idempotencyKey, 'payload' => $payloadJson]);
            $hookId = (int) $this->db->lastInsertId();
            $update = $this->db->prepare(
                'UPDATE shipments SET courier_charge=:charge,status=:status,
                 delivered_at=CASE WHEN :delivered="delivered" THEN COALESCE(delivered_at,UTC_TIMESTAMP()) ELSE delivered_at END,
                 updated_at=UTC_TIMESTAMP() WHERE id=:id AND business_id=:business_id'
            );
            $update->execute(['charge' => $charge, 'status' => $status, 'delivered' => $status, 'id' => $verified['shipment_id'], 'business_id' => $verified['business_id']]);
            $this->db->prepare(
                'INSERT INTO tracking_events (shipment_id,status,description,occurred_at,payload_json)
                 VALUES (:shipment_id,:status,:description,UTC_TIMESTAMP(),:payload)'
            )->execute([
                'shipment_id' => $verified['shipment_id'], 'status' => $status,
                'description' => trim((string) ($event['tracking_message'] ?? 'Steadfast delivery status update')),
                'payload' => $payloadJson,
            ]);
            $this->db->prepare('UPDATE courier_webhooks SET processed=1 WHERE id=:id')->execute(['id' => $hookId]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($error instanceof \PDOException && (string) $error->getCode() === '23000') {
                http_response_code(200);
                echo json_encode(['status' => 'success', 'duplicate' => true]);
                return;
            }
            throw $error;
        }
        http_response_code(200);
        echo json_encode(['status' => 'success']);
    }

    public function updateShipmentStatus(): void
    {
        $context = $this->context('couriers.manage');
        $returnTo = in_array($_POST['return_to'] ?? '', ['orders', 'couriers', 'shipments'], true) ? (string) $_POST['return_to'] : 'shipments';
        $redirectPath = match ($returnTo) { 'orders' => '/orders', 'couriers' => '/couriers', default => '/shipments' };
        $errorKey = match ($returnTo) { 'orders' => 'order_error', 'couriers' => 'courier_error', default => 'shipment_error' };
        $successKey = match ($returnTo) { 'orders' => 'order_success', 'couriers' => 'courier_success', default => 'shipment_success' };
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $_SESSION[$errorKey] = 'Your session expired. Please submit the status update again.';
            Response::redirect(Url::to($redirectPath));
            return;
        }
        $shipmentId = filter_var($_POST['shipment_id'] ?? null, FILTER_VALIDATE_INT);
        $statusInput = $_POST['status'] ?? '';
        $consignmentInput = $_POST['consignment_id'] ?? '';
        $trackingUrlInput = $_POST['tracking_url'] ?? '';
        $customStatusInput = $_POST['custom_status'] ?? '';
        $noteInput = $_POST['note'] ?? '';
        $deliveryZone = (string) ($_POST['delivery_zone'] ?? 'outside_dhaka');
        $weightInput = trim((string) ($_POST['parcel_weight_kg'] ?? ''));
        $status = is_string($statusInput) ? trim($statusInput) : '';
        $consignment = is_string($consignmentInput) ? trim($consignmentInput) : '';
        $trackingUrl = is_string($trackingUrlInput) ? trim($trackingUrlInput) : '';
        $customStatus = is_string($customStatusInput) ? trim($customStatusInput) : '';
        $note = is_string($noteInput) ? trim($noteInput) : '';
        $allowed = ['pending_manual','submitted','in_transit','picked_up','delivered','returned','exchange','cancelled','failed','lost','other'];
        if (
            $shipmentId === false || $shipmentId < 1 || !in_array($status, $allowed, true)
            || strlen($consignment) > 150 || strlen($trackingUrl) > 255 || mb_strlen($note, 'UTF-8') > 1000
            || !in_array($deliveryZone, ['inside_dhaka','outside_dhaka','remote'], true)
            || ($weightInput !== '' && (!is_numeric($weightInput) || (float) $weightInput <= 0 || (float) $weightInput > 1000))
            || ($trackingUrl !== '' && (filter_var($trackingUrl, FILTER_VALIDATE_URL) === false || !in_array(strtolower((string) parse_url($trackingUrl, PHP_URL_SCHEME)), ['http', 'https'], true)))
        ) {
            $_SESSION[$errorKey] = 'Choose a valid shipment status and enter valid tracking details.';
            Response::redirect(Url::to($redirectPath));
            return;
        }
        if ($status === 'other') {
            if (
                mb_strlen($customStatus, 'UTF-8') < 1 || mb_strlen($customStatus, 'UTF-8') > 50
                || preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} _.-]*\z/u', $customStatus) !== 1
            ) {
                $_SESSION[$errorKey] = 'Enter a custom status using up to 50 letters, numbers, spaces, dots, dashes, or underscores.';
                Response::redirect(Url::to($redirectPath));
                return;
            }
        }
        $statusValue = $status === 'other' ? $customStatus : $status;
        $description = 'Courier status manually set to ' . $statusValue;
        if ($note !== '') {
            $description .= ': ' . $note;
        }

        try {
            $businessId = (int) $context['business']['id'];
            $this->db->beginTransaction();
            $shipment = $this->db->prepare(
                'SELECT id,order_id FROM shipments
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $shipment->execute(['id' => $shipmentId, 'business_id' => $businessId]);
            $row = $shipment->fetch();
            if (!$row) {
                throw new \RuntimeException('The selected shipment was not found.');
            }
            $orderQuery = $this->db->prepare(
                'SELECT order_status,fulfillment_status FROM orders
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $orderQuery->execute(['id' => $row['order_id'], 'business_id' => $businessId]);
            $order = $orderQuery->fetch();
            if (!$order) {
                throw new \RuntimeException('The order linked to this shipment no longer exists.');
            }

            $update = $this->db->prepare(
                'UPDATE shipments SET status=:status,manual_status_override=1,delivery_zone=:delivery_zone,
                 parcel_weight_kg=:parcel_weight,
                 consignment_id=COALESCE(NULLIF(:consignment,""),consignment_id),
                 tracking_url=COALESCE(NULLIF(:tracking_url,""),tracking_url),
                 delivered_at=CASE WHEN :delivered_status="delivered" THEN COALESCE(delivered_at,UTC_TIMESTAMP()) ELSE delivered_at END,
                 updated_at=UTC_TIMESTAMP()
                 WHERE id=:id AND business_id=:business_id'
            );
            $update->execute([
                'status' => $statusValue,
                'delivery_zone' => $deliveryZone,
                'parcel_weight' => $weightInput !== '' ? (float) $weightInput : null,
                'consignment' => $consignment,
                'tracking_url' => $trackingUrl,
                'delivered_status' => $statusValue,
                'id' => $shipmentId,
                'business_id' => $businessId,
            ]);
            $event = $this->db->prepare(
                'INSERT INTO tracking_events (shipment_id,status,description,occurred_at)
                 VALUES (:shipment_id,:status,:description,UTC_TIMESTAMP())'
            );
            $event->execute([
                'shipment_id' => $shipmentId,
                'status' => $statusValue,
                'description' => $description,
            ]);

            $orderStatus = match ($statusValue) {
                'submitted', 'picked_up', 'in_transit' => 'shipped',
                'delivered' => 'delivered',
                'returned' => 'returned',
                default => null,
            };
            if (in_array($statusValue, ['delivered', 'returned'], true)) {
                $reservations = $this->db->prepare(
                    'SELECT id,warehouse_id,variant_id,quantity FROM stock_reservations
                     WHERE business_id=:business_id AND reference_type="order"
                       AND reference_id=:order_id AND status="reserved" ORDER BY variant_id,id FOR UPDATE'
                );
                $reservations->execute(['business_id' => $businessId, 'order_id' => $row['order_id']]);
                foreach ($reservations->fetchAll() as $reservation) {
                    $stock = $this->db->prepare(
                        'SELECT id,quantity,reserved_quantity FROM stock_levels
                         WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id
                         FOR UPDATE'
                    );
                    $stock->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                    ]);
                    $level = $stock->fetch();
                    if (
                        !$level || (float) $level['reserved_quantity'] < (float) $reservation['quantity']
                        || ($statusValue === 'delivered' && (float) $level['quantity'] < (float) $reservation['quantity'])
                    ) {
                        throw new \RuntimeException('Reserved stock is inconsistent for this shipment. Contact an administrator.');
                    }
                    $isDelivered = $statusValue === 'delivered';
                    $quantity = (float) $level['quantity'] - ($isDelivered ? (float) $reservation['quantity'] : 0);
                    $reserved = (float) $level['reserved_quantity'] - (float) $reservation['quantity'];
                    $this->db->prepare(
                        'UPDATE stock_levels SET quantity=:quantity,reserved_quantity=:reserved
                         WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'quantity' => $quantity,
                        'reserved' => $reserved,
                        'id' => $level['id'],
                        'business_id' => $businessId,
                    ]);
                    $this->db->prepare(
                        'UPDATE stock_reservations SET status=:status WHERE id=:id AND business_id=:business_id'
                    )->execute([
                        'status' => $isDelivered ? 'consumed' : 'released',
                        'id' => $reservation['id'],
                        'business_id' => $businessId,
                    ]);
                    $this->db->prepare(
                        'INSERT INTO stock_movements
                         (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
                          reference_type,reference_id,notes,created_by)
                         VALUES (:business_id,:warehouse_id,:variant_id,:movement_type,:delta,:balance,
                                 "order",:order_id,:notes,:created_by)'
                    )->execute([
                        'business_id' => $businessId,
                        'warehouse_id' => $reservation['warehouse_id'],
                        'variant_id' => $reservation['variant_id'],
                        'movement_type' => $isDelivered ? 'sold' : 'released',
                        'delta' => $isDelivered ? -(float) $reservation['quantity'] : (float) $reservation['quantity'],
                        'balance' => $quantity - $reserved,
                        'order_id' => $row['order_id'],
                        'notes' => $isDelivered ? 'Delivered order stock deduction' : 'Returned order reservation released',
                        'created_by' => $context['user_id'],
                    ]);
                }
            }
            if ($orderStatus !== null && $order['order_status'] !== $orderStatus) {
                $fulfillmentStatus = match ($orderStatus) {
                    'shipped' => 'shipped',
                    'delivered' => 'delivered',
                    'returned' => 'returned',
                    default => $order['fulfillment_status'],
                };
                $this->db->prepare(
                    'UPDATE orders SET order_status=:status,fulfillment_status=:fulfillment
                     WHERE id=:id AND business_id=:business_id'
                )->execute([
                    'status' => $orderStatus,
                    'fulfillment' => $fulfillmentStatus,
                    'id' => $row['order_id'],
                    'business_id' => $businessId,
                ]);
                $this->db->prepare(
                    'INSERT INTO order_status_histories
                     (business_id,order_id,from_status,to_status,notes,created_by)
                     VALUES (:business_id,:order_id,:from_status,:to_status,:notes,:created_by)'
                )->execute([
                    'business_id' => $businessId,
                    'order_id' => $row['order_id'],
                    'from_status' => $order['order_status'],
                    'to_status' => $orderStatus,
                    'notes' => $description,
                    'created_by' => $context['user_id'],
                ]);
            }
            $this->db->commit();
            $_SESSION[$successKey] = 'Courier tracking details saved.';
        } catch (\RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION[$errorKey] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to($redirectPath));
    }
    public function staff(): void { $this->genericList('business_users', 'staff', 'Staff & Permissions', 'operations/staff'); }
    public function subscription(): void { $this->context('settings.manage'); $this->genericList('subscriptions', 'subscription', 'Subscription', 'operations/subscription'); }
    public function superAdmin(): void
    {
        $context = $this->context('platform.superadmin');
        $counts = [];
        foreach (['businesses','users','subscriptions','support_tickets'] as $table) {
            $counts[$table]=(int)$this->db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }
        $this->renderPage('operations/superadmin', ['counts'=>$counts], 'superadmin');
    }

    private function createInvoiceForOrder(int $businessId, int $orderId): int
    {
        $existing = $this->db->prepare(
            'SELECT id FROM invoices WHERE business_id=:business_id AND order_id=:order_id ORDER BY id DESC LIMIT 1'
        );
        $existing->execute(['business_id' => $businessId, 'order_id' => $orderId]);
        $existingId = $existing->fetchColumn();
        if ($existingId !== false) {
            return (int) $existingId;
        }

        $order = $this->db->prepare(
            'SELECT subtotal,discount,delivery_charge,total,paid_amount
             FROM orders WHERE id=:order_id AND business_id=:business_id'
        );
        $order->execute(['order_id' => $orderId, 'business_id' => $businessId]);
        $orderRow = $order->fetch();
        if (!$orderRow) {
            throw new \RuntimeException('Cannot create an invoice for a missing order.');
        }
        $number = 'INV-' . strtoupper(bin2hex(random_bytes(3)));
        $insertInvoice = $this->db->prepare(
            'INSERT INTO invoices (business_id,order_id,invoice_number,subtotal,discount,delivery_charge,total,paid_amount)
             VALUES (:business_id,:order_id,:number,:subtotal,:discount,:delivery,:total,:paid)'
        );
        $insertInvoice->execute([
            'business_id' => $businessId,
            'order_id' => $orderId,
            'number' => $number,
            'subtotal' => $orderRow['subtotal'],
            'discount' => $orderRow['discount'],
            'delivery' => $orderRow['delivery_charge'],
            'total' => $orderRow['total'],
            'paid' => $orderRow['paid_amount'],
        ]);
        $invoiceId = (int) $this->db->lastInsertId();

        $items = $this->db->prepare(
            'SELECT id,product_name,variant_description,sku,quantity,unit_price,line_total
             FROM order_items WHERE business_id=:business_id AND order_id=:order_id ORDER BY id'
        );
        $items->execute(['business_id' => $businessId, 'order_id' => $orderId]);
        $insertItem = $this->db->prepare(
            'INSERT INTO invoice_items (invoice_id,order_item_id,product_name,variant_description,sku,quantity,unit_price,line_total)
             VALUES (:invoice_id,:order_item_id,:product_name,:variant_description,:sku,:quantity,:unit_price,:line_total)'
        );
        foreach ($items->fetchAll() as $item) {
            $insertItem->execute([
                'invoice_id' => $invoiceId,
                'order_item_id' => $item['id'],
                'product_name' => $item['product_name'],
                'variant_description' => $item['variant_description'],
                'sku' => $item['sku'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'line_total' => $item['line_total'],
            ]);
        }
        return $invoiceId;
    }

    private function resolveBangladeshOrderLocation(string $districtName, string $upazilaName): array
    {
        $districtName = trim($districtName); $upazilaName = trim($upazilaName);
        if ($districtName === '') throw new \RuntimeException('Choose a district before submitting the order.');
        $districtFile = $this->basePath . '/public/assets/data/bd-districts.json';
        $upazilaFile = $this->basePath . '/public/assets/data/bd-upazilas.json';
        $districtData = is_file($districtFile) ? json_decode((string) file_get_contents($districtFile), true) : null;
        $upazilaData = is_file($upazilaFile) ? json_decode((string) file_get_contents($upazilaFile), true) : null;
        if (!is_array($districtData['districts'] ?? null) || !is_array($upazilaData['upazilas'] ?? null)) {
            throw new \RuntimeException('District data is unavailable. Reload the order form or contact support.');
        }
        $district = null;
        foreach ($districtData['districts'] as $candidate) {
            if (isset($candidate['name']) && mb_strtolower(trim((string) $candidate['name']), 'UTF-8') === mb_strtolower($districtName, 'UTF-8')) { $district = $candidate; break; }
        }
        if (!$district) throw new \RuntimeException('Choose a valid district from the list.');
        $upazila = null;
        if ($upazilaName !== '') {
            foreach ($upazilaData['upazilas'] as $candidate) {
                if ((string) ($candidate['district_id'] ?? '') === (string) $district['id']
                    && isset($candidate['name']) && mb_strtolower(trim((string) $candidate['name']), 'UTF-8') === mb_strtolower($upazilaName, 'UTF-8')) { $upazila = $candidate; break; }
            }
            if (!$upazila) throw new \RuntimeException('Choose a valid thana / upazila under the selected district.');
        }
        return ['district_name' => (string) $district['name'], 'upazila_name' => (string) ($upazila['name'] ?? '')];
    }

    private function appendOrderLocationToAddress(string $address, string $upazila, string $district): string
    {
        $address = trim($address, " \t\n\r\0\x0B,;");
        foreach (array_filter([$district, $upazila]) as $suffix) {
            $pattern = '/(?:[,;]\s*|\s+)' . preg_quote($suffix, '/') . '\s*\z/ui';
            $address = trim((string) preg_replace($pattern, '', $address), " \t\n\r\0\x0B,;");
        }
        $parts = array_values(array_filter([$address, $upazila, $district], static fn (string $part): bool => trim($part) !== ''));
        $fullAddress = implode(', ', $parts);
        if ($fullAddress === '' || mb_strlen($fullAddress, 'UTF-8') > 1000) throw new \RuntimeException('Keep the delivery address under 1,000 characters.');
        return $fullAddress;
    }

    private function variantDescription(mixed $combinationJson): ?string
    {
        $combination = is_string($combinationJson) ? json_decode($combinationJson, true) : null;
        if (!is_array($combination) || $combination === []) {
            return null;
        }
        $parts = [];
        foreach ($combination as $name => $value) {
            if (is_scalar($value)) {
                $parts[] = trim((string) $name) . ': ' . trim((string) $value);
            }
        }
        return $parts === [] ? null : mb_substr(implode(' / ', $parts), 0, 255, 'UTF-8');
    }

    private function loadOrderAttribution(int $businessId, int $userId, ?array $order = null): array
    {
        $channelQuery = $this->db->prepare('SELECT id,name,status FROM sales_channels WHERE business_id=:business_id AND (status="active" OR id=:selected_id) ORDER BY name');
        $channelQuery->execute(['business_id' => $businessId, 'selected_id' => (int) ($order['channel_id'] ?? 0)]);
        $sourceQuery = $this->db->prepare('SELECT id,channel_id,name,status FROM sales_channel_sources WHERE business_id=:business_id AND (status="active" OR id=:selected_id) ORDER BY name');
        $sourceQuery->execute(['business_id' => $businessId, 'selected_id' => (int) ($order['source_id'] ?? 0)]);
        if ($order !== null && !empty($order['taken_by_membership_id'])) {
            $assigned = $this->db->prepare('SELECT u.name,bu.staff_code FROM business_users bu INNER JOIN users u ON u.id=bu.user_id WHERE bu.id=:membership_id AND bu.business_id=:business_id LIMIT 1');
            $assigned->execute(['membership_id' => (int)$order['taken_by_membership_id'], 'business_id' => $businessId]);
        } elseif ($order !== null && !empty($order['created_by'])) {
            $assigned = $this->db->prepare('SELECT u.name,bu.staff_code FROM users u LEFT JOIN business_users bu ON bu.business_id=:business_id AND bu.user_id=u.id WHERE u.id=:user_id LIMIT 1');
            $assigned->execute(['business_id' => $businessId, 'user_id' => (int)$order['created_by']]);
        } else {
            $assigned = $this->db->prepare('SELECT u.name,bu.staff_code FROM business_users bu INNER JOIN users u ON u.id=bu.user_id WHERE bu.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active" ORDER BY bu.id LIMIT 1');
            $assigned->execute(['business_id' => $businessId, 'user_id' => $userId]);
        }
        $assignedUser = $assigned->fetch(\PDO::FETCH_ASSOC) ?: [];
        $takenByLabel = trim((string)($assignedUser['name'] ?? ''));
        if (!empty($assignedUser['staff_code'])) $takenByLabel .= ' · ' . $assignedUser['staff_code'];
        return [
            'channels' => $channelQuery->fetchAll(),
            'channelSources' => $sourceQuery->fetchAll(),
            'takenByLabel' => $takenByLabel !== '' ? $takenByLabel : 'Current account',
        ];
    }

    private function resolveOrderAttribution(int $businessId, int $userId, array $input, ?array $existingOrder = null): array
    {
        $channelId = filter_var($input['channel_id'] ?? null, FILTER_VALIDATE_INT);
        $sourceId = filter_var($input['source_id'] ?? null, FILTER_VALIDATE_INT);
        $channelId = $channelId === false || $channelId === null || $channelId < 1 ? null : (int) $channelId;
        $sourceId = $sourceId === false || $sourceId === null || $sourceId < 1 ? null : (int) $sourceId;
        $current = $this->db->prepare('SELECT id FROM business_users WHERE business_id=:business_id AND user_id=:user_id AND status="active" ORDER BY id LIMIT 1');
        $current->execute(['business_id' => $businessId, 'user_id' => $userId]);
        $memberId = (int) ($current->fetchColumn() ?: 0) ?: null;
        if ($channelId === null) {
            $hasChannels = $this->db->prepare('SELECT 1 FROM sales_channels WHERE business_id=:business_id AND status="active" LIMIT 1');
            $hasChannels->execute(['business_id' => $businessId]);
            if ($hasChannels->fetchColumn()) throw new \RuntimeException('Choose a channel for this order.');
        }
        if ($channelId !== null) {
            $check = $this->db->prepare('SELECT id FROM sales_channels WHERE id=:id AND business_id=:business_id AND (status="active" OR id=:existing_id)');
            $check->execute(['id' => $channelId, 'business_id' => $businessId, 'existing_id' => (int) ($existingOrder['channel_id'] ?? 0)]);
            if (!$check->fetchColumn()) throw new \RuntimeException('Choose an active channel from this workspace.');
        }
        if ($sourceId !== null) {
            if ($channelId === null) throw new \RuntimeException('Choose a channel before choosing its source.');
            $check = $this->db->prepare('SELECT id FROM sales_channel_sources WHERE id=:id AND channel_id=:channel_id AND business_id=:business_id AND (status="active" OR id=:existing_id)');
            $check->execute(['id' => $sourceId, 'channel_id' => $channelId, 'business_id' => $businessId, 'existing_id' => (int) ($existingOrder['source_id'] ?? 0)]);
            if (!$check->fetchColumn()) throw new \RuntimeException('Choose an active source under the selected channel.');
        }
        if ($memberId === null) throw new \RuntimeException('Choose an active staff member who took this order.');
        return ['channel_id' => $channelId, 'source_id' => $sourceId, 'taken_by_membership_id' => $memberId];
    }

    private function isOrderDecimal(string $value): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1;
    }

    private function isOrderQuantity(string $value): bool
    {
        return preg_match('/^[0-9]{1,14}$/', $value) === 1 && (int) $value > 0;
    }

    private function storeCourierAccount(int $businessId, string $providerCode, string $name, string $baseUrl, array $credentials): void
    {
        $provider = $this->db->prepare('SELECT id FROM courier_providers WHERE code=:code LIMIT 1');
        $provider->execute(['code' => $providerCode]);
        $providerId = $provider->fetchColumn();
        if ($providerId === false) {
            throw new \RuntimeException(ucfirst($providerCode) . ' is not configured in the courier provider list. Run the application migration and seed commands first.');
        }

        $encrypted = CredentialVault::encrypt($credentials);
        $existing = $this->db->prepare(
            'SELECT id FROM courier_accounts
             WHERE business_id=:business_id AND provider_id=:provider_id AND deleted_at IS NULL ORDER BY id DESC LIMIT 1'
        );
        $existing->execute(['business_id' => $businessId, 'provider_id' => $providerId]);
        $accountId = $existing->fetchColumn();
        if ($accountId !== false) {
            $save = $this->db->prepare(
                'UPDATE courier_accounts
                 SET name=:name,credentials_json=:credentials,base_url=:base_url,environment="production"
                 WHERE id=:id AND business_id=:business_id'
            );
            $save->execute([
                'name' => $name,
                'credentials' => $encrypted,
                'base_url' => $baseUrl,
                'id' => $accountId,
                'business_id' => $businessId,
            ]);
            return;
        }

        $save = $this->db->prepare(
            'INSERT INTO courier_accounts
             (business_id,provider_id,name,credentials_json,base_url,environment,enabled)
             VALUES (:business_id,:provider_id,:name,:credentials,:base_url,"production",1)'
        );
        $save->execute([
            'business_id' => $businessId,
            'provider_id' => $providerId,
            'name' => $name,
            'credentials' => $encrypted,
            'base_url' => $baseUrl,
        ]);
    }

    private function context(?string $permission = null): array
    {
        $userId=$this->requireUser();
        $business=$this->tenant->requireBusiness($userId);
        if ($permission !== null) $this->requirePermission($business, $permission);
        return ['business'=>$business,'user_id'=>$userId];
    }

    private function renderPage(string $view, array $data, string $activeNav): void
    {
        $context=$this->context();
        $this->render($view, array_merge($data, ['business'=>$context['business'],'authenticated'=>true,'activeNav'=>$activeNav]));
    }

    private function genericList(string $table, string $activeNav, string $title, string $view): void
    {
        $context=$this->context();
        $businessId=(int)$context['business']['id'];
        $tenantTables=['customers','stock_levels','returns','suppliers','accounts','expenses','courier_accounts','shipments','subscriptions','business_users'];
        if (in_array($table,$tenantTables,true)) {
            $statement=$this->db->prepare("SELECT * FROM {$table} WHERE business_id=:business_id ORDER BY id DESC LIMIT 500");
            $statement->execute(['business_id'=>$businessId]);
        } elseif ($table==='exchanges') {
            $statement=$this->db->prepare("SELECT * FROM exchanges WHERE business_id=:business_id ORDER BY id DESC LIMIT 500");
            $statement->execute(['business_id'=>$businessId]);
        } else {
            $statement=$this->db->query("SELECT * FROM {$table} LIMIT 500");
        }
        $this->render('operations/generic',[
            'business'=>$context['business'],
            'authenticated'=>true,
            'activeNav'=>$activeNav,
            'title'=>$title,
            'rows'=>$statement->fetchAll(),
        ]);
    }
}
