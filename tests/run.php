<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Helpers\Csrf;
use App\Helpers\Url;
use App\Services\PathaoCourierClient;
use App\Services\SteadfastCourierClient;
use Picqer\Barcode\BarcodeGeneratorSVG;

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
};

$_SERVER['SCRIPT_NAME'] = '/businessflow/public/index.php';
$assert(Url::to('/products') === '/businessflow/public/products', 'URL helper must respect a subdirectory install.');
$_SERVER['SCRIPT_NAME'] = '/index.php';
$assert(Url::to('/login') === '/login', 'URL helper must support a web-root install.');

session_start();
$_SESSION['_csrf_token'] = str_repeat('a', 64);
$assert(Csrf::valid(str_repeat('a', 64)), 'CSRF helper must accept the session token.');
$assert(!Csrf::valid(str_repeat('b', 64)), 'CSRF helper must reject a different token.');
$assert(!Csrf::valid(['invalid']), 'CSRF helper must reject non-string input.');
session_write_close();

$schema = file_get_contents($root . '/database/schema.sql');
$assert(is_string($schema), 'Initial schema must be readable.');
foreach (['users', 'businesses', 'business_users', 'products', 'product_variants', 'variant_images', 'product_images', 'stock_levels', 'stock_movements', 'orders', 'journal_entries'] as $table) {
    $assert((bool) preg_match('/CREATE TABLE ' . preg_quote($table, '/') . '\s*\(/', $schema), "Schema is missing {$table}.");
}
$assert((bool) preg_match('/CREATE TABLE product_variant_attributes\s*\(/', $schema), 'Schema is missing normalized variant attribute links.');
$assert(!preg_match('/\bFLOAT\b|\bDOUBLE\b/i', $schema), 'Money and quantities must not use approximate SQL floating types.');
$assert(str_contains($schema, 'UNIQUE KEY uq_variant_business_sku (business_id, sku)'), 'Variant SKU must be unique within its tenant.');
$assert(str_contains($schema, "order_status ENUM('pending','confirmed'"), 'Order workflow must support pending stock orders.');
$assert(str_contains($schema, "fulfillment_status ENUM('unfulfilled','reserved','packed'"), 'Order workflow must support reservation and packing states.');
$assert(str_contains($schema, 'manual_status_override TINYINT(1) NOT NULL DEFAULT 0'), 'Shipments must persist manual status overrides.');
$assert(str_contains($schema, 'website_url VARCHAR(2048)'), 'Products must be able to store their website URL.');
$assert(str_contains($schema, 'size_name VARCHAR(100) NULL'), 'Product gallery images must support size-specific labels.');
$productView = file_get_contents($root . '/app/Views/products/index.php');
$assert(is_string($productView) && str_contains($productView, 'Edit product') && !str_contains($productView, 'name="images[]"'), 'Product management must remain focused on the product list and edit actions.');
$productForm = file_get_contents($root . '/app/Views/products/form.php');
$assert(is_string($productForm) && str_contains($productForm, 'enctype="multipart/form-data"') && str_contains($productForm, 'name="website_url"'), 'Product create/edit form must support website links and gallery uploads.');
$assert(str_contains($productForm, 'name="color_value_id"') && str_contains($productForm, 'name="size_value_id"'), 'Product images must be assignable to base-unit color and size values.');
$baseUnitsView = file_get_contents($root . '/app/Views/products/base-units.php');
$assert(is_string($baseUnitsView) && str_contains($baseUnitsView, 'Base units') && str_contains($baseUnitsView, 'name="attribute_values"'), 'Base units page must manage reusable variant values.');
$galleryView = file_get_contents($root . '/app/Views/products/gallery.php');
$assert(is_string($galleryView) && str_contains($galleryView, 'data-copy=') && !str_contains($galleryView, '<form'), 'Product gallery must be read-only and offer copyable product details.');
$ordersView = file_get_contents($root . '/app/Views/operations/orders.php');
$ordersController = file_get_contents($root . '/app/Controllers/ERPController.php');
$courierSyncJob = file_get_contents($root . '/app/Jobs/sync_courier_status.php');
$assert(is_string($ordersView) && str_contains($ordersView, 'Product details') && str_contains($ordersView, 'variant_description') && str_contains($ordersView, 'Qty:'), 'Order rows must display the ordered product, variant and quantity.');
$assert(is_string($ordersView) && str_contains($ordersView, 'Edit order') && str_contains($ordersView, 'Sync courier status'), 'The order desk must offer safe order editing and per-shipment courier status sync.');
$assert(is_string($ordersView) && str_contains($ordersView, "'returned','exchange'") && str_contains($ordersView, 'name="custom_status"'), 'The order desk must allow manual exchange and custom courier statuses.');
$assert(is_string($ordersController) && str_contains($ordersController, 'FROM order_items') && str_contains($ordersController, '$orderRow[\'items\']'), 'Order desk must load tenant-scoped line items for its rows.');
$assert(is_string($ordersController) && str_contains($ordersController, 'order_business_id') && str_contains($ordersController, 'shipment_business_id'), 'Order edit lookup must use unique PDO parameter names.');
$assert(is_string($ordersController) && str_contains($ordersController, 'manual_status_override=1') && str_contains($ordersController, 'manual_status_override=0'), 'Manual courier status must pause automatic sync until explicitly synced again.');
$assert(is_string($courierSyncJob) && str_contains($courierSyncJob, 's.manual_status_override=0'), 'Scheduled courier sync must skip shipments with a manual status override.');
$invoiceView = file_get_contents($root . '/app/Views/operations/invoices.php');
$invoicePrintView = file_get_contents($root . '/app/Views/operations/invoice-print.php');
$documentSettingsView = file_get_contents($root . '/app/Views/operations/document-settings.php');
$tenantContext = file_get_contents($root . '/app/Core/TenantContext.php');
$assert(is_string($invoiceView) && str_contains($invoiceView, 'name="invoice_ids[]"') && str_contains($invoiceView, '/invoices/print/bulk'), 'Invoice list must support selecting invoices for batch printing.');
$assert(is_string($invoicePrintView) && str_contains($invoicePrintView, '@page { size: 3in 4in') && str_contains($invoicePrintView, 'value="3x2"') && str_contains($invoicePrintView, '<option value="3x4" selected>') && str_contains($invoicePrintView, 'id="print-width"') && str_contains($invoicePrintView, 'break-after: page') && str_contains($invoicePrintView, '$printData[\'barcodeData\']'), 'Invoice print output must default to 3 by 4 inch resizable barcode stickers.');
$assert(is_string($documentSettingsView) && str_contains($documentSettingsView, 'name="invoice_logo"') && str_contains($documentSettingsView, 'name="system_logo"') && str_contains($documentSettingsView, 'name="pdf_memo"'), 'Document settings must support invoice/workspace logos and reusable PDF memos.');
$assert(is_string($tenantContext) && str_contains($tenantContext, 'b.logo_path'), 'Workspace logo must be available to authenticated tenant pages.');
$assert(is_string($ordersController) && str_contains($ordersController, 'WHERE i.business_id=:business_id AND i.id IN') && str_contains($ordersController, 'function printSelectedInvoices'), 'Batch invoice rendering must validate selected invoice ownership.');

