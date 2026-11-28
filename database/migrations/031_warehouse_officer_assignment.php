<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="warehouses" AND COLUMN_NAME="manager_membership_id"');
    $column->execute();
    if ((int) $column->fetchColumn() === 0) {
        $db->exec('ALTER TABLE warehouses ADD COLUMN manager_membership_id BIGINT UNSIGNED NULL AFTER branch_id');
    }

    $index = $db->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="warehouses" AND INDEX_NAME="idx_warehouse_manager"');
    $index->execute();
    if ((int) $index->fetchColumn() === 0) {
        $db->exec('ALTER TABLE warehouses ADD KEY idx_warehouse_manager (manager_membership_id)');
    }

    $constraint = $db->prepare('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME="warehouses" AND CONSTRAINT_NAME="fk_warehouse_manager"');
    $constraint->execute();
    if ((int) $constraint->fetchColumn() === 0) {
        $db->exec('ALTER TABLE warehouses ADD CONSTRAINT fk_warehouse_manager FOREIGN KEY (manager_membership_id) REFERENCES business_users(id) ON DELETE SET NULL');
    }
};
