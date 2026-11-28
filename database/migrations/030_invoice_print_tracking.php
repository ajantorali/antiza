<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('ALTER TABLE invoices
        ADD COLUMN first_printed_at DATETIME NULL AFTER paid_amount,
        ADD COLUMN print_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER first_printed_at');
};