$routes = require $root . '/routes/web.php';
$routePaths = array_column($routes, 'path');
foreach ([
    '/orders/new', '/orders/edit', '/orders/update', '/orders/scan', '/fulfillment', '/orders/cancel/undo',
    '/products/create', '/products/edit', '/products/update', '/product-gallery',
    '/products/images', '/products/images/delete', '/base-units', '/invoices/print/bulk',
    '/settings', '/settings/documents', '/couriers/accounts/pathao', '/couriers/shipments/sync', '/couriers/shipments/status',
    '/inventory', '/inventory/adjustments', '/inventory/transfers',
    '/inventory/transfers/receive', '/inventory/transfers/cancel',
    '/returns', '/returns/status', '/returns/complete', '/returns/exchanges',
    '/returns/exchanges/status', '/returns/exchanges/complete',
    '/suppliers', '/suppliers/status', '/purchases', '/purchases/receive', '/purchases/payments',
] as $path) {
    $assert(in_array($path, $routePaths, true), "Workflow route {$path} must be registered.");
}
$inventoryView = file_get_contents($root . '/app/Views/operations/inventory.php');
$supplierView = file_get_contents($root . '/app/Views/operations/suppliers.php');
$returnsView = file_get_contents($root . '/app/Views/operations/returns.php');
$stockLedger = file_get_contents($root . '/app/Services/StockLedgerService.php');
$operationsMigration = file_get_contents($root . '/database/migrations/006_erp_operations_workflows.php');
$assert(is_string($inventoryView) && str_contains($inventoryView, 'Stock by warehouse') && str_contains($inventoryView, 'Recent stock movements'), 'Inventory must show warehouse-level balances and a movement ledger.');
$assert(is_string($supplierView) && str_contains($supplierView, 'Create purchase order') && str_contains($supplierView, 'Record supplier payment'), 'Supplier management must include purchase and payment workflows.');
$assert(is_string($returnsView) && str_contains($returnsView, 'Request return') && str_contains($returnsView, 'Request exchange') && str_contains($returnsView, 'Receive & inspect'), 'Returns and exchanges must support intake and inspection workflows.');
$assert(is_string($stockLedger) && str_contains($stockLedger, 'FOR UPDATE') && str_contains($stockLedger, 'reserved_quantity') && str_contains($stockLedger, 'inTransaction'), 'Stock movements must lock stock and protect reserved quantities.');
$assert(is_string($operationsMigration) && str_contains($operationsMigration, 'stock_transfer_items') && str_contains($operationsMigration, 'stock_receiving_items') && str_contains($operationsMigration, 'exchange_items'), 'Operations migration must create auditable transfer, receipt, and exchange line tables.');
$assert(is_string($operationsMigration) && str_contains($operationsMigration, 'inventory.view') && str_contains($operationsMigration, 'inventory.adjust'), 'Operations migration must grant admin inventory access alongside the new module permissions.');
$courierView = file_get_contents($root . '/app/Views/operations/couriers.php');
$fulfillmentView = file_get_contents($root . '/app/Views/operations/order-scan.php');
$assert(is_string($courierView) && str_contains($courierView, 'name="client_id"') && str_contains($courierView, 'name="store_id"') && str_contains($courierView, 'keeps its enabled/disabled setting'), 'Courier settings must securely configure Pathao without resetting its toggle.');
$assert(is_string($fulfillmentView) && str_contains($fulfillmentView, '$courierAccounts as $account') && str_contains($fulfillmentView, 'Send via <?= $e($account[\'provider_name\']) ?>'), 'Fulfillment must offer one send option per enabled live courier.');
$assert(str_contains(file_get_contents($root . '/database/migrate.php'), '005_pathao_courier_provider'), 'Existing databases must receive the Pathao live-provider migration.');
$undoRoute = array_values(array_filter($routes, static fn (array $route): bool => $route['path'] === '/orders/cancel/undo'));
$assert(($undoRoute[0]['method'] ?? null) === 'POST' && ($undoRoute[0]['handler'][1] ?? null) === 'undoOrderCancellation', 'Cancellation undo must be handled by its tenant-scoped POST action.');

