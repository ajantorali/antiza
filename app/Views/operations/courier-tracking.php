<?php
$title = 'Courier tracking - Antiza';
$authenticated = true;
$activeNav = 'courier-tracking';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$currency = (string) ($business['currency'] ?? 'BDT');
$money = static fn (mixed $value): string => number_format((float) $value, 2);
$tabLabels = $tabLabels ?? ['processing' => 'Processing', 'delivered' => 'Delivered', 'returned' => 'Returned', 'hold' => 'Hold', 'cancelled' => 'Cancelled / issue'];
$tabCounts = $tabCounts ?? [];
$filterQuery = ['from' => $from, 'to' => $to, 'courier' => $courierFilter ?: '', 'product_id' => $productFilter ?: '', 'q' => $search];
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><div class="text-primary small fw-bold text-uppercase">DELIVERY OPERATIONS</div><h1 class="h2 fw-bold mb-1">Courier tracking</h1><p class="text-secondary mb-0">Follow parcels after they have been sent to a courier.</p></div>
    <a class="btn btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/shipments')) ?>">Open shipments &amp; tracking</a>
  </div>
  <?php if (($error ?? '') !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if (($success ?? '') !== ''): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>

  <section class="card p-2 mb-3" aria-label="Parcel status tabs"><nav class="nav nav-pills flex-nowrap overflow-auto gap-2">
    <?php foreach ($tabLabels as $key => $label): $tabUrl = \App\Helpers\Url::to('/courier-tracking') . '?' . http_build_query($filterQuery + ['tab' => $key]); ?>
      <a class="nav-link text-nowrap <?= $tab === $key ? 'active' : '' ?>" href="<?= $e($tabUrl) ?>"><?= $e($label) ?><span class="badge ms-1 <?= $tab === $key ? 'text-bg-light' : 'text-bg-secondary' ?>"><?= number_format((int) ($tabCounts[$key] ?? 0)) ?></span></a>
    <?php endforeach; ?>
  </nav></section>

  <section class="card p-3 p-lg-4 mb-4"><form method="get" action="<?= $e(\App\Helpers\Url::to('/courier-tracking')) ?>" class="row g-3 align-items-end">
    <input type="hidden" name="tab" value="<?= $e($tab) ?>">
    <div class="col-6 col-xl-2"><label class="form-label" for="track-from">From date</label><input class="form-control" type="date" id="track-from" name="from" value="<?= $e($from) ?>"></div>
    <div class="col-6 col-xl-2"><label class="form-label" for="track-to">To date</label><input class="form-control" type="date" id="track-to" name="to" value="<?= $e($to) ?>"></div>
    <div class="col-md-6 col-xl-2"><label class="form-label" for="track-courier">Courier</label><select class="form-select" id="track-courier" name="courier"><option value="">All couriers</option><?php foreach ($courierOptions as $option): ?><option value="<?= (int) $option['id'] ?>" <?= (int) $courierFilter === (int) $option['id'] ? 'selected' : '' ?>><?= $e($option['provider_name'] . ' · ' . $option['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6 col-xl-2"><label class="form-label" for="track-product">Product</label><select class="form-select" id="track-product" name="product_id"><option value="">All products</option><?php foreach ($productOptions as $option): ?><option value="<?= (int) $option['id'] ?>" <?= (int) $productFilter === (int) $option['id'] ? 'selected' : '' ?>><?= $e($option['name'] . (!empty($option['code']) ? ' · ' . $option['code'] : '')) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-8 col-xl-3"><label class="form-label" for="track-search">Order, customer, phone or tracking ID</label><input class="form-control" id="track-search" name="q" value="<?= $e($search) ?>" maxlength="120" placeholder="Search parcels"></div>
    <div class="col-md-4 col-xl-1 d-flex gap-2"><button class="btn btn-primary flex-grow-1">Filter</button></div>
    <div class="col-12"><a class="small" href="<?= $e(\App\Helpers\Url::to('/courier-tracking') . '?tab=' . rawurlencode($tab)) ?>">Clear filters</a></div>
  </form></section>

  <section class="card overflow-hidden"><div class="p-3 p-lg-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2"><div><h2 class="h5 fw-bold mb-1"><?= $e($tabLabels[$tab] ?? 'Processing') ?> parcels</h2><div class="small text-secondary">Courier status and parcel details. Select a parcel to review its tracking history.</div></div><span class="badge text-bg-light"><?= number_format((int) ($pagination['totalRows'] ?? 0)) ?> parcels</span></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Parcel / order</th><th>Customer</th><th>Product &amp; variant</th><th>Courier &amp; tracking</th><th>Status / updates</th><th>COD</th><th>Courier charge</th><th>Action</th></tr></thead><tbody>
      <?php foreach ($parcels as $parcel): $events = $eventsByShipment[(int) $parcel['id']] ?? []; ?>
        <tr>
          <td><a class="fw-semibold" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>"><?= $e($parcel['order_number']) ?></a><div class="small text-secondary"><?= $e($parcel['booked_at'] ?? $parcel['created_at']) ?></div></td>
          <td><div class="fw-semibold"><?= $e($parcel['customer_name']) ?></div><div class="small text-secondary"><?= $e($parcel['customer_phone']) ?></div></td>
          <td><div class="small" style="min-width:190px"><?= $e($parcel['product_summary'] ?: 'Product details unavailable') ?></div></td>
          <td><div class="fw-medium"><?= $e(($parcel['provider_name'] ?? 'Courier') . ' · ' . ($parcel['account_name'] ?? 'Account removed')) ?></div><?php if (!empty($parcel['tracking_url'])): ?><a class="small" href="<?= $e($parcel['tracking_url']) ?>" target="_blank" rel="noopener">Open courier tracking</a><?php endif; ?><div class="small text-secondary"><?= $e($parcel['consignment_id'] ?: 'Tracking ID pending') ?></div></td>
          <td><span class="badge text-bg-light"><?= $e(ucwords(str_replace('_', ' ', $parcel['status']))) ?></span><?php if ($events): ?><details class="mt-2"><summary class="small text-primary">History (<?= count($events) ?>)</summary><div class="small mt-2" style="min-width:200px"><?php foreach ($events as $event): ?><div class="border-start border-2 ps-2 mb-2"><strong><?= $e(ucwords(str_replace('_', ' ', $event['status']))) ?></strong><div><?= $e($event['description'] ?? '') ?></div><span class="text-secondary"><?= $e($event['occurred_at']) ?></span></div><?php endforeach; ?></div></details><?php elseif (!empty($parcel['latest_tracking_note'])): ?><div class="small text-secondary mt-1"><?= $e($parcel['latest_tracking_note']) ?></div><?php endif; ?></td>
          <td class="fw-semibold"><?= $e($currency) ?> <?= $money($parcel['cod_amount']) ?></td>
          <td><?php if ($parcel['courier_charge'] !== null): ?><span class="fw-semibold"><?= $e($currency) ?> <?= $money($parcel['courier_charge']) ?></span><?php else: ?><span class="small text-secondary">Awaiting courier data</span><?php endif; ?></td>
          <td><?php if (($parcel['provider_code'] ?? '') === 'steadfast' && !empty($parcel['consignment_id'])): ?><form method="post" action="<?= $e(\App\Helpers\Url::to('/couriers/shipments/sync')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="shipment_id" value="<?= (int) $parcel['id'] ?>"><input type="hidden" name="return_to" value="courier-tracking"><button class="btn btn-sm btn-outline-primary text-nowrap">Sync status</button></form><?php else: ?><span class="small text-secondary">Live sync unavailable</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$parcels): ?><tr><td colspan="8" class="text-center text-secondary py-5">No courier parcels match these filters.</td></tr><?php endif; ?>
    </tbody></table></div><?php $paginationPath = '/courier-tracking'; require dirname(__DIR__) . '/partials/pagination.php'; ?>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
