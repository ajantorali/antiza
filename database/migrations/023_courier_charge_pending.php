<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare(
        'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="shipments" AND COLUMN_NAME="courier_charge"'
    );
    $column->execute();
    $definition = $column->fetch(PDO::FETCH_ASSOC);
    if (!$definition) {
        $db->exec('ALTER TABLE shipments ADD COLUMN courier_charge DECIMAL(18,4) NULL DEFAULT NULL AFTER delivery_charge');
    } elseif (strtoupper((string) $definition['IS_NULLABLE']) !== 'YES' || $definition['COLUMN_DEFAULT'] !== null) {
        $db->exec('ALTER TABLE shipments MODIFY COLUMN courier_charge DECIMAL(18,4) NULL DEFAULT NULL');
    }
    // The old default value of zero meant "not yet supplied by the courier".
    $db->exec('UPDATE shipments SET courier_charge=NULL WHERE courier_charge=0');

    $webhookColumn = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="courier_webhooks" AND COLUMN_NAME="idempotency_key"'
    );
    $webhookColumn->execute();
    if (!$webhookColumn->fetchColumn()) {
        $db->exec('ALTER TABLE courier_webhooks ADD COLUMN idempotency_key VARCHAR(150) NULL AFTER courier_account_id');
    }
    $webhookIndex = $db->prepare(
        'SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="courier_webhooks" AND INDEX_NAME="uq_courier_webhook_idempotency"'
    );
    $webhookIndex->execute();
    if (!$webhookIndex->fetchColumn()) {
        $db->exec('ALTER TABLE courier_webhooks ADD UNIQUE KEY uq_courier_webhook_idempotency (courier_account_id,idempotency_key)');
    }
};