$barcode = (new BarcodeGeneratorSVG())->getBarcode('INV-20260401-ABC123', BarcodeGeneratorSVG::TYPE_CODE_128, 2, 54);
$assert(str_contains($barcode, '<svg') && str_ends_with(trim($barcode), '</svg>'), 'Invoice barcode must render a valid SVG.');
$assert(str_contains($barcode, 'INV-20260401-ABC123'), 'Invoice barcode must encode the exact invoice number.');

$request = null;
$client = new SteadfastCourierClient(static function (string $url, array $headers, string $body) use (&$request): array {
    $request = ['url' => $url, 'headers' => $headers, 'body' => $body];
    return ['status' => 200, 'body' => '{"status":"success","consignment":{"consignment_id":12345}}'];
});
$booking = $client->createOrder(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    [
        'order_number' => 'ORD-10231',
        'customer_name' => 'Jahid Hasan',
        'customer_phone' => '01712345678',
        'shipping_address' => 'Dhanmondi, Dhaka',
        'total' => 1060,
        'paid_amount' => 60,
        'notes' => 'Leave at reception',
    ]
);
$sentOrder = json_decode($request['body'], true, 512, JSON_THROW_ON_ERROR);
$assert($request['url'] === 'https://portal.packzy.com/api/v1/create_order', 'Steadfast client must use the documented booking endpoint.');
$assert(in_array('Api-Key: sample-key', $request['headers'], true) && in_array('Secret-Key: sample-secret', $request['headers'], true), 'Steadfast client must authenticate with both API headers.');
$assert($sentOrder['invoice'] === 'ORD-10231' && $sentOrder['recipient_address'] === 'Dhanmondi, Dhaka', 'Steadfast booking must use ERP invoice and recipient details.');
$assert((float) $sentOrder['cod_amount'] === 1000.0 && $sentOrder['note'] === 'Leave at reception', 'Steadfast booking must send remaining COD and the ERP order note.');
$assert($booking['consignment_id'] === '12345', 'Steadfast client must return the issued consignment ID.');

