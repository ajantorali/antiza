<?php
$title = 'Order desk - Antiza';
$authenticated = true;
$activeNav = 'orders';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$orderStatusOptions = ['pending_stock' => 'Pending stock', 'pending' => 'Pending (all)', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'ready_to_ship' => 'Ready to ship', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'returned' => 'Returned'];
$statusLabel = static function (array $order): string {
    if ($order['order_status'] === 'pending') {
        return 'Pending stock';
    }
    return match ($order['fulfillment_status']) {
        'reserved' => 'Stock reserved',
        'packed' => 'Packed - ready to send',
        'shipped' => 'With courier',
        'delivered' => 'Delivered',
        'returned' => 'Returned',
        'cancelled' => 'Cancelled',
        default => ucwords(str_replace('_', ' ', (string) $order['order_status'])),
    };
};
$statusClass = static fn (array $order): string => match (true) {
    $order['order_status'] === 'pending' => 'pending',
    $order['fulfillment_status'] === 'packed' => 'packed',
    $order['fulfillment_status'] === 'shipped' => 'shipped',
    $order['fulfillment_status'] === 'delivered' => 'delivered',
    in_array($order['fulfillment_status'], ['cancelled', 'returned'], true) => 'closed',
    default => 'reserved',
};
$formatQuantity = static function (mixed $quantity): string {
    $formatted = rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.');
    return str_pad($formatted, 2, '0', STR_PAD_LEFT);
};
?>
<main class="content order-page">
  <section class="order-hero mb-4">
    <div class="order-hero-copy">
      <div class="order-eyebrow">SALES / ORDER DESK</div>
      <h1>Every order, one clear next step.</h1>
      <p>Follow stock, packing and courier dispatch from one calm workspace. Pending orders stay visible until every selected variant is ready.</p>
    </div>
    <div class="order-hero-actions">
      <a class="btn btn-light" href="<?= $e(\App\Helpers\Url::to('/orders/new')) ?>">+ New order</a>
      <a class="btn btn-outline-light" href="<?= $e(\App\Helpers\Url::to('/fulfillment')) ?>">Fulfillment</a>
    </div>
  </section>

  <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if (!empty($success)): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

  <section class="order-metrics mb-4">
    <div class="order-metric pending-metric"><span class="metric-marker"></span><div><small>Waiting for stock</small><strong><?= number_format((int) $metrics['pending']) ?></strong></div></div>
    <div class="order-metric reserved-metric"><span class="metric-marker"></span><div><small>Reserved to pack</small><strong><?= number_format((int) $metrics['reserved']) ?></strong></div></div>
    <div class="order-metric packed-metric"><span class="metric-marker"></span><div><small>Ready for courier</small><strong><?= number_format((int) $metrics['packed']) ?></strong></div></div>
    <div class="order-metric shipped-metric"><span class="metric-marker"></span><div><small>With courier</small><strong><?= number_format((int) $metrics['shipped']) ?></strong></div></div>
  </section>

  <section class="card order-list-card overflow-hidden">
    <div class="order-list-toolbar">
      <div><div class="section-kicker">LIVE WORK QUEUE</div><h2 class="h5 fw-bold mb-0 mt-1">Order management</h2></div>
      <span class="small text-secondary">All matching orders</span>
    </div>
    <form method="get" action="<?= $e(\App\Helpers\Url::to('/orders')) ?>" class="order-filters">
      <input type="hidden" name="per_page" value="<?= (int)$pagination['perPage'] ?>">
      <div class="order-search"><input class="form-control" name="q" value="<?= $e($search ?? '') ?>" placeholder="Search invoice, customer or phone"></div>
      <input class="form-control" type="date" name="from" value="<?= $e($dateFrom ?? '') ?>" aria-label="Orders from date" title="From date">
      <input class="form-control" type="date" name="to" value="<?= $e($dateTo ?? '') ?>" aria-label="Orders to date" title="To date">
      <select class="form-select" name="product_id" aria-label="Filter by product"><option value="0">All products</option><?php foreach ($productOptions ?? [] as $productOption): ?><option value="<?= (int) $productOption['id'] ?>" <?= (int) ($productFilter ?? 0) === (int) $productOption['id'] ? 'selected' : '' ?>><?= $e($productOption['name'] . ($productOption['code'] ? ' · ' . $productOption['code'] : '')) ?></option><?php endforeach; ?></select>
      <select class="form-select" name="status" aria-label="Filter by order status">
        <option value="">All statuses</option>
        <?php foreach ($orderStatusOptions as $status => $label): ?>
          <option value="<?= $e($status) ?>" <?= ($statusFilter ?? '') === $status ? 'selected' : '' ?>><?= $e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="form-select" name="sort" aria-label="Sort orders">
        <option value="newest" <?= ($sort ?? '') === 'newest' ? 'selected' : '' ?>>Newest first</option>
        <option value="oldest" <?= ($sort ?? '') === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
        <option value="total_high" <?= ($sort ?? '') === 'total_high' ? 'selected' : '' ?>>Highest total</option>
        <option value="total_low" <?= ($sort ?? '') === 'total_low' ? 'selected' : '' ?>>Lowest total</option>
        <option value="customer" <?= ($sort ?? '') === 'customer' ? 'selected' : '' ?>>Customer A-Z</option>
      </select>
      <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Apply</button><a class="btn btn-outline-secondary" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>">Clear</a></div>
    </form>

    <div class="table-responsive">
      <table class="table order-table align-middle mb-0">
        <thead><tr><th>Order / invoice</th><th>Product details</th><th>Customer</th><th>Workflow</th><th>Total</th><th>Created</th><th class="text-end">Next action</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $order): ?>
          <tr>
            <td>
              <a class="order-number fw-bold text-decoration-none" href="<?= $e(\App\Helpers\Url::to('/orders/view?id=' . (int) $order['id'])) ?>"><?= $e($order['order_number']) ?></a>
              <div class="small text-secondary mt-1"><?= $order['invoice_number'] ? $e($order['invoice_number']) : 'Invoice not issued' ?> <span class="order-item-count">- <?= number_format((int) $order['item_count']) ?> item<?= (int) $order['item_count'] === 1 ? '' : 's' ?></span></div>
            </td>
            <td class="order-product-details">
              <?php foreach ($order['items'] as $item): ?>
                <div class="order-product-line">
                  <strong><?= $e($item['product_name']) ?></strong>
                  <div class="small fw-semibold mt-1">Total: <?= $e($formatQuantity($item['quantity'])) ?> pcs</div>
                  <?php if (!empty($item['variations'])): ?>
                    <div class="order-variant-list">
                      <?php foreach ($item['variations'] as $variation): ?>
                        <div class="order-variant-row">
                          <span class="order-variant-attributes">
                            <?php if (!empty($variation['attributes'])): ?>
                              <?php foreach ($variation['attributes'] as $label => $value): ?>
                                <span class="order-variant-chip"><span><?= $e($label) ?></span> <?= $e($value) ?></span>
                              <?php endforeach; ?>
                            <?php elseif (!empty($variation['description'])): ?>
                              <span class="order-variant-chip"><?= $e($variation['description']) ?></span>
                            <?php elseif (!empty($variation['sku'])): ?>
                              <span class="order-variant-chip">SKU <?= $e($variation['sku']) ?></span>
                            <?php else: ?>
                              <span class="order-variant-chip order-variant-unspecified">Default variant</span>
                            <?php endif; ?>
                          </span>
                          <span class="order-variant-quantity"><?= $e($formatQuantity($variation['quantity'])) ?> pcs</span>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
              <?php if (!$order['items']): ?><span class="small text-secondary">No product details available</span><?php endif; ?>
            </td>
            <td><strong><?= $e($order['customer_name']) ?></strong><div class="small text-secondary mt-1"><?= $e($order['customer_phone']) ?></div><div class="small mt-1"><span class="text-primary"><?= $e($order['channel_name'] ?? 'No channel') ?></span><?= !empty($order['source_name']) ? ' · '.$e($order['source_name']) : '' ?></div><div class="small text-secondary">Taken by: <?= $e($order['taken_by_name'] ?? 'Unassigned') ?></div></td>
            <td><span class="order-status-pill <?= $e($statusClass($order)) ?>"><span></span><?= $e($statusLabel($order)) ?></span>
              <?php if ($order['consignment_id']): ?><div class="small text-secondary mt-1">CID <?= $e($order['consignment_id']) ?></div><?php endif; ?>
              <?php if ($order['shipment_status'] && $order['fulfillment_status'] === 'shipped'): ?><div class="small text-secondary"><?= $e(ucwords(str_replace('_', ' ', $order['shipment_status']))) ?></div><?php endif; ?>
              <?php if ($order['order_status'] === 'cancelled'): ?><div class="small text-secondary mt-1"><strong>Cancellation note:</strong> <?= $order['cancellation_note'] ? $e($order['cancellation_note']) : 'No note recorded' ?></div><?php endif; ?>
            </td>
            <td><strong><?= $e($business['currency']) ?> <?= number_format((float) $order['total'], 2) ?></strong></td>
            <td class="small text-secondary"><?= $e(substr($order['created_at'], 0, 16)) ?></td>
            <td class="text-end">
              <div class="order-actions">
                <?php if ($order['invoice_id']): ?>
                  <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="<?= $e(\App\Helpers\Url::to('/invoices/print?id=' . (int) $order['invoice_id'])) ?>">Print memo</a>
                <?php else: ?>
                  <form method="post" action="<?= $e(\App\Helpers\Url::to('/invoices')) ?>">
                    <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Create invoice</button>
                  </form>
                <?php endif; ?>
                <?php if (
                    $can('orders.update')
                    &&
                    empty($order['shipment_id'])
                    && in_array($order['order_status'], ['pending', 'confirmed'], true)
                    && in_array($order['fulfillment_status'], ['unfulfilled', 'reserved'], true)
                ): ?>
                  <a class="btn btn-sm btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/orders/edit?id=' . (int) $order['id'])) ?>">Edit order</a>
                <?php endif; ?>
                <?php if (!empty($order['shipment_id']) && ($order['shipment_provider'] ?? '') === 'steadfast'): ?>
                  <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/shipments/sync')) ?>" onsubmit="return confirm('Fetch the latest status from Steadfast for this order?')">
                    <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="shipment_id" value="<?= (int) $order['shipment_id'] ?>">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Sync courier status</button>
                  </form>
                <?php endif; ?>
                <?php if (!empty($order['shipment_id'])): ?>
                  <details class="order-cancel-details">
                    <summary class="btn btn-sm btn-link text-decoration-none">Set courier status</summary>
                    <form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/shipments/status')) ?>" class="order-cancel-form">
                      <?= \App\Helpers\Csrf::input() ?>
                      <input type="hidden" name="shipment_id" value="<?= (int) $order['shipment_id'] ?>">
                      <input type="hidden" name="return_to" value="orders">
                      <label class="form-label small fw-semibold">Status</label>
                      <?php
                        $manualStatuses = ['pending_manual','submitted','picked_up','in_transit','delivered','returned','exchange','cancelled','failed'];
                        $currentShipmentStatus = (string) ($order['shipment_status'] ?? '');
                      ?>
                      <select class="form-select form-select-sm" name="status" required>
                        <?php foreach (['pending_manual','submitted','picked_up','in_transit','delivered','returned','exchange','cancelled','failed','other'] as $manualStatus): ?>
                          <option value="<?= $e($manualStatus) ?>" <?= $currentShipmentStatus === $manualStatus || ($manualStatus === 'other' && !in_array($currentShipmentStatus, $manualStatuses, true)) ? 'selected' : '' ?>><?= $e(ucwords(str_replace('_', ' ', $manualStatus))) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <input class="form-control form-control-sm mt-2" name="custom_status" maxlength="50" value="<?= !in_array($currentShipmentStatus, $manualStatuses, true) ? $e($currentShipmentStatus) : '' ?>" placeholder="Custom status (required for Other)">
                      <textarea class="form-control form-control-sm mt-2" name="note" rows="2" maxlength="1000" placeholder="Optional note / reason"></textarea>
                      <button class="btn btn-sm btn-primary mt-2" type="submit">Save status</button>
                    </form>
                  </details>
                <?php endif; ?>
                <?php if ($order['fulfillment_status'] === 'packed'): ?>
                  <a class="btn btn-sm btn-primary" href="<?= $e(\App\Helpers\Url::to('/fulfillment')) ?>">Open fulfillment</a>
                <?php elseif ($order['order_status'] === 'cancelled' && empty($order['shipment_id'])): ?>
                  <form method="post" action="<?= $e(\App\Helpers\Url::to('/orders/cancel/undo')) ?>" onsubmit="return confirm('Undo cancellation and restore this order? Reserved stock will be restored only if it is still available.')">
                    <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Undo cancel</button>
                  </form>
                <?php elseif (!in_array($order['order_status'], ['shipped','delivered','returned','cancelled'], true)): ?>
                  <details class="order-cancel-details">
                    <summary class="btn btn-sm btn-link text-danger text-decoration-none">Cancel</summary>
                    <form method="post" action="<?= $e(\App\Helpers\Url::to('/orders/status')) ?>" class="order-cancel-form" onsubmit="return confirm('Cancel this order? Any reserved stock will be released.')">
                      <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><input type="hidden" name="order_status" value="cancelled">
                      <label class="form-label small fw-semibold" for="cancel-note-<?= (int) $order['id'] ?>">Cancellation note <span class="text-danger">*</span></label>
                      <textarea class="form-control form-control-sm" id="cancel-note-<?= (int) $order['id'] ?>" name="note" rows="2" maxlength="1000" required placeholder="Why is this order being cancelled?"></textarea>
                      <button class="btn btn-sm btn-danger mt-2" type="submit">Confirm cancellation</button>
                    </form>
                  </details>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="7" class="text-center text-secondary py-5"><strong class="d-block text-dark mb-1">Nothing in the queue yet</strong>Create an order to start the packing flow.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="order-list-footer"><span>Print the memo here, then scan it on the fulfillment page to record packing and dispatch.</span><a href="<?= $e(\App\Helpers\Url::to('/orders/new')) ?>">Create an order <span aria-hidden="true">&rarr;</span></a></div>
    <?php require dirname(__DIR__) . '/partials/pagination.php'; ?>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
