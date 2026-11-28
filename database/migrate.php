<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$envFile = $root . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . trim(trim($value), "\"'"));
        }
    }
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$name = getenv('DB_DATABASE') ?: '';
$user = getenv('DB_USERNAME') ?: '';
$password = getenv('DB_PASSWORD') ?: '';
if ($name === '' || $user === '') {
    fwrite(STDERR, "Set DB_DATABASE and DB_USERNAME in .env first.\n");
    exit(1);
}

$db = new PDO(
    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
    $user,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$db->exec("SET time_zone = '+00:00'");
$db->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(190) NOT NULL UNIQUE,
        executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$migration = '001_initial_schema';
$check = $db->prepare('SELECT 1 FROM migrations WHERE migration = :migration');
$check->execute(['migration' => $migration]);
if (!$check->fetchColumn()) {
    $schema = file_get_contents($root . '/database/schema.sql');
    if ($schema === false) {
        throw new RuntimeException('Unable to read database/schema.sql.');
    }
    $statements = preg_split('/;\s*(?:\r?\n|$)/', $schema) ?: [];
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if ($statement !== '') {
            $db->exec($statement);
        }
    }
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $migration]);
}

$galleryMigration = '003_product_gallery';
$check->execute(['migration' => $galleryMigration]);
if (!$check->fetchColumn()) {
    $applyGalleryMigration = require $root . '/database/migrations/003_product_gallery.php';
    $applyGalleryMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $galleryMigration]);
}

$imageSizeMigration = '004_product_image_size';
$check->execute(['migration' => $imageSizeMigration]);
if (!$check->fetchColumn()) {
    $applyImageSizeMigration = require $root . '/database/migrations/004_product_image_size.php';
    $applyImageSizeMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $imageSizeMigration]);
}

$pathaoCourierMigration = '005_pathao_courier_provider';
$check->execute(['migration' => $pathaoCourierMigration]);
if (!$check->fetchColumn()) {
    $applyPathaoCourierMigration = require $root . '/database/migrations/005_pathao_courier_provider.php';
    $applyPathaoCourierMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $pathaoCourierMigration]);
}

$erpOperationsMigration = '006_erp_operations_workflows';
$check->execute(['migration' => $erpOperationsMigration]);
if (!$check->fetchColumn()) {
    $applyERPOperationsMigration = require $root . '/database/migrations/006_erp_operations_workflows.php';
    $applyERPOperationsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $erpOperationsMigration]);
}

$manualCourierStatusMigration = '007_manual_courier_status_override';
$check->execute(['migration' => $manualCourierStatusMigration]);
if (!$check->fetchColumn()) {
    $applyManualCourierStatusMigration = require $root . '/database/migrations/007_manual_courier_status_override.php';
    $applyManualCourierStatusMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $manualCourierStatusMigration]);
}

$supplierLedgersMigration = '008_supplier_ledgers';
$check->execute(['migration' => $supplierLedgersMigration]);
if (!$check->fetchColumn()) {
    $applySupplierLedgersMigration = require $root . '/database/migrations/008_supplier_ledgers.php';
    $applySupplierLedgersMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $supplierLedgersMigration]);
}

$supplierPaymentReceiptsMigration = '009_supplier_payment_receipts';
$check->execute(['migration' => $supplierPaymentReceiptsMigration]);
if (!$check->fetchColumn()) {
    $applySupplierPaymentReceiptsMigration = require $root . '/database/migrations/009_supplier_payment_receipts.php';
    $applySupplierPaymentReceiptsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $supplierPaymentReceiptsMigration]);
}

$tenantStaffRolesMigration = '010_tenant_staff_roles';
$check->execute(['migration' => $tenantStaffRolesMigration]);
if (!$check->fetchColumn()) {
    $applyTenantStaffRolesMigration = require $root . '/database/migrations/010_tenant_staff_roles.php';
    $applyTenantStaffRolesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $tenantStaffRolesMigration]);
}

$courierPermissionMigration = '011_courier_permission';
$check->execute(['migration' => $courierPermissionMigration]);
if (!$check->fetchColumn()) {
    $applyCourierPermissionMigration = require $root . '/database/migrations/011_courier_permission.php';
    $applyCourierPermissionMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $courierPermissionMigration]);
}

$staffIdentityActivityMigration = '012_staff_identity_activity_log';
$check->execute(['migration' => $staffIdentityActivityMigration]);
if (!$check->fetchColumn()) {
    $applyStaffIdentityActivityMigration = require $root . '/database/migrations/012_staff_identity_activity_log.php';
    $applyStaffIdentityActivityMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $staffIdentityActivityMigration]);
}

