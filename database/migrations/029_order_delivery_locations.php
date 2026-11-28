<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('ALTER TABLE orders
        ADD COLUMN district_name VARCHAR(100) NULL AFTER shipping_address,
        ADD COLUMN upazila_name VARCHAR(100) NULL AFTER district_name');
};