$pathaoRequests = [];
$pathaoClient = new PathaoCourierClient(static function (string $url, array $headers, ?string $body) use (&$pathaoRequests): array {
    $pathaoRequests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
    if (str_ends_with($url, '/issue-token')) {
        return ['status' => 200, 'body' => '{"token_type":"Bearer","expires_in":432000,"access_token":"pathao-token"}'];
    }

    return [
        'status' => 200,
        'body' => '{"message":"Order Created Successfully","type":"success","code":200,"data":{"consignment_id":"PTH-123","merchant_order_id":"ORD-123","order_status":"Pending"}}',
    ];
});
$pathaoBooking = $pathaoClient->createOrder(
    [
        'client_id' => 'client-id',
        'client_secret' => 'client-secret',
        'username' => 'merchant@example.com',
        'password' => 'merchant-password',
        'store_id' => '456',
    ],
    [
        'order_number' => 'ORD-123',
        'customer_name' => 'Jahid Hasan',
        'customer_phone' => '+8801712345678',
        'shipping_address' => 'House 10, Dhanmondi, Dhaka',
        'total' => 1060,
        'paid_amount' => 60,
        'notes' => 'Leave at reception',
        'items' => [
            ['product_name' => 'Blue Shirt', 'variant_description' => 'Size L', 'quantity' => 2],
        ],
    ]
);
$pathaoTokenRequest = json_decode($pathaoRequests[0]['body'], true, 512, JSON_THROW_ON_ERROR);
$pathaoOrderRequest = json_decode($pathaoRequests[1]['body'], true, 512, JSON_THROW_ON_ERROR);
$assert($pathaoRequests[0]['url'] === 'https://api-hermes.pathao.com/aladdin/api/v1/issue-token', 'Pathao client must issue an access token before booking.');
$assert($pathaoTokenRequest['grant_type'] === 'password' && $pathaoTokenRequest['username'] === 'merchant@example.com', 'Pathao token request must use the merchant password grant.');
$assert($pathaoRequests[1]['url'] === 'https://api-hermes.pathao.com/aladdin/api/v1/orders', 'Pathao client must use the documented live order endpoint.');
$assert(in_array('Authorization: Bearer pathao-token', $pathaoRequests[1]['headers'], true), 'Pathao order request must use the issued bearer token.');
$assert($pathaoOrderRequest['store_id'] === 456 && $pathaoOrderRequest['recipient_phone'] === '01712345678', 'Pathao booking must send the configured store and a local-format phone number.');
$assert($pathaoOrderRequest['item_quantity'] === 2 && $pathaoOrderRequest['amount_to_collect'] === 1000, 'Pathao booking must send item quantity and remaining COD.');
$assert($pathaoOrderRequest['item_weight'] === '0.50', 'Pathao booking must send the entered parcel weight in kilograms.');
$assert($pathaoOrderRequest['item_description'] === 'Blue Shirt (Size L)' && $pathaoOrderRequest['special_instruction'] === 'Leave at reception', 'Pathao booking must include item details and order notes.');
$assert($pathaoBooking['consignment_id'] === 'PTH-123', 'Pathao booking must return the issued consignment ID.');

$numericBookingClient = new SteadfastCourierClient(static fn (): array => [
    'status' => 200,
    'body' => '{"status":200,"message":"Consignment has been created successfully.","data":{"consignment":{"consignment_id":54321}}}',
]);
$numericBooking = $numericBookingClient->createOrder(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    [
        'order_number' => 'ORD-10232',
        'customer_name' => 'Jahid Hasan',
        'customer_phone' => '01712345678',
        'shipping_address' => 'Dhanmondi, Dhaka',
        'total' => 1060,
    ]
);
$assert($numericBooking['consignment_id'] === '54321', 'A successful Steadfast response with numeric status must retain its consignment ID.');

