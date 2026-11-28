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

final class InventoryController extends Controller
{
    public function index(): void
    {
        $context = $this->businessContext();
        $businessId = (int) $context['business']['id'];
        $search = trim((string) ($_GET['q'] ?? ''));
        $success = (string) ($_SESSION['inventory_success'] ?? '');
        $error = (string) ($_SESSION['inventory_error'] ?? '');
        unset($_SESSION['inventory_success'], $_SESSION['inventory_error']);

        $summary = $this->db->prepare(
            'SELECT COALESCE(SUM(quantity),0) AS on_hand,
                    COALESCE(SUM(reserved_quantity),0) AS reserved,
                    COALESCE(SUM(quantity-reserved_quantity),0) AS available,
                    COALESCE(SUM(damaged_quantity),0) AS damaged,
                    SUM(CASE WHEN quantity-reserved_quantity<=low_stock_threshold THEN 1 ELSE 0 END) AS low_stock
             FROM stock_levels WHERE business_id=:business_id'
        );
        $summary->execute(['business_id' => $businessId]);

        $stock = $this->db->prepare(
            'SELECT w.id AS warehouse_id,w.name AS warehouse_name,
                    pv.id AS variant_id,pv.sku,p.name AS product_name,p.id AS product_id,p.code AS product_code,pv.attribute_combination_json,
                    COALESCE(sl.quantity,0) AS quantity,COALESCE(sl.reserved_quantity,0) AS reserved_quantity,
                    COALESCE(sl.quantity-sl.reserved_quantity,0) AS available_quantity,
                    COALESCE(sl.damaged_quantity,0) AS damaged_quantity,
                    COALESCE(sl.low_stock_threshold,0) AS low_stock_threshold
             FROM warehouses w
             INNER JOIN product_variants pv ON pv.business_id=w.business_id AND pv.deleted_at IS NULL
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id AND p.deleted_at IS NULL
             LEFT JOIN stock_levels sl
               ON sl.business_id=w.business_id AND sl.warehouse_id=w.id AND sl.variant_id=pv.id
             WHERE w.business_id=:business_id
               AND (:search_empty="" OR p.name LIKE :product_search OR pv.sku LIKE :sku_search OR w.name LIKE :warehouse_search)
             ORDER BY p.name,pv.sku,w.name LIMIT 500'
        );
        $like = '%' . $search . '%';
        $stock->execute([
            'business_id' => $businessId,
            'search_empty' => $search,
            'product_search' => $like,
            'sku_search' => $like,
            'warehouse_search' => $like,
        ]);

        $variants = $this->db->prepare(
            'SELECT pv.id,pv.sku,p.name AS product_name,pv.attribute_combination_json
             FROM product_variants pv
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             WHERE pv.business_id=:business_id AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
             ORDER BY p.name,pv.sku'
        );
        $variants->execute(['business_id' => $businessId]);
        $warehouses = $this->db->prepare(
            'SELECT w.id,w.name,w.code,w.address,w.status,w.manager_membership_id,
                    u.name AS manager_name,u.username AS manager_username,
                    (SELECT COUNT(*) FROM stock_levels sl WHERE sl.business_id=w.business_id AND sl.warehouse_id=w.id) AS stock_lines
             FROM warehouses w
             LEFT JOIN business_users bu ON bu.id=w.manager_membership_id AND bu.business_id=w.business_id AND bu.status="active"
             LEFT JOIN users u ON u.id=bu.user_id
             WHERE w.business_id=:business_id ORDER BY (w.status="active") DESC,w.name'
        );
        $warehouses->execute(['business_id' => $businessId]);
        $warehouseRows = $warehouses->fetchAll(PDO::FETCH_ASSOC);
        $activeWarehouses = array_values(array_filter($warehouseRows, static fn (array $warehouse): bool => $warehouse['status'] === 'active'));
        $staff = $this->db->prepare(
            'SELECT bu.id,bu.staff_code,u.name,u.username
             FROM business_users bu INNER JOIN users u ON u.id=bu.user_id
             WHERE bu.business_id=:business_id AND bu.status="active"
             ORDER BY CASE WHEN bu.staff_code="" THEN 1 ELSE 0 END,bu.staff_code,u.name'
        );
        $staff->execute(['business_id' => $businessId]);

        $movements = $this->db->prepare(
            'SELECT sm.id,sm.movement_type,sm.quantity_delta,sm.balance_after,sm.notes,sm.created_at,
                    p.name AS product_name,pv.sku,w.name AS warehouse_name,u.name AS user_name
             FROM stock_movements sm
             INNER JOIN product_variants pv ON pv.id=sm.variant_id
             INNER JOIN products p ON p.id=pv.product_id
             INNER JOIN warehouses w ON w.id=sm.warehouse_id
             LEFT JOIN users u ON u.id=sm.created_by
             WHERE sm.business_id=:business_id ORDER BY sm.id DESC LIMIT 100'
        );
        $movements->execute(['business_id' => $businessId]);

        $transfers = $this->db->prepare(
            'SELECT st.id,st.status,st.notes,st.created_at,source.name AS source_name,target.name AS target_name,
                    COALESCE(SUM(sti.quantity),0) AS total_quantity,
                    GROUP_CONCAT(CONCAT(p.name," / ",pv.sku,": ",sti.quantity) ORDER BY p.name SEPARATOR "; ") AS item_summary
             FROM stock_transfers st
             INNER JOIN warehouses source ON source.id=st.from_warehouse_id
             INNER JOIN warehouses target ON target.id=st.to_warehouse_id
             LEFT JOIN stock_transfer_items sti ON sti.transfer_id=st.id
             LEFT JOIN product_variants pv ON pv.id=sti.variant_id
             LEFT JOIN products p ON p.id=pv.product_id
             WHERE st.business_id=:business_id
             GROUP BY st.id,st.status,st.notes,st.created_at,source.name,target.name
             ORDER BY st.id DESC LIMIT 50'
        );
        $transfers->execute(['business_id' => $businessId]);

        $this->renderPage('operations/inventory', [
            'activeNav' => 'inventory',
            'summary' => $summary->fetch(PDO::FETCH_ASSOC) ?: [],
            'stockRows' => $stock->fetchAll(PDO::FETCH_ASSOC),
            'variants' => $variants->fetchAll(PDO::FETCH_ASSOC),
            'warehouses' => $warehouseRows,
            'activeWarehouses' => $activeWarehouses,
            'warehouseStaff' => $staff->fetchAll(PDO::FETCH_ASSOC),
            'movements' => $movements->fetchAll(PDO::FETCH_ASSOC),
            'transfers' => $transfers->fetchAll(PDO::FETCH_ASSOC),
            'search' => $search,
            'success' => $success,
            'error' => $error,
        ], $context['business']);
    }

