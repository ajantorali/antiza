<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->query("SHOW COLUMNS FROM shipments LIKE 'manual_status_override'")->fetch(PDO::FETCH_ASSOC);
    if (!$column) {
        $db->exec(
            'ALTER TABLE shipments
             ADD COLUMN manual_status_override TINYINT(1) NOT NULL DEFAULT 0 AFTER status'
        );
    }
};