$statusRequest = null;
$statusClient = new SteadfastCourierClient(static function (string $url, array $headers, ?string $body) use (&$statusRequest): array {
    $statusRequest = ['url' => $url, 'headers' => $headers, 'body' => $body];
    return ['status' => 200, 'body' => '{"status":"success","delivery_status":"delivered"}'];
});
$statusResult = $statusClient->getStatusByInvoice(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    'ORD-10231'
);
$assert($statusRequest['url'] === 'https://portal.packzy.com/api/v1/status_by_invoice/ORD-10231', 'Steadfast status sync must use the documented invoice endpoint.');
$assert($statusRequest['body'] === null && $statusResult['delivery_status'] === 'delivered', 'Steadfast status sync must use GET and return the provider status.');

$numericStatusClient = new SteadfastCourierClient(static fn (): array => [
    'status' => 200,
    'body' => '{"status":200,"data":{"delivery_status":"in_transit"}}',
]);
$numericStatus = $numericStatusClient->getStatusByInvoice(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    'ORD-10232'
);
$assert($numericStatus['delivery_status'] === 'in_transit', 'Steadfast status sync must accept numeric success responses containing a delivery status.');

$consignmentStatusRequest = null;
$consignmentStatusClient = new SteadfastCourierClient(static function (string $url, array $headers, ?string $body) use (&$consignmentStatusRequest): array {
    $consignmentStatusRequest = ['url' => $url, 'body' => $body];
    return ['status' => 200, 'body' => '{"status":"success","data":{"delivery_status":"in_transit"}}'];
});
$consignmentStatus = $consignmentStatusClient->getStatusByConsignmentId(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    'CID/123'
);
$assert($consignmentStatusRequest['url'] === 'https://portal.packzy.com/api/v1/status_by_cid/CID%2F123', 'Steadfast status sync must use the documented consignment endpoint and encode its ID.');
$assert($consignmentStatusRequest['body'] === null && $consignmentStatus['delivery_status'] === 'in_transit', 'Consignment status lookup must return the provider status.');

$returnRequest = null;
$returnClient = new SteadfastCourierClient(static function (string $url, array $headers, ?string $body) use (&$returnRequest): array {
    $returnRequest = ['url' => $url, 'body' => $body];
    return ['status' => 200, 'body' => '{"status":"success","return_status":"cancelled_return_received"}'];
});
$returnResult = $returnClient->getStatusWithReturnByConsignmentId(
    ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
    '12345'
);
$assert($returnRequest['url'] === 'https://portal.packzy.com/api/v1/status_with_return_status_by_cid/12345', 'Steadfast return sync must use the documented consignment endpoint.');
$assert($returnResult['return_status'] === 'cancelled_return_received', 'Steadfast return sync must return the final return status.');

$failedClient = new SteadfastCourierClient(static fn (): array => [
    'status' => 200,
    'body' => '{"status":"error","message":"Invoice already exists"}',
]);
$bookingFailed = false;
try {
    $failedClient->createOrder(
        ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
        [
            'order_number' => 'ORD-10231',
            'customer_name' => 'Jahid Hasan',
            'customer_phone' => '01712345678',
            'shipping_address' => 'Dhanmondi, Dhaka',
            'total' => 1060,
        ]
    );
} catch (RuntimeException $error) {
    $bookingFailed = str_contains($error->getMessage(), 'Invoice already exists');
}
$assert($bookingFailed, 'Steadfast per-order failures in HTTP 200 responses must be reported.');

$numericFailureClient = new SteadfastCourierClient(static fn (): array => [
    'status' => 200,
    'body' => '{"status":200,"message":"Invoice already exists"}',
]);
$numericBookingFailed = false;
try {
    $numericFailureClient->createOrder(
        ['api_key' => 'sample-key', 'api_secret' => 'sample-secret'],
        [
            'order_number' => 'ORD-10232',
            'customer_name' => 'Jahid Hasan',
            'customer_phone' => '01712345678',
            'shipping_address' => 'Dhanmondi, Dhaka',
            'total' => 1060,
        ]
    );
} catch (RuntimeException $error) {
    $numericBookingFailed = str_contains($error->getMessage(), 'Invoice already exists');
}
$assert($numericBookingFailed, 'A numeric HTTP-200 response with a booking failure message must not be treated as success.');

fwrite(STDOUT, "Passed {$checks} foundation checks.\n");
