<?php
$title = 'Order history - Antiza';
$authenticated = true;
$activeNav = 'orders';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$currency = (string) ($business['currency'] ?? 'BDT');
$money = static fn (mixed $value): string => number_format((float) $value, 2);
$statusLabel = static fn (mixed $value): string => ucwords(str_replace('_', ' ', (string) ($value ?? 'Unknown')));
$orderCanBeEdited = empty($order['shipment_id'])
    && in_array($order['order_status'], ['pending', 'confirmed'], true)
    && in_array($order['fulfillment_status'], ['unfulfilled', 'reserved'], true);
$formatItemSnapshot = static function (array $items) use ($e, $money, $currency): string {
    if ($items === []) return 'No item snapshot';
    $parts = [];
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $label = (string) ($item['product_name'] ?? 'Item');
        if (!empty($item['variant_description'])) $label .= ' (' . $item['variant_description'] . ')';
        $label .= ' x ' . ($item['quantity'] ?? 0) . '  -  ' . $currency . ' ' . $money($item['line_total'] ?? 0);
        $parts[] = $e($label);
    }
    return $parts === [] ? 'No item snapshot' : implode('<br>', $parts);
};
?>
<main class="content order-page order-history-page">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><div class="section-kicker">ORDER RECORD</div><h1 class="h2 fw-bold mb-1">Order <?= $e($order['order_number']) ?></h1><div class="text-secondary"><?= $e($order['customer_name']) ?>  -  <?= $e($order['customer_phone']) ?></div></div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>">Back to orders</a>
      <?php if ($can('orders.update')): ?>
        <?php if ($orderCanBeEdited): ?>
          <a class="btn btn-primary" href="<?= $e(\App\Helpers\Url::to('/orders/edit?id=' . (int) $order['id'])) ?>">Edit order</a>
        <?php else: ?>
          <button class="btn btn-outline-secondary" type="button" disabled title="Only pending or confirmed orders can be edited before packing or courier booking.">Edit unavailable</button>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (!empty($order['invoice_id'])): ?><a class="btn btn-outline-primary" target="_blank" rel="noopener" href="<?= $e(\App\Helpers\Url::to('/invoices/print?id=' . (int) $order['invoice_id'])) ?>">Print memo</a><?php endif; ?>
    </div>
  </div>

  <section class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3"><article class="card p-3 h-100"><div class="small text-secondary">Order status</div><div class="fw-bold fs-5 mt-1"><?= $e($statusLabel($order['order_status'])) ?></div><div class="small text-secondary mt-1">Fulfillment: <?= $e($statusLabel($order['fulfillment_status'])) ?></div></article></div>
    <div class="col-md-6 col-xl-3"><article class="card p-3 h-100"><div class="small text-secondary">Order total</div><div class="fw-bold fs-5 mt-1"><?= $e($currency) ?> <?= $money($order['total']) ?></div><div class="small text-secondary mt-1">Paid <?= $e($currency) ?> <?= $money($order['paid_amount']) ?></div></article></div>
    <div class="col-md-6 col-xl-3"><article class="card p-3 h-100"><div class="small text-secondary">Order source</div><div class="fw-bold mt-1"><?= $e($order['channel_name']) ?></div><div class="small text-secondary mt-1"><?= $e($order['source_name'] ?: 'No source') ?>  -  Taken by <?= $e($order['taken_by_name']) ?></div></article></div>
    <div class="col-md-6 col-xl-3"><article class="card p-3 h-100"><div class="small text-secondary">Courier</div><div class="fw-bold mt-1"><?= $e($order['courier_name'] ?: 'Not dispatched') ?></div><div class="small text-secondary mt-1"><?php if ($order['courier_charge'] !== null): ?>Charge <?= $e($currency) ?> <?= $money($order['courier_charge']) ?><?php else: ?>Charge waiting for courier data<?php endif; ?></div></article></div>
  </section>

  <section class="card p-3 p-lg-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between gap-3"><div><div class="section-kicker">CUSTOMER &amp; DELIVERY</div><h2 class="h5 fw-bold mt-1 mb-2"><?= $e($order['customer_name']) ?></h2><div><?= $e($order['customer_phone']) ?></div><div class="text-secondary mt-1"><?= nl2br($e($order['shipping_address'])) ?></div></div><div class="text-lg-end"><div class="small text-secondary">Invoice</div><div class="fw-semibold"><?= $e($order['invoice_number'] ?: 'Not issued') ?></div><div class="small text-secondary mt-2">Created <?= $e($order['created_at']) ?></div></div></div>
    <hr><h3 class="h6 fw-bold">Products</h3><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Product</th><th>SKU</th><th>Variant</th><th>Qty</th><th>Unit price</th><th class="text-end">Line total</th></tr></thead><tbody><?php foreach ($items as $item): ?><tr><td class="fw-semibold"><?= $e($item['product_name']) ?></td><td><?= $e($item['sku'] ?: '-') ?></td><td><?= $e($item['variant_description'] ?: '-') ?></td><td><?= $e($item['quantity']) ?></td><td><?= $e($currency) ?> <?= $money($item['unit_price']) ?></td><td class="text-end fw-semibold"><?= $e($currency) ?> <?= $money($item['line_total']) ?></td></tr><?php endforeach; ?><?php if (!$items): ?><tr><td colspan="6" class="text-center text-secondary py-4">No order items found.</td></tr><?php endif; ?></tbody></table></div>
  </section>

  <section class="row g-4">
    <div class="col-xl-6"><article class="card h-100 overflow-hidden"><div class="p-4 border-bottom"><div class="section-kicker">COURIER</div><h2 class="h5 fw-bold mt-1 mb-1">Tracking timeline</h2><div class="small text-secondary"><?= $e($order['courier_account_name'] ?: 'No courier account') ?><?php if (!empty($order['consignment_id'])): ?>  -  Consignment <?= $e($order['consignment_id']) ?><?php endif; ?></div><?php if (!empty($order['tracking_url'])): ?><a class="small d-inline-block mt-2" target="_blank" rel="noopener" href="<?= $e($order['tracking_url']) ?>">Open courier tracking page</a><?php endif; ?></div>
      <div class="history-timeline p-4"><?php foreach ($trackingHistory as $event): ?><div class="history-event"><span class="history-dot courier-dot"></span><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= $e($statusLabel($event['status'])) ?></strong><time class="small text-secondary"><?= $e($event['occurred_at']) ?></time></div><div class="small text-secondary mt-1"><?= $e($event['description'] ?: 'Courier status updated') ?></div></div><?php endforeach; ?><?php if (!$trackingHistory): ?><div class="text-secondary small">No courier updates yet. Dispatch or sync the courier to add tracking events.</div><?php endif; ?></div>
    </article></div>
    <div class="col-xl-6"><article class="card h-100 overflow-hidden"><div class="p-4 border-bottom"><div class="section-kicker">WORKSPACE HISTORY</div><h2 class="h5 fw-bold mt-1 mb-1">Status &amp; edits</h2><div class="small text-secondary">Changes and order actions recorded by workspace users.</div></div>
      <div class="history-timeline p-4">
        <?php foreach ($statusHistory as $entry): ?><div class="history-event"><span class="history-dot status-dot"></span><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= $entry['from_status'] ? $e($statusLabel($entry['from_status'])) . ' -> ' : '' ?><?= $e($statusLabel($entry['to_status'])) ?></strong><time class="small text-secondary"><?= $e($entry['created_at']) ?></time></div><div class="small text-secondary mt-1"><?= $e($entry['notes'] ?: 'Order status changed') ?><?php if ($entry['actor_name']): ?>  -  <?= $e($entry['actor_name']) ?><?php endif; ?></div></div><?php endforeach; ?>
        <?php foreach ($activityHistory as $entry): $snapshot = json_decode((string) ($entry['metadata_json'] ?? ''), true); ?><div class="history-event"><span class="history-dot edit-dot"></span><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= $e($entry['summary']) ?></strong><time class="small text-secondary"><?= $e($entry['created_at']) ?></time></div><div class="small text-secondary mt-1"><?= $e($entry['actor_name'] ?: 'System') ?>  -  <?= $e($entry['event_key']) ?></div><?php if ($entry['event_key'] === 'order.updated' && is_array($snapshot)): ?><details class="order-edit-snapshot mt-2"><summary class="small fw-semibold">View before and after</summary><div class="row g-3 mt-1"><div class="col-md-6"><div class="small fw-bold text-secondary mb-1">Before</div><div class="small">Customer: <?= $e($snapshot['before']['customer_name'] ?? '-') ?><br>Phone: <?= $e($snapshot['before']['customer_phone'] ?? '-') ?><br>Address: <?= $e($snapshot['before']['shipping_address'] ?? '-') ?><br>Total: <?= $e($currency) ?> <?= $money($snapshot['before']['total'] ?? 0) ?><br><?= $formatItemSnapshot($snapshot['before']['items'] ?? []) ?></div></div><div class="col-md-6"><div class="small fw-bold text-secondary mb-1">After</div><div class="small">Customer: <?= $e($snapshot['after']['customer_name'] ?? '-') ?><br>Phone: <?= $e($snapshot['after']['customer_phone'] ?? '-') ?><br>Address: <?= $e($snapshot['after']['shipping_address'] ?? '-') ?><br>Total: <?= $e($currency) ?> <?= $money($snapshot['after']['total'] ?? 0) ?><br><?= $formatItemSnapshot($snapshot['after']['items'] ?? []) ?></div></div></div></details><?php endif; ?></div><?php endforeach; ?>
        <?php if (!$statusHistory && !$activityHistory): ?><div class="text-secondary small">No status or edit history is recorded yet.</div><?php endif; ?>
      </div>
    </article></div>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
