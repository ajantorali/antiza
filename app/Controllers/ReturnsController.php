<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\StockLedgerService;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class ReturnsController extends Controller
{
    public function index(): void
    {
        $context = $this->businessContext();
        $businessId = (int) $context['business']['id'];
        $success = (string) ($_SESSION['returns_success'] ?? '');
        $error = (string) ($_SESSION['returns_error'] ?? '');
        unset($_SESSION['returns_success'], $_SESSION['returns_error']);

        $orders = $this->db->prepare(
            'SELECT id,order_number,customer_name,customer_phone,total,created_at
             FROM orders WHERE business_id=:business_id AND order_status="delivered" AND deleted_at IS NULL
             ORDER BY id DESC LIMIT 200'
        );
        $orders->execute(['business_id' => $businessId]);

        $selectedOrder = null;
        $returnableItems = [];
        $selectedOrderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
        if ($selectedOrderId !== false && $selectedOrderId !== null && $selectedOrderId > 0) {
            $selectedOrderQuery = $this->db->prepare(
                'SELECT id,order_number,customer_name,warehouse_id FROM orders
                 WHERE id=:id AND business_id=:business_id AND order_status="delivered" AND deleted_at IS NULL'
            );
            $selectedOrderQuery->execute(['id' => $selectedOrderId, 'business_id' => $businessId]);
            $selectedOrder = $selectedOrderQuery->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($selectedOrder) {
                $returnableItems = $this->returnableOrderItems($businessId, $selectedOrderId);
            }
        }

        $warehouses = $this->db->prepare(
            'SELECT id,name FROM warehouses WHERE business_id=:business_id AND status="active" ORDER BY name'
        );
        $warehouses->execute(['business_id' => $businessId]);
        $variants = $this->db->prepare(
            'SELECT pv.id,pv.sku,pv.selling_price,p.name AS product_name
             FROM product_variants pv
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
             ORDER BY p.name,pv.sku'
        );
        $variants->execute(['business_id' => $businessId]);

        $returns = $this->db->prepare(
            'SELECT r.id,r.return_number,r.status,r.reason,r.refund_amount,r.created_at,o.order_number,o.customer_name,
                    COUNT(ri.id) AS line_count,COALESCE(SUM(ri.quantity),0) AS item_quantity
             FROM returns r INNER JOIN orders o ON o.id=r.order_id AND o.business_id=r.business_id
             LEFT JOIN return_items ri ON ri.return_id=r.id
             WHERE r.business_id=:business_id
             GROUP BY r.id,r.return_number,r.status,r.reason,r.refund_amount,r.created_at,o.order_number,o.customer_name
             ORDER BY r.id DESC LIMIT 100'
        );
        $returns->execute(['business_id' => $businessId]);
        $returnRows = $returns->fetchAll(PDO::FETCH_ASSOC);
        $returnItems = $this->db->prepare(
            'SELECT ri.id,ri.return_id,ri.quantity,ri.inspection_status,ri.restocked,oi.product_name,oi.variant_description,pv.sku
             FROM return_items ri
             INNER JOIN returns r ON r.id=ri.return_id AND r.business_id=:business_id
             LEFT JOIN order_items oi ON oi.id=ri.order_item_id
             LEFT JOIN product_variants pv ON pv.id=ri.variant_id
             ORDER BY ri.return_id DESC,ri.id'
        );
        $returnItems->execute(['business_id' => $businessId]);
        $returnItemsById = [];
        foreach ($returnItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $returnItemsById[(int) $item['return_id']][] = $item;
        }

        $exchanges = $this->db->prepare(
            'SELECT e.id,e.exchange_number,e.status,e.additional_payment,e.created_at,o.order_number,o.customer_name,
                    COUNT(ei.id) AS line_count
             FROM exchanges e INNER JOIN orders o ON o.id=e.order_id AND o.business_id=:business_id
             LEFT JOIN exchange_items ei ON ei.exchange_id=e.id
             WHERE e.business_id=:business_id2
             GROUP BY e.id,e.exchange_number,e.status,e.additional_payment,e.created_at,o.order_number,o.customer_name
             ORDER BY e.id DESC LIMIT 100'
        );
        $exchanges->execute(['business_id' => $businessId, 'business_id2' => $businessId]);
        $exchangeRows = $exchanges->fetchAll(PDO::FETCH_ASSOC);
        $exchangeItems = $this->db->prepare(
            'SELECT ei.id,ei.exchange_id,ei.direction,ei.quantity,ei.unit_price,ei.line_total,
                    ei.inspection_status,oi.product_name AS original_name,p.name AS product_name,pv.sku
             FROM exchange_items ei
             INNER JOIN exchanges e ON e.id=ei.exchange_id AND e.business_id=:business_id
             INNER JOIN product_variants pv ON pv.id=ei.variant_id
             INNER JOIN products p ON p.id=pv.product_id
             LEFT JOIN order_items oi ON oi.id=ei.order_item_id
             ORDER BY ei.exchange_id DESC,ei.id'
        );
        $exchangeItems->execute(['business_id' => $businessId]);
        $exchangeItemsById = [];
        foreach ($exchangeItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $exchangeItemsById[(int) $item['exchange_id']][] = $item;
        }

        $this->renderPage('operations/returns', [
            'activeNav' => 'returns',
            'orders' => $orders->fetchAll(PDO::FETCH_ASSOC),
            'selectedOrder' => $selectedOrder,
            'returnableItems' => $returnableItems,
            'warehouses' => $warehouses->fetchAll(PDO::FETCH_ASSOC),
            'variants' => $variants->fetchAll(PDO::FETCH_ASSOC),
            'returns' => $returnRows,
            'returnItemsById' => $returnItemsById,
            'exchanges' => $exchangeRows,
            'exchangeItemsById' => $exchangeItemsById,
            'success' => $success,
            'error' => $error,
        ], $context['business']);
    }

    public function createReturn(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $requestedQuantities = $_POST['item_quantities'] ?? [];
        $refundAmount = trim((string) ($_POST['refund_amount'] ?? '0'));
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if (
            $orderId === false || $orderId < 1 || !is_array($requestedQuantities)
            || !$this->isNonNegativeDecimal($refundAmount) || $reason === '' || mb_strlen($reason) > 2000
        ) {
            $this->redirectWithError('Choose a delivered order, add return quantities, a valid refund amount, and a reason.');
        }

        $this->runTransaction(function () use ($context, $orderId, $requestedQuantities, $refundAmount, $reason): void {
            $businessId = (int) $context['business']['id'];
            $this->lockDeliveredOrder($businessId, $orderId);
            $lines = $this->returnableOrderItems($businessId, $orderId);
            $selected = $this->selectedReturnLines($lines, $requestedQuantities);
            if ($selected === []) {
                throw new RuntimeException('Choose at least one remaining order item to return.');
            }
            $maximumRefund = 0.0;
            foreach ($selected as $line) {
                $maximumRefund += (float) $line['unit_price'] * (float) $line['quantity'];
            }
            if ((float) $refundAmount > $maximumRefund + 0.0000001) {
                throw new RuntimeException('The recorded refund cannot exceed the value of the selected return items.');
            }

            $returnNumber = 'RET-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $return = $this->db->prepare(
                'INSERT INTO returns (business_id,order_id,return_number,reason,status,refund_amount,created_by)
                 VALUES (:business_id,:order_id,:return_number,:reason,"requested",:refund_amount,:created_by)'
            );
            $return->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'return_number' => $returnNumber,
                'reason' => $reason,
                'refund_amount' => $refundAmount,
                'created_by' => $context['user_id'],
            ]);
            $returnId = (int) $this->db->lastInsertId();
            $insert = $this->db->prepare(
                'INSERT INTO return_items (return_id,order_item_id,variant_id,quantity)
                 VALUES (:return_id,:order_item_id,:variant_id,:quantity)'
            );
            foreach ($selected as $line) {
                $insert->execute([
                    'return_id' => $returnId,
                    'order_item_id' => $line['id'],
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                ]);
            }
        }, 'Return request recorded. Approve it before receiving and inspecting the goods.');
    }

    public function updateReturnStatus(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $returnId = filter_var($_POST['return_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        if ($returnId === false || $returnId < 1 || !in_array($status, ['approved', 'rejected'], true)) {
            $this->redirectWithError('Choose a valid return action.');
        }

        $this->runTransaction(function () use ($context, $returnId, $status): void {
            $statement = $this->db->prepare(
                'SELECT status FROM returns WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $statement->execute(['id' => $returnId, 'business_id' => (int) $context['business']['id']]);
            $current = $statement->fetchColumn();
            if ($current !== 'requested') {
                throw new RuntimeException('Only a requested return can be approved or rejected.');
            }
            $this->db->prepare(
                'UPDATE returns SET status=:status WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $status,
                'id' => $returnId,
                'business_id' => (int) $context['business']['id'],
            ]);
        }, $status === 'approved' ? 'Return approved. Receive and inspect it to complete the return.' : 'Return request rejected.');
    }

    public function completeReturn(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $returnId = filter_var($_POST['return_id'] ?? null, FILTER_VALIDATE_INT);
        $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $inspection = $_POST['inspection_status'] ?? [];
        if ($returnId === false || $returnId < 1 || $warehouseId === false || $warehouseId < 1 || !is_array($inspection)) {
            $this->redirectWithError('Choose a return, receiving warehouse, and inspection results.');
        }

        $this->runTransaction(function () use ($context, $returnId, $warehouseId, $inspection): void {
            $businessId = (int) $context['business']['id'];
            $this->assertActiveWarehouse($businessId, $warehouseId);
            $return = $this->db->prepare(
                'SELECT return_number,status FROM returns WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $return->execute(['id' => $returnId, 'business_id' => $businessId]);
            $returnRow = $return->fetch(PDO::FETCH_ASSOC);
            if (!$returnRow || $returnRow['status'] !== 'approved') {
                throw new RuntimeException('Only an approved return can be received and inspected.');
            }
            $items = $this->db->prepare(
                'SELECT id,variant_id,quantity FROM return_items WHERE return_id=:return_id ORDER BY id FOR UPDATE'
            );
            $items->execute(['return_id' => $returnId]);
            $rows = $items->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                throw new RuntimeException('This return has no item lines to inspect.');
            }
            $sellableCount = 0;
            $ledger = new StockLedgerService($this->db);
            foreach ($rows as $item) {
                $itemId = (int) $item['id'];
                $rawResult = $inspection[$itemId] ?? '';
                if (!is_string($rawResult)) {
                    throw new RuntimeException('Inspection results contain invalid values.');
                }
                $result = $rawResult;
                if (!in_array($result, ['sellable', 'damaged'], true)) {
                    throw new RuntimeException('Inspect every return item as sellable or damaged.');
                }
                if ($result === 'sellable') {
                    $sellableCount++;
                    $ledger->change(
                        $businessId,
                        $warehouseId,
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'returned',
                        'Sellable goods received on ' . $returnRow['return_number'],
                        (int) $context['user_id'],
                        'return',
                        $returnId
                    );
                } else {
                    $ledger->addDamaged(
                        $businessId,
                        $warehouseId,
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'Damaged goods received on ' . $returnRow['return_number'],
                        (int) $context['user_id'],
                        'return',
                        $returnId
                    );
                }
                $this->db->prepare(
                    'UPDATE return_items SET inspection_status=:status,restocked=:restocked WHERE id=:id'
                )->execute([
                    'status' => $result,
                    'restocked' => $result === 'sellable' ? 1 : 0,
                    'id' => $itemId,
                ]);
            }
            $this->db->prepare(
                'UPDATE returns SET status=:status WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $sellableCount > 0 ? 'restocked' : 'damaged',
                'id' => $returnId,
                'business_id' => $businessId,
            ]);
        }, 'Return inspection saved. Sellable stock was restocked and the refund amount remains recorded for manual settlement.');
    }

    public function createExchange(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
        $returnedQuantities = $_POST['returned_quantities'] ?? [];
        $replacementIds = $_POST['replacement_variant_ids'] ?? [];
        $replacementQuantities = $_POST['replacement_quantities'] ?? [];
        if (
            $orderId === false || $orderId < 1 || !is_array($returnedQuantities)
            || !is_array($replacementIds) || !is_array($replacementQuantities)
        ) {
            $this->redirectWithError('Choose a delivered order and valid exchange items.');
        }

        $this->runTransaction(function () use ($context, $orderId, $returnedQuantities, $replacementIds, $replacementQuantities): void {
            $businessId = (int) $context['business']['id'];
            $this->lockDeliveredOrder($businessId, $orderId);
            $returnableLines = $this->selectedReturnLines(
                $this->returnableOrderItems($businessId, $orderId),
                $returnedQuantities
            );
            $replacementLines = $this->validateReplacementLines($businessId, $replacementIds, $replacementQuantities);
            if ($returnableLines === [] || $replacementLines === []) {
                throw new RuntimeException('An exchange must include at least one returned item and one replacement item.');
            }

            $returnedValue = 0.0;
            foreach ($returnableLines as $line) {
                $returnedValue += (float) $line['unit_price'] * (float) $line['quantity'];
            }
            $replacementValue = array_sum(array_column($replacementLines, 'line_total'));
            $additionalPayment = round($replacementValue - $returnedValue, 4);
            $exchangeNumber = 'EX-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $exchange = $this->db->prepare(
                'INSERT INTO exchanges (business_id,order_id,exchange_number,status,additional_payment)
                 VALUES (:business_id,:order_id,:exchange_number,"requested",:additional_payment)'
            );
            $exchange->execute([
                'business_id' => $businessId,
                'order_id' => $orderId,
                'exchange_number' => $exchangeNumber,
                'additional_payment' => number_format($additionalPayment, 4, '.', ''),
            ]);
            $exchangeId = (int) $this->db->lastInsertId();
            $insert = $this->db->prepare(
                'INSERT INTO exchange_items
                 (exchange_id,direction,order_item_id,variant_id,quantity,unit_price,line_total)
                 VALUES (:exchange_id,:direction,:order_item_id,:variant_id,:quantity,:unit_price,:line_total)'
            );
            foreach ($returnableLines as $line) {
                $lineTotal = round((float) $line['unit_price'] * (float) $line['quantity'], 4);
                $insert->execute([
                    'exchange_id' => $exchangeId,
                    'direction' => 'returned',
                    'order_item_id' => $line['id'],
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => number_format($lineTotal, 4, '.', ''),
                ]);
            }
            foreach ($replacementLines as $line) {
                $insert->execute([
                    'exchange_id' => $exchangeId,
                    'direction' => 'replacement',
                    'order_item_id' => null,
                    'variant_id' => $line['variant_id'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => number_format($line['line_total'], 4, '.', ''),
                ]);
            }
        }, 'Exchange request recorded. Approve it before receiving and inspecting the returned goods.');
    }

    public function updateExchangeStatus(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $exchangeId = filter_var($_POST['exchange_id'] ?? null, FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        if ($exchangeId === false || $exchangeId < 1 || !in_array($status, ['approved', 'rejected'], true)) {
            $this->redirectWithError('Choose a valid exchange action.');
        }

        $this->runTransaction(function () use ($context, $exchangeId, $status): void {
            $exchange = $this->db->prepare(
                'SELECT status FROM exchanges WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $exchange->execute(['id' => $exchangeId, 'business_id' => (int) $context['business']['id']]);
            if ($exchange->fetchColumn() !== 'requested') {
                throw new RuntimeException('Only a requested exchange can be approved or rejected.');
            }
            $this->db->prepare(
                'UPDATE exchanges SET status=:status WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $status,
                'id' => $exchangeId,
                'business_id' => (int) $context['business']['id'],
            ]);
        }, $status === 'approved' ? 'Exchange approved. Receive and inspect items to complete it.' : 'Exchange request rejected.');
    }

    public function completeExchange(): void
    {
        $context = $this->businessContext();
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/returns'));
        }
        $exchangeId = filter_var($_POST['exchange_id'] ?? null, FILTER_VALIDATE_INT);
        $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $inspection = $_POST['inspection_status'] ?? [];
        if ($exchangeId === false || $exchangeId < 1 || $warehouseId === false || $warehouseId < 1 || !is_array($inspection)) {
            $this->redirectWithError('Choose an exchange, warehouse, and inspection results.');
        }

        $this->runTransaction(function () use ($context, $exchangeId, $warehouseId, $inspection): void {
            $businessId = (int) $context['business']['id'];
            $this->assertActiveWarehouse($businessId, $warehouseId);
            $exchange = $this->db->prepare(
                'SELECT e.exchange_number,e.status,o.order_number FROM exchanges e
                 INNER JOIN orders o ON o.id=e.order_id AND o.business_id=e.business_id
                 WHERE e.id=:id AND e.business_id=:business_id FOR UPDATE'
            );
            $exchange->execute(['id' => $exchangeId, 'business_id' => $businessId]);
            $exchangeRow = $exchange->fetch(PDO::FETCH_ASSOC);
            if (!$exchangeRow || $exchangeRow['status'] !== 'approved') {
                throw new RuntimeException('Only an approved exchange can be completed.');
            }
            $items = $this->db->prepare(
                'SELECT id,direction,variant_id,quantity FROM exchange_items
                 WHERE exchange_id=:exchange_id ORDER BY id FOR UPDATE'
            );
            $items->execute(['exchange_id' => $exchangeId]);
            $rows = $items->fetchAll(PDO::FETCH_ASSOC);
            if (!$rows) {
                throw new RuntimeException('This exchange has no item lines.');
            }

            $ledger = new StockLedgerService($this->db);
            foreach ($rows as $item) {
                $itemId = (int) $item['id'];
                if ($item['direction'] === 'replacement') {
                    $ledger->change(
                        $businessId,
                        $warehouseId,
                        (int) $item['variant_id'],
                        '-' . $item['quantity'],
                        'stock_out',
                        'Replacement item sent on ' . $exchangeRow['exchange_number'],
                        (int) $context['user_id'],
                        'exchange',
                        $exchangeId
                    );
                    continue;
                }
                $rawResult = $inspection[$itemId] ?? '';
                if (!is_string($rawResult)) {
                    throw new RuntimeException('Inspection results contain invalid values.');
                }
                $result = $rawResult;
                if (!in_array($result, ['sellable', 'damaged'], true)) {
                    throw new RuntimeException('Inspect every returned exchange item as sellable or damaged.');
                }
                if ($result === 'sellable') {
                    $ledger->change(
                        $businessId,
                        $warehouseId,
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'returned',
                        'Sellable exchange item received on ' . $exchangeRow['exchange_number'],
                        (int) $context['user_id'],
                        'exchange',
                        $exchangeId
                    );
                } else {
                    $ledger->addDamaged(
                        $businessId,
                        $warehouseId,
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'Damaged exchange item received on ' . $exchangeRow['exchange_number'],
                        (int) $context['user_id'],
                        'exchange',
                        $exchangeId
                    );
                }
                $this->db->prepare(
                    'UPDATE exchange_items SET inspection_status=:status WHERE id=:id'
                )->execute(['status' => $result, 'id' => $itemId]);
            }
            $this->db->prepare(
                'UPDATE exchanges SET status="completed" WHERE id=:id AND business_id=:business_id'
            )->execute(['id' => $exchangeId, 'business_id' => $businessId]);
        }, 'Exchange completed and stock movements recorded. Any difference remains a manual payment or refund to settle.');
    }

    private function returnableOrderItems(int $businessId, int $orderId): array
    {
        $statement = $this->db->prepare(
            'SELECT oi.id,oi.variant_id,oi.product_name,oi.sku,oi.variant_description,oi.quantity,oi.line_total,
                    CASE WHEN oi.quantity>0 THEN oi.line_total/oi.quantity ELSE 0 END AS unit_price,
                    COALESCE((
                      SELECT SUM(ri.quantity) FROM return_items ri
                      INNER JOIN returns r ON r.id=ri.return_id
                      WHERE r.business_id=oi.business_id AND r.order_id=oi.order_id
                        AND ri.order_item_id=oi.id AND r.status<>"rejected"
                    ),0)+COALESCE((
                      SELECT SUM(ei.quantity) FROM exchange_items ei
                      INNER JOIN exchanges e ON e.id=ei.exchange_id
                      WHERE e.business_id=oi.business_id AND e.order_id=oi.order_id
                        AND ei.order_item_id=oi.id AND ei.direction="returned" AND e.status<>"rejected"
                    ),0) AS already_returned
             FROM order_items oi
             WHERE oi.business_id=:business_id AND oi.order_id=:order_id
             ORDER BY oi.id'
        );
        $statement->execute(['business_id' => $businessId, 'order_id' => $orderId]);

        return array_values(array_filter(
            $statement->fetchAll(PDO::FETCH_ASSOC),
            static fn (array $item): bool => $item['variant_id'] !== null
                && (float) $item['quantity'] - (float) $item['already_returned'] > 0.0000001
        ));
    }

    private function selectedReturnLines(array $availableLines, array $requestedQuantities): array
    {
        $selected = [];
        foreach ($availableLines as $line) {
            $rawAmount = $requestedQuantities[(int) $line['id']] ?? '0';
            if (!is_scalar($rawAmount)) {
                throw new RuntimeException('Return quantities contain invalid values.');
            }
            $amount = trim((string) $rawAmount);
            if (!$this->isNonNegativeDecimal($amount)) {
                throw new RuntimeException('Return quantities must be zero or a valid positive quantity.');
            }
            $amountValue = (float) $amount;
            $remaining = (float) $line['quantity'] - (float) $line['already_returned'];
            if ($amountValue > $remaining + 0.0000001) {
                throw new RuntimeException('A return quantity cannot exceed the unreturned quantity on its order line.');
            }
            if ($amountValue > 0) {
                $selected[] = [
                    'id' => (int) $line['id'],
                    'variant_id' => (int) $line['variant_id'],
                    'quantity' => $amount,
                    'unit_price' => number_format((float) $line['unit_price'], 4, '.', ''),
                ];
            }
        }

        return $selected;
    }

    private function validateReplacementLines(int $businessId, array $variantIds, array $quantities): array
    {
        $lines = [];
        $seen = [];
        foreach ($variantIds as $index => $rawVariantId) {
            $rawQuantity = $quantities[$index] ?? '';
            if (!is_scalar($rawVariantId) || !is_scalar($rawQuantity)) {
                throw new RuntimeException('Replacement lines contain invalid values.');
            }
            $variantValue = trim((string) $rawVariantId);
            $quantity = trim((string) $rawQuantity);
            if ($variantValue === '' && $quantity === '') {
                continue;
            }
            $variantId = filter_var($variantValue, FILTER_VALIDATE_INT);
            if ($variantId === false || $variantId < 1 || !$this->isPositiveDecimal($quantity)) {
                throw new RuntimeException('Every replacement line needs a valid product and positive quantity.');
            }
            if (isset($seen[$variantId])) {
                throw new RuntimeException('Each replacement variant can appear only once.');
            }
            $seen[$variantId] = true;
            $variant = $this->db->prepare(
                'SELECT pv.selling_price FROM product_variants pv
                 INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
                 WHERE pv.id=:variant_id AND pv.business_id=:business_id
                   AND pv.deleted_at IS NULL AND p.deleted_at IS NULL'
            );
            $variant->execute(['variant_id' => $variantId, 'business_id' => $businessId]);
            $price = $variant->fetchColumn();
            if ($price === false) {
                throw new RuntimeException('A selected replacement variant is unavailable.');
            }
            $unitPrice = (float) $price;
            $lines[] = [
                'variant_id' => $variantId,
                'quantity' => $quantity,
                'unit_price' => number_format($unitPrice, 4, '.', ''),
                'line_total' => round($unitPrice * (float) $quantity, 4),
            ];
        }

        return $lines;
    }

    private function lockDeliveredOrder(int $businessId, int $orderId): array
    {
        $order = $this->db->prepare(
            'SELECT id,order_number,warehouse_id FROM orders
             WHERE id=:id AND business_id=:business_id AND order_status="delivered" AND deleted_at IS NULL FOR UPDATE'
        );
        $order->execute(['id' => $orderId, 'business_id' => $businessId]);
        $row = $order->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Returns and exchanges can only be opened for a delivered order.');
        }

        return $row;
    }

    private function businessContext(): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, 'returns.manage');

        return ['business' => $business, 'user_id' => $userId];
    }

    private function assertActiveWarehouse(int $businessId, int $warehouseId): void
    {
        $warehouse = $this->db->prepare(
            'SELECT 1 FROM warehouses WHERE id=:id AND business_id=:business_id AND status="active"'
        );
        $warehouse->execute(['id' => $warehouseId, 'business_id' => $businessId]);
        if (!$warehouse->fetchColumn()) {
            throw new RuntimeException('Choose an active warehouse belonging to this business.');
        }
    }

    private function isPositiveDecimal(string $value): bool
    {
        return $this->isNonNegativeDecimal($value) && (float) $value > 0;
    }

    private function isNonNegativeDecimal(string $value): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1;
    }

    private function runTransaction(callable $operation, string $success): void
    {
        try {
            $this->db->beginTransaction();
            $operation();
            $this->db->commit();
            $_SESSION['returns_success'] = $success;
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        } catch (RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['returns_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/returns'));
    }

    private function redirectWithError(string $message): never
    {
        $_SESSION['returns_error'] = $message;
        Response::redirect(Url::to('/returns'));
    }

    private function renderPage(string $view, array $data, array $business): void
    {
        $this->render($view, array_merge($data, [
            'business' => $business,
            'authenticated' => true,
        ]));
    }
}
