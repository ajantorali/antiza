<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="courier_accounts" AND COLUMN_NAME="deleted_at"');
    $column->execute();
    if (!$column->fetchColumn()) {
        $db->exec('ALTER TABLE courier_accounts ADD COLUMN deleted_at DATETIME NULL AFTER enabled');
        $db->exec('ALTER TABLE courier_accounts ADD KEY idx_courier_account_business_deleted (business_id,deleted_at)');
    }
};
