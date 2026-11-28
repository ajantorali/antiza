<?php
$title = 'Inventory - Antiza';
$activeNav = 'inventory';
$authenticated = true;
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$qty = static fn (mixed $value): string => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.');
$stockGroups=[]; foreach($stockRows as $stockRow){$stockGroups[(int)$stockRow['product_id']][]=$stockRow;}
?>
<main class="content">
  <section class="inventory-hero mb-4"><div><div class="section-kicker">STOCK CONTROL</div><h1 class="h3 fw-bold mb-1">Inventory</h1><p class="text-secondary mb-0">A clear view of what is available, reserved, moving, and running low.</p></div><form method="get" action="<?= $e(\App\Helpers\Url::to('/inventory')) ?>" class="inventory-search"><label class="visually-hidden" for="inventory-search">Search inventory</label><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg><input class="form-control" id="inventory-search" type="search" name="q" value="<?= $e($search) ?>" placeholder="Search product, SKU, warehouse"><button class="btn btn-primary" type="submit">Search</button><?php if ($search !== ''): ?><a class="btn btn-outline-secondary" href="<?= $e(\App\Helpers\Url::to('/inventory')) ?>">Clear</a><?php endif; ?></form></section>
  <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if ($success !== ''): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

  <div class="row g-3 mb-4">
    <?php foreach ([
      'On hand' => $summary['on_hand'] ?? 0,
      'Reserved' => $summary['reserved'] ?? 0,
      'Available' => $summary['available'] ?? 0,
      'Damaged' => $summary['damaged'] ?? 0,
      'Low-stock lines' => $summary['low_stock'] ?? 0,
    ] as $label => $value): ?>
      <div class="col-6 col-lg"><div class="card p-3 h-100"><div class="small text-secondary"><?= $e($label) ?></div><div class="h4 fw-bold mb-0 mt-1"><?= $e($qty($value)) ?></div></div></div>
    <?php endforeach; ?>
  </div>

  <section class="card overflow-hidden mb-4">
    <div class="p-3 p-lg-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div><h2 class="h5 fw-bold mb-1">Warehouses</h2><p class="small text-secondary mb-0">Manage storage locations, optional addresses and the staff member responsible for each site.</p></div>
      <?php if ($can('inventory.adjust')): ?><a class="btn btn-primary" href="#warehouse-create">+ Add warehouse</a><?php endif; ?>
    </div>
    <?php if ($can('inventory.adjust')): ?>
      <form id="warehouse-create" class="p-3 p-lg-4 border-bottom bg-body-tertiary" method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/warehouses')) ?>">
        <?= \App\Helpers\Csrf::input() ?><div class="row g-3 align-items-end">
          <div class="col-md-4"><label class="form-label" for="warehouse-name">Warehouse name</label><input class="form-control" id="warehouse-name" name="name" maxlength="150" required placeholder="e.g. Main warehouse"></div>
          <div class="col-md-3"><label class="form-label" for="warehouse-code">Code</label><input class="form-control text-uppercase" id="warehouse-code" name="code" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9_-]{1,49}" required placeholder="e.g. DHAKA-01"></div>
          <div class="col-md-5"><label class="form-label" for="warehouse-address">Location <span class="text-secondary fw-normal">(optional)</span></label><input class="form-control" id="warehouse-address" name="address" maxlength="2000" placeholder="Address, area or city"></div>
          <div class="col-md-6"><label class="form-label" for="warehouse-manager">Responsible officer <span class="text-secondary fw-normal">(optional)</span></label><select class="form-select" id="warehouse-manager" name="manager_membership_id"><option value="">Not assigned</option><?php foreach ($warehouseStaff as $member): ?><option value="<?= (int) $member['id'] ?>"><?= $e(($member['staff_code'] ?: 'Staff') . ' - ' . $member['name'] . ' (@' . $member['username'] . ')') ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><button class="btn btn-primary" type="submit">Create warehouse</button></div>
        </div>
      </form>
    <?php endif; ?>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Warehouse</th><th>Location</th><th>Responsible officer</th><th>Stock lines</th><th>Status</th><?php if ($can('inventory.adjust')): ?><th>Manage</th><?php endif; ?></tr></thead><tbody>
      <?php foreach ($warehouses as $warehouse): ?>
        <tr><td><div class="fw-semibold"><?= $e($warehouse['name']) ?></div><span class="badge text-bg-light"><?= $e($warehouse['code']) ?></span></td><td><?= $e($warehouse['address'] ?: 'Not added') ?></td><td><?= $e($warehouse['manager_name'] ?: 'Not assigned') ?><?php if (!empty($warehouse['manager_username'])): ?><div class="small text-secondary">@<?= $e($warehouse['manager_username']) ?></div><?php endif; ?></td><td><?= number_format((int) $warehouse['stock_lines']) ?></td><td><span class="badge <?= $warehouse['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $e(ucfirst($warehouse['status'])) ?></span></td>
          <?php if ($can('inventory.adjust')): ?><td><details><summary class="btn btn-sm btn-outline-primary">Edit</summary><form class="card card-body mt-2" method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/warehouses')) ?>" style="min-width:280px;position:absolute;z-index:5;box-shadow:0 8px 24px #18233a24"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="warehouse_id" value="<?= (int) $warehouse['id'] ?>"><label class="form-label small">Name</label><input class="form-control form-control-sm mb-2" name="name" maxlength="150" value="<?= $e($warehouse['name']) ?>" required><label class="form-label small">Code</label><input class="form-control form-control-sm mb-2 text-uppercase" name="code" maxlength="50" pattern="[A-Za-z0-9][A-Za-z0-9_-]{1,49}" value="<?= $e($warehouse['code']) ?>" required><label class="form-label small">Location (optional)</label><textarea class="form-control form-control-sm mb-2" name="address" maxlength="2000" rows="2"><?= $e($warehouse['address'] ?? '') ?></textarea><label class="form-label small">Responsible officer (optional)</label><select class="form-select form-select-sm mb-2" name="manager_membership_id"><option value="">Not assigned</option><?php foreach ($warehouseStaff as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (int) $warehouse['manager_membership_id'] === (int) $member['id'] ? 'selected' : '' ?>><?= $e(($member['staff_code'] ?: 'Staff') . ' - ' . $member['name']) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-primary">Save changes</button></form><form class="mt-2" method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/warehouses/status')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="warehouse_id" value="<?= (int) $warehouse['id'] ?>"><button class="btn btn-sm <?= $warehouse['status'] === 'active' ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= $warehouse['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button></form></details></td><?php endif; ?></tr>
      <?php endforeach; ?>
      <?php if (!$warehouses): ?><tr><td colspan="6" class="text-center text-secondary py-4">No warehouses are configured yet.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>

  <div class="row g-4 align-items-start mb-4">
    <div class="col-xl-6">
      <section class="card p-4 h-100">
        <h2 class="h5 fw-bold">Adjust stock</h2>
        <p class="small text-secondary">Every change is recorded in the stock ledger. Stock-out and damage adjustments cannot use units reserved for orders.</p>
        <?php if (!$activeWarehouses || !$variants): ?>
          <div class="alert alert-light border mb-0">Add an active warehouse and product variant before adjusting stock.</div>
        <?php else: ?>
          <form method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/adjustments')) ?>">
            <?= \App\Helpers\Csrf::input() ?>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label" for="adjust-variant">Product / SKU</label><select class="form-select" id="adjust-variant" name="variant_id" required><option value="">Choose product</option><?php foreach ($variants as $variant): $attrs=json_decode((string)$variant['attribute_combination_json'],true)?:[]; $label=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attrs),array_values($attrs))); ?><option value="<?= (int) $variant['id'] ?>"><?= $e($variant['product_name'] . ($label?' - '.$label:'') . ' / ' . $variant['sku']) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label" for="adjust-warehouse">Warehouse</label><select class="form-select" id="adjust-warehouse" name="warehouse_id" required><option value="">Choose warehouse</option><?php foreach ($activeWarehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>"><?= $e($warehouse['name'] . ' (' . $warehouse['code'] . ')') ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label" for="adjust-type">Movement</label><select class="form-select" id="adjust-type" name="movement_type" required><option value="stock_in">Add stock</option><option value="stock_out">Remove stock</option><option value="damaged">Mark as damaged</option></select></div>
              <div class="col-md-6"><label class="form-label" for="adjust-quantity">Quantity</label><input class="form-control" id="adjust-quantity" name="quantity" type="number" min="0.0001" step="0.0001" required></div>
              <div class="col-12"><label class="form-label" for="adjust-notes">Reason</label><input class="form-control" id="adjust-notes" name="notes" maxlength="500" required placeholder="e.g. Cycle count correction"></div>
              <div class="col-12"><button class="btn btn-primary" type="submit">Save adjustment</button></div>
            </div>
          </form>
        <?php endif; ?>
      </section>
    </div>
    <div class="col-xl-6">
      <section class="card p-4 h-100">
        <h2 class="h5 fw-bold">Transfer stock</h2>
        <p class="small text-secondary">Sending a transfer immediately removes available stock from its source. Receive or cancel it from the transfer list.</p>
        <?php if (count($activeWarehouses) < 2 || !$variants): ?>
          <div class="alert alert-light border mb-0">Two active warehouses and a product variant are required for transfers.</div>
        <?php else: ?>
          <form method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/transfers')) ?>">
            <?= \App\Helpers\Csrf::input() ?>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label" for="transfer-variant">Product / SKU</label><select class="form-select" id="transfer-variant" name="variant_id" required><option value="">Choose product</option><?php foreach ($variants as $variant): $attrs=json_decode((string)$variant['attribute_combination_json'],true)?:[]; $label=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attrs),array_values($attrs))); ?><option value="<?= (int) $variant['id'] ?>"><?= $e($variant['product_name'] . ($label?' - '.$label:'') . ' / ' . $variant['sku']) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label" for="transfer-quantity">Quantity</label><input class="form-control" id="transfer-quantity" name="quantity" type="number" min="0.0001" step="0.0001" required></div>
              <div class="col-md-6"><label class="form-label" for="transfer-source">From warehouse</label><select class="form-select" id="transfer-source" name="from_warehouse_id" required><option value="">Choose source</option><?php foreach ($activeWarehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>"><?= $e($warehouse['name']) ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label" for="transfer-target">To warehouse</label><select class="form-select" id="transfer-target" name="to_warehouse_id" required><option value="">Choose destination</option><?php foreach ($activeWarehouses as $warehouse): ?><option value="<?= (int) $warehouse['id'] ?>"><?= $e($warehouse['name']) ?></option><?php endforeach; ?></select></div>
              <div class="col-12"><label class="form-label" for="transfer-notes">Note (optional)</label><input class="form-control" id="transfer-notes" name="notes" maxlength="500"></div>
              <div class="col-12"><button class="btn btn-outline-primary" type="submit">Send transfer</button></div>
            </div>
          </form>
        <?php endif; ?>
      </section>
    </div>
  </div>

  <section class="card overflow-hidden mb-4">
    <div class="p-3 border-bottom"><h2 class="h5 fw-bold mb-0">Stock by warehouse</h2></div>
    <div class="p-3 vstack gap-2">
      <?php foreach($stockGroups as $productRows): $first=$productRows[0]; $availableTotal=array_sum(array_column($productRows,'available_quantity')); $onHandTotal=array_sum(array_column($productRows,'quantity')); $reservedTotal=array_sum(array_column($productRows,'reserved_quantity')); $lowLines=count(array_filter($productRows,static fn($r)=>(float)$r['available_quantity']<=(float)$r['low_stock_threshold'])); ?>
        <details class="inventory-product-group"><summary class="inventory-product-summary"><span class="inventory-product-heading"><span class="inventory-product-symbol" aria-hidden="true">▦</span><span><strong><?= $e($first['product_name']) ?></strong><small><?= $e($first['product_code'] ?: 'No product code') ?> · <?= count($productRows) ?> stock lines</small></span></span><span class="inventory-product-metrics"><span><small>On hand</small><strong><?= $e($qty($onHandTotal)) ?></strong></span><span><small>Reserved</small><strong><?= $e($qty($reservedTotal)) ?></strong></span><span><small>Available</small><strong><?= $e($qty($availableTotal)) ?></strong></span><?php if($lowLines): ?><span class="inventory-low-pill"><?= number_format($lowLines) ?> low</span><?php else: ?><span class="inventory-ok-pill">Healthy</span><?php endif; ?><span class="inventory-expand-hint">View stock <b>⌄</b></span></span></summary>
          <div class="table-responsive mt-3"><table class="table table-sm align-middle mb-0"><thead class="table-light"><tr><th>Variation / SKU</th><th>Warehouse</th><th>On hand</th><th>Reserved</th><th>Available</th><th>Damaged</th><th>Threshold</th><th>Status</th></tr></thead><tbody>
            <?php foreach($productRows as $row): $isLow=(float)$row['available_quantity'] <= (float)$row['low_stock_threshold']; $attrs=json_decode((string)$row['attribute_combination_json'],true)?:[]; $attributeLabel=implode(' / ',array_map(static fn($k,$v)=>$k.': '.$v,array_keys($attrs),array_values($attrs))); ?>
              <tr><td><div class="fw-semibold"><?= $e($attributeLabel?:$row['sku']) ?></div><div class="small text-secondary"><?= $e($row['sku']) ?></div></td><td><?= $e($row['warehouse_name']) ?></td><td><?= $e($qty($row['quantity'])) ?></td><td><?= $e($qty($row['reserved_quantity'])) ?></td><td class="fw-semibold"><?= $e($qty($row['available_quantity'])) ?></td><td><?= $e($qty($row['damaged_quantity'])) ?></td><td><?= $e($qty($row['low_stock_threshold'])) ?></td><td><span class="badge <?= $isLow?'text-bg-warning':'text-bg-success' ?>"><?= $isLow?'Low stock':'In stock' ?></span></td></tr>
            <?php endforeach; ?>
          </tbody></table></div>
        </details>
      <?php endforeach; ?>
      <?php if(!$stockRows): ?><div class="text-center text-secondary py-5">No stock lines match this search.</div><?php endif; ?>
    </div>
  </section>

  <section class="card overflow-hidden mb-4">
    <div class="p-3 border-bottom"><h2 class="h5 fw-bold mb-0">Warehouse transfers</h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Transfer</th><th>Route</th><th>Items</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($transfers as $transfer): ?>
          <tr>
            <td>#<?= (int) $transfer['id'] ?></td><td><?= $e($transfer['source_name'] . ' → ' . $transfer['target_name']) ?></td>
            <td><div><?= $e($transfer['item_summary'] ?? '—') ?></div><div class="small text-secondary">Total units: <?= $e($qty($transfer['total_quantity'])) ?></div></td>
            <td><span class="badge <?= $transfer['status'] === 'received' ? 'text-bg-success' : ($transfer['status'] === 'in_transit' ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= $e(ucwords(str_replace('_', ' ', $transfer['status']))) ?></span></td>
            <td><?= $e($transfer['created_at']) ?></td>
            <td>
              <?php if ($transfer['status'] === 'in_transit'): ?>
                <form class="d-flex gap-2" method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/transfers/receive')) ?>">
                  <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="transfer_id" value="<?= (int) $transfer['id'] ?>">
                  <button class="btn btn-sm btn-primary" type="submit">Receive</button>
                </form>
                <form class="mt-1" method="post" action="<?= $e(\App\Helpers\Url::to('/inventory/transfers/cancel')) ?>" onsubmit="return confirm('Cancel transfer and restore source stock?')">
                  <?= \App\Helpers\Csrf::input() ?><input type="hidden" name="transfer_id" value="<?= (int) $transfer['id'] ?>">
                  <button class="btn btn-sm btn-outline-secondary" type="submit">Cancel</button>
                </form>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$transfers): ?><tr><td colspan="6" class="text-center text-secondary py-4">No transfers recorded.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="card overflow-hidden">
    <div class="p-3 border-bottom"><h2 class="h5 fw-bold mb-0">Recent stock movements</h2></div>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead class="table-light"><tr><th>Date</th><th>Product / SKU</th><th>Warehouse</th><th>Movement</th><th>Change</th><th>Available after</th><th>Reason</th><th>By</th></tr></thead>
      <tbody>
        <?php foreach ($movements as $movement): ?>
          <tr><td><?= $e($movement['created_at']) ?></td>
            <td><div class="fw-semibold"><?= $e($movement['product_name']) ?></div><div class="small text-secondary"><?= $e($movement['sku']) ?></div></td>
            <td><?= $e($movement['warehouse_name']) ?></td><td><?= $e(ucwords(str_replace('_', ' ', $movement['movement_type']))) ?></td>
            <td><?= $e($qty($movement['quantity_delta'])) ?></td><td><?= $e($qty($movement['balance_after'])) ?></td>
            <td><?= $e($movement['notes'] ?? '—') ?></td><td><?= $e($movement['user_name'] ?? 'System') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$movements): ?><tr><td colspan="8" class="text-center text-secondary py-4">No stock movements recorded.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