$salesChannelsMigration = '013_sales_channels';
$check->execute(['migration' => $salesChannelsMigration]);
if (!$check->fetchColumn()) {
    $applySalesChannelsMigration = require $root . '/database/migrations/013_sales_channels.php';
    $applySalesChannelsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $salesChannelsMigration]);
}

$dashboardAccessMigration = '014_dashboard_access_all_roles';
$check->execute(['migration' => $dashboardAccessMigration]);
if (!$check->fetchColumn()) {
    $applyDashboardAccessMigration = require $root . '/database/migrations/014_dashboard_access_all_roles.php';
    $applyDashboardAccessMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $dashboardAccessMigration]);
}

$platformSuperAdminMigration = '015_platform_super_admin';
$check->execute(['migration' => $platformSuperAdminMigration]);
if (!$check->fetchColumn()) {
    $applyPlatformSuperAdminMigration = require $root . '/database/migrations/015_platform_super_admin.php';
    $applyPlatformSuperAdminMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $platformSuperAdminMigration]);
}

$businessSuspensionReasonMigration = '016_business_suspension_reason';
$check->execute(['migration' => $businessSuspensionReasonMigration]);
if (!$check->fetchColumn()) {
    $applyBusinessSuspensionReasonMigration = require $root . '/database/migrations/016_business_suspension_reason.php';
    $applyBusinessSuspensionReasonMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $businessSuspensionReasonMigration]);
}

$subscriptionTiersMigration = '017_subscription_tiers_and_overrides';
$check->execute(['migration' => $subscriptionTiersMigration]);
if (!$check->fetchColumn()) {
    $applySubscriptionTiersMigration = require $root . '/database/migrations/017_subscription_tiers_and_overrides.php';
    $applySubscriptionTiersMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $subscriptionTiersMigration]);
}

$subscriptionStaffLimitsMigration = '018_subscription_staff_limits';
$check->execute(['migration' => $subscriptionStaffLimitsMigration]);
if (!$check->fetchColumn()) {
    $applySubscriptionStaffLimitsMigration = require $root . '/database/migrations/018_subscription_staff_limits.php';
    $applySubscriptionStaffLimitsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $subscriptionStaffLimitsMigration]);
}

$supportTicketRepliesMigration = '019_support_ticket_replies';
$check->execute(['migration' => $supportTicketRepliesMigration]);
if (!$check->fetchColumn()) {
    $applySupportTicketRepliesMigration = require $root . '/database/migrations/019_support_ticket_replies.php';
    $applySupportTicketRepliesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $supportTicketRepliesMigration]);
}

$financeFundsAndPayeesMigration = '020_finance_funds_and_expense_payees';
$check->execute(['migration' => $financeFundsAndPayeesMigration]);
if (!$check->fetchColumn()) {
    $applyFinanceFundsAndPayeesMigration = require $root . '/database/migrations/020_finance_funds_and_expense_payees.php';
    $applyFinanceFundsAndPayeesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $financeFundsAndPayeesMigration]);
}

$subscriptionSupplierLimitsMigration = '021_subscription_supplier_limits';
$check->execute(['migration' => $subscriptionSupplierLimitsMigration]);
if (!$check->fetchColumn()) {
    $applySubscriptionSupplierLimitsMigration = require $root . '/database/migrations/021_subscription_supplier_limits.php';
    $applySubscriptionSupplierLimitsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $subscriptionSupplierLimitsMigration]);
}

$shipmentCourierChargesMigration = '022_shipment_courier_charges';
$check->execute(['migration' => $shipmentCourierChargesMigration]);
if (!$check->fetchColumn()) {
    $applyShipmentCourierChargesMigration = require $root . '/database/migrations/022_shipment_courier_charges.php';
    $applyShipmentCourierChargesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $shipmentCourierChargesMigration]);
}

$courierChargePendingMigration = '023_courier_charge_pending';
$check->execute(['migration' => $courierChargePendingMigration]);
if (!$check->fetchColumn()) {
    $applyCourierChargePendingMigration = require $root . '/database/migrations/023_courier_charge_pending.php';
    $applyCourierChargePendingMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $courierChargePendingMigration]);
}

