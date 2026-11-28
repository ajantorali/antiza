<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $check = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "businesses" AND COLUMN_NAME = "suspension_reason"'
    );
    $check->execute();
    if (!$check->fetchColumn()) {
        $db->exec('ALTER TABLE businesses ADD COLUMN suspension_reason VARCHAR(500) NULL AFTER status');
    }
};
