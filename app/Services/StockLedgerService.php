<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class StockLedgerService
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function change(
        int $businessId,
        int $warehouseId,
        int $variantId,
        string $delta,
        string $movementType,
        string $notes,
        ?int $userId,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): void {
        $allowedTypes = ['stock_in', 'stock_out', 'adjustment', 'transfer', 'returned', 'sold', 'reserved', 'released'];
        if (!in_array($movementType, $allowedTypes, true) || !$this->isSignedDecimal($delta)) {
            throw new RuntimeException('Invalid stock movement.');
        }
        $change = (float) $delta;
        if (!is_finite($change) || $change === 0.0) {
            throw new RuntimeException('Stock movement quantity must be greater than zero.');
        }

        $level = $this->lockLevel($businessId, $warehouseId, $variantId);
        $quantity = (float) $level['quantity'];
        $reserved = (float) $level['reserved_quantity'];
        $newQuantity = round($quantity + $change, 4);
        if ($newQuantity < $reserved || $newQuantity < 0) {
            throw new RuntimeException('This movement would reduce sellable stock below the quantity already reserved for orders.');
        }

        $this->db->prepare(
            'UPDATE stock_levels SET quantity=:quantity WHERE id=:id AND business_id=:business_id'
        )->execute([
            'quantity' => number_format($newQuantity, 4, '.', ''),
            'id' => $level['id'],
            'business_id' => $businessId,
        ]);
        $this->insertMovement(
            $businessId,
            $warehouseId,
            $variantId,
            $movementType,
            number_format($change, 4, '.', ''),
            $newQuantity - $reserved,
            $notes,
            $userId,
            $referenceType,
            $referenceId
        );
    }

    public function addDamaged(
        int $businessId,
        int $warehouseId,
        int $variantId,
        string $quantity,
        string $notes,
        ?int $userId,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): void {
        if (!$this->isPositiveDecimal($quantity)) {
            throw new RuntimeException('Damaged quantity must be greater than zero.');
        }
        $level = $this->lockLevel($businessId, $warehouseId, $variantId);
        $damaged = round((float) $level['damaged_quantity'] + (float) $quantity, 4);
        $balance = (float) $level['quantity'] - (float) $level['reserved_quantity'];
        $this->db->prepare(
            'UPDATE stock_levels SET damaged_quantity=:damaged WHERE id=:id AND business_id=:business_id'
        )->execute([
            'damaged' => number_format($damaged, 4, '.', ''),
            'id' => $level['id'],
            'business_id' => $businessId,
        ]);
        $this->insertMovement(
            $businessId,
            $warehouseId,
            $variantId,
            'damaged',
            $quantity,
            $balance,
            $notes,
            $userId,
            $referenceType,
            $referenceId
        );
    }

    public function markDamaged(
        int $businessId,
        int $warehouseId,
        int $variantId,
        string $quantity,
        string $notes,
        ?int $userId,
        ?string $referenceType = null,
        ?int $referenceId = null
    ): void {
        if (!$this->isPositiveDecimal($quantity)) {
            throw new RuntimeException('Damaged quantity must be greater than zero.');
        }
        $level = $this->lockLevel($businessId, $warehouseId, $variantId);
        $amount = (float) $quantity;
        $stock = (float) $level['quantity'];
        $reserved = (float) $level['reserved_quantity'];
        if ($stock - $reserved < $amount) {
            throw new RuntimeException('There is not enough unreserved stock to mark that quantity as damaged.');
        }

        $newQuantity = round($stock - $amount, 4);
        $newDamaged = round((float) $level['damaged_quantity'] + $amount, 4);
        $this->db->prepare(
            'UPDATE stock_levels SET quantity=:quantity,damaged_quantity=:damaged
             WHERE id=:id AND business_id=:business_id'
        )->execute([
            'quantity' => number_format($newQuantity, 4, '.', ''),
            'damaged' => number_format($newDamaged, 4, '.', ''),
            'id' => $level['id'],
            'business_id' => $businessId,
        ]);
        $this->insertMovement(
            $businessId,
            $warehouseId,
            $variantId,
            'damaged',
            number_format(-$amount, 4, '.', ''),
            $newQuantity - $reserved,
            $notes,
            $userId,
            $referenceType,
            $referenceId
        );
    }

    private function lockLevel(int $businessId, int $warehouseId, int $variantId): array
    {
        if (!$this->db->inTransaction()) {
            throw new RuntimeException('Stock movements must be recorded inside a database transaction.');
        }
        $valid = $this->db->prepare(
            'SELECT 1 FROM warehouses w
             INNER JOIN product_variants pv ON pv.business_id=w.business_id
             INNER JOIN products p ON p.id=pv.product_id AND p.business_id=pv.business_id
             WHERE w.id=:warehouse_id AND w.business_id=:business_id
               AND pv.id=:variant_id AND pv.business_id=:variant_business_id
               AND pv.deleted_at IS NULL AND p.deleted_at IS NULL
             LIMIT 1'
        );
        $valid->execute([
            'warehouse_id' => $warehouseId,
            'business_id' => $businessId,
            'variant_id' => $variantId,
            'variant_business_id' => $businessId,
        ]);
        if (!$valid->fetchColumn()) {
            throw new RuntimeException('Choose a product variant and warehouse from this business.');
        }

        $this->db->prepare(
            'INSERT IGNORE INTO stock_levels (business_id,warehouse_id,variant_id,quantity)
             VALUES (:business_id,:warehouse_id,:variant_id,0)'
        )->execute([
            'business_id' => $businessId,
            'warehouse_id' => $warehouseId,
            'variant_id' => $variantId,
        ]);
        $level = $this->db->prepare(
            'SELECT id,quantity,reserved_quantity,damaged_quantity FROM stock_levels
             WHERE business_id=:business_id AND warehouse_id=:warehouse_id AND variant_id=:variant_id
             FOR UPDATE'
        );
        $level->execute([
            'business_id' => $businessId,
            'warehouse_id' => $warehouseId,
            'variant_id' => $variantId,
        ]);
        $row = $level->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RuntimeException('Unable to lock the stock level for this movement.');
        }

        return $row;
    }

    private function insertMovement(
        int $businessId,
        int $warehouseId,
        int $variantId,
        string $movementType,
        string $delta,
        float $balance,
        string $notes,
        ?int $userId,
        ?string $referenceType,
        ?int $referenceId
    ): void {
        $this->db->prepare(
            'INSERT INTO stock_movements
             (business_id,warehouse_id,variant_id,movement_type,quantity_delta,balance_after,
              reference_type,reference_id,notes,created_by)
             VALUES (:business_id,:warehouse_id,:variant_id,:movement_type,:delta,:balance,
                     :reference_type,:reference_id,:notes,:created_by)'
        )->execute([
            'business_id' => $businessId,
            'warehouse_id' => $warehouseId,
            'variant_id' => $variantId,
            'movement_type' => $movementType,
            'delta' => $delta,
            'balance' => number_format($balance, 4, '.', ''),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes === '' ? null : $notes,
            'created_by' => $userId,
        ]);
    }

    private function isPositiveDecimal(string $value): bool
    {
        return $this->isSignedDecimal($value) && (float) $value > 0;
    }

    private function isSignedDecimal(string $value): bool
    {
        return preg_match('/^-?(?:0|[1-9][0-9]{0,13})(?:\.[0-9]{1,4})?$/', $value) === 1;
    }
}
