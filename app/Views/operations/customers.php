<?php
use App\Helpers\Url;
$title = 'Customers - Antiza';
$authenticated = true;
$activeNav = 'customers';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (mixed $value): string => number_format((float) $value, 2);
$pageLink = static function (int $targetPage) use ($search, $segment): string {
    $query = ['page' => $targetPage];
    if ($search !== '') $query['q'] = $search;
    if ($segment !== '') $query['segment'] = $segment;
    return Url::to('/customers?' . http_build_query($query));
};
?>
<main class="content customer-page">
  <header class="customer-hero mb-4">
    <div><div class="section-kicker">CUSTOMER RELATIONSHIPS</div><h1 class="h3 fw-bold mb-1">Customers</h1><p class="mb-0">Find repeat buyers, recognize your loyal customers, and review their order activity.</p></div>
    <div class="customer-hero-mark" aria-hidden="true">♙</div>
  </header>
  <section class="customer-stats mb-4" aria-label="Customer segments">
    <?php foreach ([['All customers','total_customers','all','People'],['Repeat buyers','repeat_customers','repeat','2+ orders'],['3–4 orders','three_four_customers','three_four','Growing loyalty'],['Royal customers','royal_customers','royal','5+ orders']] as [$label,$key,$filter,$caption]): ?>
      <a class="customer-stat <?= $segment === $filter || ($filter === 'all' && $segment === '') ? 'selected' : '' ?>" href="<?= $e(Url::to('/customers' . ($filter === 'all' ? '' : '?segment=' . rawurlencode($filter)))) ?>"><span><?= $e($label) ?></span><strong><?= number_format((int) ($summary[$key] ?? 0)) ?></strong><small><?= $e($caption) ?></small></a>
    <?php endforeach; ?>
  </section>
  <section class="card customer-list-card overflow-hidden">
    <div class="customer-list-heading"><div><h2 class="h5 fw-bold mb-1">Customer directory</h2><p class="small text-secondary mb-0">Royal customers are ranked by order activity and lifetime value.</p></div><span class="badge rounded-pill text-bg-light"><?= number_format((int) ($pagination['totalRows'] ?? 0)) ?> records</span></div>
    <form method="get" action="<?= $e(Url::to('/customers')) ?>" class="customer-filter-bar">
      <div class="customer-search-field"><label for="customer-search" class="visually-hidden">Search customers</label><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg><input class="form-control" id="customer-search" name="q" type="search" value="<?= $e($search) ?>" placeholder="Search name or phone number" autocomplete="off"></div>
      <label class="visually-hidden" for="customer-segment">Customer segment</label><select class="form-select" id="customer-segment" name="segment"><option value="">All customers</option><option value="repeat" <?= $segment === 'repeat' ? 'selected' : '' ?>>More than one order</option><option value="three_four" <?= $segment === 'three_four' ? 'selected' : '' ?>>3–4 orders</option><option value="royal" <?= $segment === 'royal' ? 'selected' : '' ?>>Royal · 5+ orders</option></select>
      <button class="btn btn-primary" type="submit">Filter customers</button><?php if ($search !== '' || $segment !== ''): ?><a class="btn btn-outline-secondary" href="<?= $e(Url::to('/customers')) ?>">Clear</a><?php endif; ?>
    </form>
    <div class="table-responsive"><table class="table align-middle customer-table mb-0"><thead><tr><th>Customer</th><th>Orders</th><th>Lifetime value</th><th>Last order</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($customers as $customer): $count = (int) $customer['order_count']; $royal = $count >= 5; ?>
        <tr><td><div class="customer-name-cell"><span class="customer-avatar"><?= $e(mb_strtoupper(mb_substr((string) $customer['name'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span><strong><?= $e($customer['name']) ?><?php if ($royal): ?><span class="royal-tag">Royal</span><?php endif; ?></strong><small><?= $e($customer['phone'] ?: 'No phone number') ?><?= !empty($customer['email']) ? ' · ' . $e($customer['email']) : '' ?></small></span></div></td><td><span class="customer-order-count <?= $count >= 3 ? 'loyal' : '' ?>"><?= number_format($count) ?></span><span class="small text-secondary ms-1">order<?= $count === 1 ? '' : 's' ?></span></td><td class="fw-semibold">BDT <?= $money($customer['lifetime_value']) ?></td><td class="small text-secondary"><?= $e($customer['last_order_at'] ?: 'No orders yet') ?></td><td><span class="badge <?= $customer['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $e(ucfirst((string) $customer['status'])) ?></span></td></tr>
      <?php endforeach; ?>
      <?php if (!$customers): ?><tr><td colspan="5" class="text-center text-secondary py-5"><strong class="d-block mb-1">No customers found</strong>Try another name or phone number, or clear the filters.</td></tr><?php endif; ?>
    </tbody></table></div>
    <?php $currentPage = (int) $pagination['page']; $totalPages = (int) $pagination['totalPages']; $start = (int) $pagination['totalRows'] === 0 ? 0 : (($currentPage - 1) * 20) + 1; $end = min((int) $pagination['totalRows'], $currentPage * 20); ?>
    <footer class="customer-pagination"><span class="small text-secondary">Showing <?= number_format($start) ?>–<?= number_format($end) ?> of <?= number_format((int) $pagination['totalRows']) ?> · 20 per page</span><?php if ($totalPages > 1): ?><nav aria-label="Customer pages" class="d-flex gap-2"><a class="btn btn-sm btn-outline-secondary <?= $currentPage <= 1 ? 'disabled' : '' ?>" href="<?= $e($pageLink(max(1, $currentPage - 1))) ?>">Previous</a><span class="btn btn-sm btn-primary" aria-current="page"><?= $currentPage ?> / <?= $totalPages ?></span><a class="btn btn-sm btn-outline-secondary <?= $currentPage >= $totalPages ? 'disabled' : '' ?>" href="<?= $e($pageLink(min($totalPages, $currentPage + 1))) ?>">Next</a></nav><?php endif; ?></footer>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
