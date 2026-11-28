<?php
$title = 'Returns & Exchanges - Antiza';
$activeNav = 'returns';
$authenticated = true;
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (mixed $value): string => number_format((float) $value, 2);
$qty = static fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.');
$statusClass = static fn (string $status): string => in_array($status, ['restocked', 'completed'], true)
    ? 'text-bg-success'
    : (in_array($status, ['requested', 'approved', 'inspecting'], true) ? 'text-bg-warning' : 'text-bg-secondary');
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><div class="h3 fw-bold mb-1">Returns & Exchanges</div><div class="text-secondary">Review delivered-order requests, inspect received goods, and keep stock movements auditable.</div></div>
    <a class="btn btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/inventory')) ?>">View inventory</a>
  </div>
  <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if ($success !== ''): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>
  <div class="alert alert-info">Refunds and exchange differences are recorded for manual settlement only. This page does not send or receive money.</div>

  <section class="card p-4 mb-4">
    <h2 class="h5 fw-bold">Start a return or exchange</h2>
    <p class="small text-secondary">Only delivered orders are eligible. Select an order to review unreturned quantities.</p>
    <form method="get" action="<?= $e(\App\Helpers\Url::to('/returns')) ?>" class="row g-2">
      <div class="col-md-8"><label class="form-label" for="return-order">Delivered order</label><select class="form-select" id="return-order" name="order_id" required><option value="">Choose order</option><?php foreach ($orders as $order): ?><option value="<?= (int) $order['id'] ?>" <?= (int) ($selectedOrder['id'] ?? 0) === (int) $order['id'] ? 'selected' : '' ?>><?= $e($order['order_number'] . ' — ' . $order['customer_name'] . ' — ' . $business['currency'] . ' ' . $money($order['total'])) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4 d-flex align-items-end"><button class="btn btn-outline-primary w-100" type="submit">Load order items</button></div>
    </form>

    <?php if ($selectedOrder): ?>
      <div class="small text-secondary mt-3">Order <strong><?= $e($selectedOrder['order_number']) ?></strong> · <?= $e($selectedOrder['customer_name']) ?></div>
      <?php if (!$returnableItems): ?>
        <div class="alert alert-light border mt-3 mb-0">All variant quantities on this order have already been returned or exchanged.</div>
      <?php else: ?>
        <div class="row g-4 mt-1">
          <div class="col-xl-6">
            <section class="border rounded p-3 h-100">
              <h3 class="h6 fw-bold">Request return</h3>
              <form method="post" action="<?= $e(\App\Helpers\Url::to('/returns')) ?>">
                <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id'] ?>">
                <div class="table-responsive"><table class="table table-sm align-middle">
                  <thead><tr><th>Item</th><th>Available</th><th>Return qty</th></tr></thead><tbody>
                    <?php foreach ($returnableItems as $item): $remaining = max(0, (float) $item['quantity'] - (float) $item['already_returned']); ?>
                      <tr><td><div class="fw-semibold"><?= $e($item['product_name']) ?></div><div class="small text-secondary"><?= $e($item['sku'] . ($item['variant_description'] ? ' · ' . $item['variant_description'] : '')) ?></div></td>
                        <td><?= $e($qty($remaining)) ?></td>
                        <td><input class="form-control form-control-sm" type="number" name="item_quantities[<?= (int) $item['id'] ?>]" min="0" max="<?= $e($remaining) ?>" step="0.0001" value="0" aria-label="Return quantity for <?= $e($item['product_name']) ?>"></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table></div>
                <label class="form-label" for="return-refund">Refund amount to record</label><input class="form-control mb-3" id="return-refund" name="refund_amount" type="number" min="0" step="0.0001" value="0" required>
                <label class="form-label" for="return-reason">Reason</label><textarea class="form-control mb-3" id="return-reason" name="reason" rows="2" maxlength="2000" required></textarea>
                <button class="btn btn-primary" type="submit">Create return request</button>
              </form>
            </section>
          </div>
          <div class="col-xl-6">
            <section class="border rounded p-3 h-100">
              <h3 class="h6 fw-bold">Request exchange</h3>
              <form method="post" action="<?= $e(\App\Helpers\Url::to('/returns/exchanges')) ?>">
                <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id'] ?>">
                <div class="small text-secondary mb-2">Select the items coming back, then add replacement variants. The price difference is recorded as amount due or refund owed.</div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                  <thead><tr><th>Returned item</th><th>Available</th><th>Qty</th></tr></thead><tbody>
                    <?php foreach ($returnableItems as $item): $remaining = max(0, (float) $item['quantity'] - (float) $item['already_returned']); ?>
                      <tr><td><?= $e($item['product_name'] . ' / ' . $item['sku']) ?></td><td><?= $e($qty($remaining)) ?></td>
                        <td><input class="form-control form-control-sm" type="number" name="returned_quantities[<?= (int) $item['id'] ?>]" min="0" max="<?= $e($remaining) ?>" step="0.0001" value="0"></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table></div>
                <div class="fw-semibold small mb-2">Replacement items</div>
                <div id="replacement-lines">
                  <div class="replacement-line row g-2 mb-2">
                    <div class="col-7"><select class="form-select form-select-sm" name="replacement_variant_ids[]" required><option value="">Choose replacement</option><?php foreach ($variants as $variant): ?><option value="<?= (int) $variant['id'] ?>"><?= $e($variant['product_name'] . ' / ' . $variant['sku'] . ' / ' . $business['currency'] . ' ' . $money($variant['selling_price'])) ?></option><?php endforeach; ?></select></div>
                    <div class="col-3"><input class="form-control form-control-sm" type="number" name="replacement_quantities[]" min="0.0001" step="0.0001" placeholder="Qty"></div>
                    <div class="col-2"><button class="btn btn-sm btn-outline-secondary remove-replacement" type="button" aria-label="Remove replacement line">×</button></div>
                  </div>
                </div>
                <template id="replacement-template">
                  <div class="replacement-line row g-2 mb-2">
                    <div class="col-7"><select class="form-select form-select-sm" name="replacement_variant_ids[]" required><option value="">Choose replacement</option><?php foreach ($variants as $variant): ?><option value="<?= (int) $variant['id'] ?>"><?= $e($variant['product_name'] . ' / ' . $variant['sku'] . ' / ' . $business['currency'] . ' ' . $money($variant['selling_price'])) ?></option><?php endforeach; ?></select></div>
                    <div class="col-3"><input class="form-control form-control-sm" type="number" name="replacement_quantities[]" min="0.0001" step="0.0001" placeholder="Qty"></div>
                    <div class="col-2"><button class="btn btn-sm btn-outline-secondary remove-replacement" type="button" aria-label="Remove replacement line">×</button></div>
                  </div>
                </template>
                <button class="btn btn-sm btn-outline-primary mb-3" type="button" id="add-replacement">Add replacement</button>
                <div><button class="btn btn-outline-primary" type="submit">Create exchange request</button></div>
              </form>
            </section>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card overflow-hidden mb-4">
    <div class="p-3 border-bottom"><h2 class="h5 fw-bold mb-0">Return requests</h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Return</th><th>Order / customer</th><th>Items</th><th>Refund recorded</th><th>Status / action</th></tr></thead>
      <tbody>
        <?php foreach ($returns as $return): ?>
          <tr>
            <td><div class="fw-semibold"><?= $e($return['return_number']) ?></div><div class="small text-secondary"><?= $e($return['created_at']) ?></div></td>
            <td><div><?= $e($return['order_number']) ?></div><div class="small text-secondary"><?= $e($return['customer_name']) ?></div></td>
            <td><details><summary><?= $e($qty($return['item_quantity'])) ?> units / <?= (int) $return['line_count'] ?> lines</summary><ul class="small mb-0 mt-2"><?php foreach ($returnItemsById[(int) $return['id']] ?? [] as $item): ?><li><?= $e($item['product_name'] ?? 'Item') ?> / <?= $e($item['sku'] ?? '—') ?> · <?= $e($qty($item['quantity'])) ?> · <?= $e(ucwords($item['inspection_status'])) ?></li><?php endforeach; ?></ul></details><div class="small text-secondary mt-1"><?= $e($return['reason'] ?? '') ?></div></td>
            <td><?= $e($business['currency']) ?> <?= $money($return['refund_amount']) ?><div class="small text-secondary">manual settlement</div></td>
            <td><span class="badge <?= $statusClass($return['status']) ?>"><?= $e(ucwords(str_replace('_', ' ', $return['status']))) ?></span>
              <?php if ($return['status'] === 'requested'): ?>
                <div class="d-flex flex-wrap gap-1 mt-2"><?php foreach (['approved' => 'Approve', 'rejected' => 'Reject'] as $status => $label): ?>
                  <form method="post" action="<?= $e(\App\Helpers\Url::to('/returns/status')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="return_id" value="<?= (int) $return['id'] ?>"><input type="hidden" name="status" value="<?= $e($status) ?>"><button class="btn btn-sm <?= $status === 'approved' ? 'btn-primary' : 'btn-outline-secondary' ?>" type="submit"><?= $e($label) ?></button></form>
                <?php endforeach; ?></div>
              <?php elseif ($return['status'] === 'approved' && !empty($warehouses)): ?>
                <details class="mt-2"><summary class="small text-primary" role="button">Receive & inspect</summary>
                  <form class="p-2 mt-2 border rounded" method="post" action="<?= $e(\App\Helpers\Url::to('/returns/complete')) ?>">
                    <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="return_id" value="<?= (int) $return['id'] ?>">
                    <label class="form-label small" for="return-warehouse-<?= (int) $return['id'] ?>">Receiving warehouse</label>
                    <select class="form-select form-select-sm mb-2" id="return-warehouse-<?= (int) $return['id'] ?>" name="warehouse_id" required><option value="">Choose warehouse</option><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>"><?= $e($warehouse['name']) ?></option><?php endforeach; ?></select>
                    <?php foreach ($returnItemsById[(int) $return['id']] ?? [] as $item): ?>
                      <label class="form-label small" for="return-inspection-<?= (int) $item['id'] ?>"><?= $e(($item['product_name'] ?? 'Item') . ' · ' . $qty($item['quantity'])) ?></label>
                      <select class="form-select form-select-sm mb-2" id="return-inspection-<?= (int) $item['id'] ?>" name="inspection_status[<?= (int) $item['id'] ?>]" required><option value="">Inspect condition</option><option value="sellable">Sellable - restock</option><option value="damaged">Damaged - hold separately</option></select>
                    <?php endforeach; ?>
                    <button class="btn btn-sm btn-primary" type="submit">Complete inspection</button>
                  </form>
                </details>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$returns): ?><tr><td colspan="5" class="text-center text-secondary py-5">No return requests recorded.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="card overflow-hidden">
    <div class="p-3 border-bottom"><h2 class="h5 fw-bold mb-0">Exchange requests</h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Exchange</th><th>Original order</th><th>Items</th><th>Difference</th><th>Status / action</th></tr></thead>
      <tbody>
        <?php foreach ($exchanges as $exchange): $exchangeLines = $exchangeItemsById[(int) $exchange['id']] ?? []; ?>
          <tr>
            <td><div class="fw-semibold"><?= $e($exchange['exchange_number']) ?></div><div class="small text-secondary"><?= $e($exchange['created_at']) ?></div></td>
            <td><div><?= $e($exchange['order_number']) ?></div><div class="small text-secondary"><?= $e($exchange['customer_name']) ?></div></td>
            <td><details><summary><?= (int) $exchange['line_count'] ?> lines</summary><ul class="small mb-0 mt-2"><?php foreach ($exchangeLines as $item): ?><li><?= $e(ucfirst($item['direction'])) ?>: <?= $e($item['original_name'] ?? $item['product_name']) ?> / <?= $e($item['sku']) ?> · <?= $e($qty($item['quantity'])) ?><?php if ($item['inspection_status'] !== 'pending'): ?> · <?= $e($item['inspection_status']) ?><?php endif; ?></li><?php endforeach; ?></ul></details></td>
            <td class="<?= (float) $exchange['additional_payment'] < 0 ? 'text-success' : '' ?>">
              <?php if ((float) $exchange['additional_payment'] > 0): ?>Customer due:<?php elseif ((float) $exchange['additional_payment'] < 0): ?>Refund owed:<?php else: ?>Even exchange:<?php endif; ?>
              <?= $e($business['currency']) ?> <?= $money(abs((float) $exchange['additional_payment'])) ?>
            </td>
            <td><span class="badge <?= $statusClass($exchange['status']) ?>"><?= $e(ucwords(str_replace('_', ' ', $exchange['status']))) ?></span>
              <?php if ($exchange['status'] === 'requested'): ?>
                <div class="d-flex flex-wrap gap-1 mt-2"><?php foreach (['approved' => 'Approve', 'rejected' => 'Reject'] as $status => $label): ?>
                  <form method="post" action="<?= $e(\App\Helpers\Url::to('/returns/exchanges/status')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>"><input type="hidden" name="status" value="<?= $e($status) ?>"><button class="btn btn-sm <?= $status === 'approved' ? 'btn-primary' : 'btn-outline-secondary' ?>" type="submit"><?= $e($label) ?></button></form>
                <?php endforeach; ?></div>
              <?php elseif ($exchange['status'] === 'approved' && !empty($warehouses)): ?>
                <details class="mt-2"><summary class="small text-primary" role="button">Receive & complete</summary>
                  <form class="p-2 mt-2 border rounded" method="post" action="<?= $e(\App\Helpers\Url::to('/returns/exchanges/complete')) ?>">
                    <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="exchange_id" value="<?= (int) $exchange['id'] ?>">
                    <label class="form-label small" for="exchange-warehouse-<?= (int) $exchange['id'] ?>">Warehouse for returned and replacement items</label>
                    <select class="form-select form-select-sm mb-2" id="exchange-warehouse-<?= (int) $exchange['id'] ?>" name="warehouse_id" required><option value="">Choose warehouse</option><?php foreach ($warehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>"><?= $e($warehouse['name']) ?></option><?php endforeach; ?></select>
                    <?php foreach ($exchangeLines as $item): if ($item['direction'] === 'returned'): ?>
                      <label class="form-label small" for="exchange-inspection-<?= (int) $item['id'] ?>"><?= $e(($item['original_name'] ?? 'Returned item') . ' · ' . $qty($item['quantity'])) ?></label>
                      <select class="form-select form-select-sm mb-2" id="exchange-inspection-<?= (int) $item['id'] ?>" name="inspection_status[<?= (int) $item['id'] ?>]" required><option value="">Inspect condition</option><option value="sellable">Sellable - restock</option><option value="damaged">Damaged - hold separately</option></select>
                    <?php endif; endforeach; ?>
                    <button class="btn btn-sm btn-primary" type="submit">Complete exchange</button>
                  </form>
                </details>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$exchanges): ?><tr><td colspan="5" class="text-center text-secondary py-5">No exchange requests recorded.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</main>
<script>
(() => {
  const rows = document.getElementById('replacement-lines');
  const template = document.getElementById('replacement-template');
  const addButton = document.getElementById('add-replacement');
  if (!rows || !template || !addButton) return;
  addButton.addEventListener('click', () => rows.appendChild(template.content.cloneNode(true)));
  rows.addEventListener('click', event => {
    const button = event.target.closest('.remove-replacement');
    if (button && rows.querySelectorAll('.replacement-line').length > 1) button.closest('.replacement-line').remove();
  });
})();
</script>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