$subscriptionSalesChannelLimitsMigration = '024_subscription_sales_channel_limits';
$check->execute(['migration' => $subscriptionSalesChannelLimitsMigration]);
if (!$check->fetchColumn()) {
    $applySubscriptionSalesChannelLimitsMigration = require $root . '/database/migrations/024_subscription_sales_channel_limits.php';
    $applySubscriptionSalesChannelLimitsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $subscriptionSalesChannelLimitsMigration]);
}

$courierReconciliationMigration = '025_courier_reconciliation';
$check->execute(['migration' => $courierReconciliationMigration]);
if (!$check->fetchColumn()) {
    $applyCourierReconciliationMigration = require $root . '/database/migrations/025_courier_reconciliation.php';
    $applyCourierReconciliationMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $courierReconciliationMigration]);
}


$businessOrderSequencesMigration = '026_business_order_sequences';
$check->execute(['migration' => $businessOrderSequencesMigration]);
if (!$check->fetchColumn()) {
    $applyBusinessOrderSequencesMigration = require $root . '/database/migrations/026_business_order_sequences.php';
    $applyBusinessOrderSequencesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $businessOrderSequencesMigration]);
}


$courierAccountArchivingMigration = '027_courier_account_archiving';
$check->execute(['migration' => $courierAccountArchivingMigration]);
if (!$check->fetchColumn()) {
    $applyCourierAccountArchivingMigration = require $root . '/database/migrations/027_courier_account_archiving.php';
    $applyCourierAccountArchivingMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $courierAccountArchivingMigration]);
}

$platformSubscriptionInvoicesMigration = '028_platform_subscription_invoices';
$check->execute(['migration' => $platformSubscriptionInvoicesMigration]);
if (!$check->fetchColumn()) {
    $applyPlatformSubscriptionInvoicesMigration = require $root . '/database/migrations/028_platform_subscription_invoices.php';
    $applyPlatformSubscriptionInvoicesMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $platformSubscriptionInvoicesMigration]);
}

$orderDeliveryLocationsMigration = '029_order_delivery_locations';
$check->execute(['migration' => $orderDeliveryLocationsMigration]);
if (!$check->fetchColumn()) {
    $applyOrderDeliveryLocationsMigration = require $root . '/database/migrations/029_order_delivery_locations.php';
    $applyOrderDeliveryLocationsMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $orderDeliveryLocationsMigration]);
}

$invoicePrintTrackingMigration = '030_invoice_print_tracking';
$check->execute(['migration' => $invoicePrintTrackingMigration]);
if (!$check->fetchColumn()) {
    $applyInvoicePrintTrackingMigration = require $root . '/database/migrations/030_invoice_print_tracking.php';
    $applyInvoicePrintTrackingMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $invoicePrintTrackingMigration]);
}

$warehouseOfficerAssignmentMigration = '031_warehouse_officer_assignment';
$check->execute(['migration' => $warehouseOfficerAssignmentMigration]);
if (!$check->fetchColumn()) {
    $applyWarehouseOfficerAssignmentMigration = require $root . '/database/migrations/031_warehouse_officer_assignment.php';
    $applyWarehouseOfficerAssignmentMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $warehouseOfficerAssignmentMigration]);
}

$courierDispatchQueueMigration = '032_courier_dispatch_queue';
$check->execute(['migration' => $courierDispatchQueueMigration]);
if (!$check->fetchColumn()) {
    $applyCourierDispatchQueueMigration = require $root . '/database/migrations/032_courier_dispatch_queue.php';
    $applyCourierDispatchQueueMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $courierDispatchQueueMigration]);
}

$subscriptionTierCapacityMigration = '033_subscription_tier_capacity';
$check->execute(['migration' => $subscriptionTierCapacityMigration]);
if (!$check->fetchColumn()) {
    $applySubscriptionTierCapacityMigration = require $root . '/database/migrations/033_subscription_tier_capacity.php';
    $applySubscriptionTierCapacityMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $subscriptionTierCapacityMigration]);
}

$basicSupplierAllowanceMigration = '034_basic_supplier_allowance';
$check->execute(['migration' => $basicSupplierAllowanceMigration]);
if (!$check->fetchColumn()) {
    $applyBasicSupplierAllowanceMigration = require $root . '/database/migrations/034_basic_supplier_allowance.php';
    $applyBasicSupplierAllowanceMigration($db);
    $record = $db->prepare('INSERT INTO migrations (migration) VALUES (:migration)');
    $record->execute(['migration' => $basicSupplierAllowanceMigration]);
}

fwrite(STDOUT, "Database migrations are up to date.\n");