    public function saveWarehouse(): void
    {
        $context = $this->businessContext('inventory.adjust');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/inventory'));
        }
        $businessId = (int) $context['business']['id'];
        $id = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $id = $id !== false && $id > 0 ? (int) $id : null;
        $name = trim((string) ($_POST['name'] ?? ''));
        $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $address = trim((string) ($_POST['address'] ?? ''));
        $managerId = filter_var($_POST['manager_membership_id'] ?? '', FILTER_VALIDATE_INT);
        $managerId = $managerId !== false && $managerId > 0 ? (int) $managerId : null;
        if ($name === '' || mb_strlen($name) > 150 || $code === '' || !preg_match('/^[A-Z0-9][A-Z0-9_-]{1,49}$/', $code) || mb_strlen($address) > 2000) {
            $this->redirectWithError('Enter a warehouse name, a code (2-50 letters or numbers), and a valid location.');
        }
        try {
            if ($managerId !== null) {
                $member = $this->db->prepare('SELECT 1 FROM business_users WHERE id=:id AND business_id=:business_id AND status="active"');
                $member->execute(['id' => $managerId, 'business_id' => $businessId]);
                if (!$member->fetchColumn()) {
                    throw new RuntimeException('Choose an active staff member from this business, or leave the officer unassigned.');
                }
            }
            if ($id === null) {
                $insert = $this->db->prepare('INSERT INTO warehouses (business_id,name,code,address,manager_membership_id,status) VALUES (:business_id,:name,:code,:address,:manager_id,"active")');
                $insert->execute(['business_id' => $businessId, 'name' => $name, 'code' => $code, 'address' => $address !== '' ? $address : null, 'manager_id' => $managerId]);
                $_SESSION['inventory_success'] = 'Warehouse created and ready to manage stock.';
            } else {
                $update = $this->db->prepare('UPDATE warehouses SET name=:name,code=:code,address=:address,manager_membership_id=:manager_id WHERE id=:id AND business_id=:business_id');
                $update->execute(['name' => $name, 'code' => $code, 'address' => $address !== '' ? $address : null, 'manager_id' => $managerId, 'id' => $id, 'business_id' => $businessId]);
                if ($update->rowCount() === 0) {
                    $exists = $this->db->prepare('SELECT 1 FROM warehouses WHERE id=:id AND business_id=:business_id');
                    $exists->execute(['id' => $id, 'business_id' => $businessId]);
                    if (!$exists->fetchColumn()) throw new RuntimeException('Warehouse not found in this business.');
                }
                $_SESSION['inventory_success'] = 'Warehouse details updated.';
            }
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                $this->redirectWithError('That warehouse code is already in use. Choose a unique code.');
            }
            throw $error;
        } catch (RuntimeException $error) {
            $this->redirectWithError($error->getMessage());
        }
        Response::redirect(Url::to('/inventory'));
    }

    public function toggleWarehouseStatus(): void
    {
        $context = $this->businessContext('inventory.adjust');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) Response::redirect(Url::to('/inventory'));
        $id = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) $this->redirectWithError('Choose a valid warehouse.');
        $businessId = (int) $context['business']['id'];
        $warehouse = $this->db->prepare('SELECT id,status FROM warehouses WHERE id=:id AND business_id=:business_id');
        $warehouse->execute(['id' => $id, 'business_id' => $businessId]);
        $row = $warehouse->fetch(PDO::FETCH_ASSOC);
        if (!$row) $this->redirectWithError('Warehouse not found in this business.');
        $target = $row['status'] === 'active' ? 'inactive' : 'active';
        if ($target === 'inactive') {
            $activeCount = $this->db->prepare('SELECT COUNT(*) FROM warehouses WHERE business_id=:business_id AND status="active"');
            $activeCount->execute(['business_id' => $businessId]);
            if ((int) $activeCount->fetchColumn() <= 1) $this->redirectWithError('Keep at least one active warehouse so orders and stock operations can continue.');
        }
        $this->db->prepare('UPDATE warehouses SET status=:status WHERE id=:id AND business_id=:business_id')->execute(['status' => $target, 'id' => $id, 'business_id' => $businessId]);
        $_SESSION['inventory_success'] = $target === 'active' ? 'Warehouse activated.' : 'Warehouse deactivated. Its stock and history are retained.';
        Response::redirect(Url::to('/inventory'));
    }

    public function adjust(): void
    {
        $context = $this->businessContext('inventory.adjust');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/inventory'));
        }
        $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = trim((string) ($_POST['quantity'] ?? ''));
        $type = (string) ($_POST['movement_type'] ?? '');
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (
            $warehouseId === false || $warehouseId < 1 || $variantId === false || $variantId < 1
            || !$this->isPositiveDecimal($quantity) || !in_array($type, ['stock_in', 'stock_out', 'damaged'], true)
            || $notes === '' || mb_strlen($notes) > 500
        ) {
            $this->redirectWithError('Enter a valid product, warehouse, quantity, movement type, and reason.');
        }

        $this->runTransaction(function () use ($context, $warehouseId, $variantId, $quantity, $type, $notes): void {
            $businessId = (int) $context['business']['id'];
            $this->assertActiveWarehouse($businessId, $warehouseId);
            $ledger = new StockLedgerService($this->db);
            if ($type === 'damaged') {
                $ledger->markDamaged(
                    $businessId,
                    $warehouseId,
                    $variantId,
                    $quantity,
                    $notes,
                    (int) $context['user_id'],
                    'manual_adjustment'
                );
                return;
            }
            $delta = $type === 'stock_out' ? '-' . $quantity : $quantity;
            $ledger->change(
                $businessId,
                $warehouseId,
                $variantId,
                $delta,
                $type,
                $notes,
                (int) $context['user_id'],
                'manual_adjustment'
            );
        }, 'Inventory adjustment saved.');
    }

    public function createTransfer(): void
    {
        $context = $this->businessContext('inventory.adjust');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/inventory'));
        }
        $sourceId = filter_var($_POST['from_warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $targetId = filter_var($_POST['to_warehouse_id'] ?? null, FILTER_VALIDATE_INT);
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = trim((string) ($_POST['quantity'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if (
            $sourceId === false || $targetId === false || $sourceId < 1 || $targetId < 1
            || $sourceId === $targetId || $variantId === false || $variantId < 1
            || !$this->isPositiveDecimal($quantity) || mb_strlen($notes) > 500
        ) {
            $this->redirectWithError('Choose two different warehouses, a product variant, and a valid quantity.');
        }

        $this->runTransaction(function () use ($context, $sourceId, $targetId, $variantId, $quantity, $notes): void {
            $businessId = (int) $context['business']['id'];
            $this->assertActiveWarehouse($businessId, $sourceId);
            $this->assertActiveWarehouse($businessId, $targetId);
            $transfer = $this->db->prepare(
                'INSERT INTO stock_transfers
                 (business_id,from_warehouse_id,to_warehouse_id,status,notes,created_by)
                 VALUES (:business_id,:source_id,:target_id,"in_transit",:notes,:created_by)'
            );
            $transfer->execute([
                'business_id' => $businessId,
                'source_id' => $sourceId,
                'target_id' => $targetId,
                'notes' => $notes === '' ? null : $notes,
                'created_by' => $context['user_id'],
            ]);
            $transferId = (int) $this->db->lastInsertId();
            $this->db->prepare(
                'INSERT INTO stock_transfer_items (transfer_id,variant_id,quantity)
                 VALUES (:transfer_id,:variant_id,:quantity)'
            )->execute([
                'transfer_id' => $transferId,
                'variant_id' => $variantId,
                'quantity' => $quantity,
            ]);
            (new StockLedgerService($this->db))->change(
                $businessId,
                $sourceId,
                $variantId,
                '-' . $quantity,
                'transfer',
                'Transfer #' . $transferId . ' sent to warehouse #' . $targetId,
                (int) $context['user_id'],
                'stock_transfer',
                $transferId
            );
        }, 'Transfer created. Stock will be added to the destination when it is received.');
    }

    public function receiveTransfer(): void
    {
        $this->changeTransferStatus('received');
    }

    public function cancelTransfer(): void
    {
        $this->changeTransferStatus('cancelled');
    }

    private function changeTransferStatus(string $targetStatus): void
    {
        $context = $this->businessContext('inventory.adjust');
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            Response::redirect(Url::to('/inventory'));
        }
        $transferId = filter_var($_POST['transfer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($transferId === false || $transferId < 1) {
            $this->redirectWithError('Choose a valid stock transfer.');
        }

        $this->runTransaction(function () use ($context, $targetStatus, $transferId): void {
            $businessId = (int) $context['business']['id'];
            $transfer = $this->db->prepare(
                'SELECT id,from_warehouse_id,to_warehouse_id,status FROM stock_transfers
                 WHERE id=:id AND business_id=:business_id FOR UPDATE'
            );
            $transfer->execute(['id' => $transferId, 'business_id' => $businessId]);
            $row = $transfer->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['status'] !== 'in_transit') {
                throw new RuntimeException('Only a transfer that is in transit can be received or cancelled.');
            }
            $items = $this->db->prepare(
                'SELECT variant_id,quantity FROM stock_transfer_items WHERE transfer_id=:transfer_id'
            );
            $items->execute(['transfer_id' => $transferId]);
            $ledger = new StockLedgerService($this->db);
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $item) {
                if ($targetStatus === 'received') {
                    $ledger->change(
                        $businessId,
                        (int) $row['to_warehouse_id'],
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'transfer',
                        'Transfer #' . $transferId . ' received from warehouse #' . $row['from_warehouse_id'],
                        (int) $context['user_id'],
                        'stock_transfer',
                        $transferId
                    );
                } else {
                    $ledger->change(
                        $businessId,
                        (int) $row['from_warehouse_id'],
                        (int) $item['variant_id'],
                        (string) $item['quantity'],
                        'transfer',
                        'Transfer #' . $transferId . ' cancelled',
                        (int) $context['user_id'],
                        'stock_transfer',
                        $transferId
                    );
                }
            }
            $this->db->prepare(
                'UPDATE stock_transfers SET status=:status WHERE id=:id AND business_id=:business_id'
            )->execute([
                'status' => $targetStatus,
                'id' => $transferId,
                'business_id' => $businessId,
            ]);
        }, $targetStatus === 'received' ? 'Transfer received and destination stock updated.' : 'Transfer cancelled and source stock restored.');
    }

    private function businessContext(string $permission = 'inventory.view'): array
    {
        $userId = $this->requireUser();
        $business = $this->tenant->requireBusiness($userId);
        $this->requirePermission($business, $permission);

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
        return preg_match('/^(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1
            && (float) $value > 0;
    }

    private function runTransaction(callable $operation, string $success): void
    {
        try {
            $this->db->beginTransaction();
            $operation();
            $this->db->commit();
            $_SESSION['inventory_success'] = $success;
        } catch (PDOException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        } catch (RuntimeException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $_SESSION['inventory_error'] = $error->getMessage();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
        Response::redirect(Url::to('/inventory'));
    }

    private function redirectWithError(string $message): never
    {
        $_SESSION['inventory_error'] = $message;
        Response::redirect(Url::to('/inventory'));
    }

    private function renderPage(string $view, array $data, array $business): void
    {
        $this->render($view, array_merge($data, [
            'business' => $business,
            'authenticated' => true,
        ]));
    }
}
