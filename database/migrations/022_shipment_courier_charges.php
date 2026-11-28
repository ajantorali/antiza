<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="shipments" AND COLUMN_NAME="courier_charge"'
    );
    $column->execute();
    if (!$column->fetchColumn()) {
        $db->exec('ALTER TABLE shipments ADD COLUMN courier_charge DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER delivery_charge');
    }
};
