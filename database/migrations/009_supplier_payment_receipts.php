<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('ALTER TABLE supplier_ledger_entries
        ADD COLUMN payment_method VARCHAR(50) NULL AFTER calculation_mode,
        ADD COLUMN received_by VARCHAR(150) NULL AFTER payment_method,
        ADD COLUMN receipt_paths JSON NULL AFTER receipt_path');
};
