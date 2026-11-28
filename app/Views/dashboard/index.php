<?php
$title = 'Dashboard - Antiza';
$authenticated = true;
$activeNav = 'dashboard';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (mixed $value): string => number_format((float) $value, 2);
$series = $salesActivity ?? [];
$maxRevenue = max([1.0, ...array_map(static fn (array $day): float => (float) $day['revenue'], $series)]);
$chartCoordinates = [];
foreach ($series as $index => $day) {
    $x = 48 + ($index * 112);
    $y = 178 - ((float) $day['revenue'] / $maxRevenue * 132);
    $chartCoordinates[] = number_format($x, 1, '.', '') . ',' . number_format($y, 1, '.', '');
}
$linePoints = implode(' ', $chartCoordinates);
$areaPoints = $chartCoordinates ? '48,178 ' . $linePoints . ' ' . (48 + ((count($series) - 1) * 112)) . ',178' : '';
$statusLabels = [
    'pending'=>'Pending','confirmed'=>'Confirmed','processing'=>'Processing','ready_to_ship'=>'Ready to ship',
    'shipped'=>'Shipped','delivered'=>'Delivered','cancelled'=>'Cancelled','returned'=>'Returned',
];
$statusCount = array_sum(array_map(static fn (array $row): int => (int) $row['order_count'], $orderStatuses ?? []));
$maxStatus = max([1, ...array_map(static fn (array $row): int => (int) $row['order_count'], $orderStatuses ?? [])]);
$currency = (string) ($business['currency'] ?? 'BDT');
?>
<style>
  .dashboard-page { max-width:1600px; }
  .dashboard-hero { position:relative; isolation:isolate; display:flex; justify-content:space-between; align-items:center; gap:24px; min-height:190px; padding:32px 36px; overflow:hidden; color:#fff; border:0; background:linear-gradient(116deg,#101b34 0%,#233765 58%,var(--brand) 125%); }
  .dashboard-hero:after { content:""; position:absolute; z-index:-1; right:13%; top:-170px; width:350px; height:350px; border:1px solid #ffffff20; border-radius:50%; box-shadow:0 0 0 35px #ffffff08,0 0 0 75px #ffffff06; }
  .dashboard-hero .section-kicker { color:#aebfff; }
  .dashboard-hero h1 { font-size:clamp(1.7rem,3vw,2.3rem); letter-spacing:-.045em; }
  .dashboard-hero p { color:#c1cbe0; max-width:610px; }
  .dashboard-date { color:#d5def0; font-size:.78rem; }
  .dashboard-stats { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:14px; margin:22px 0; }
  .dashboard-stat { position:relative; min-width:0; padding:18px; overflow:hidden; }
  .dashboard-stat:after { content:""; position:absolute; right:-24px; bottom:-34px; width:94px; height:94px; border-radius:50%; background:var(--stat-soft); opacity:.75; }
  .dashboard-stat-top { position:relative; z-index:1; display:flex; justify-content:space-between; align-items:center; gap:10px; }
  .dashboard-stat-icon { display:grid; place-items:center; width:38px; height:38px; border-radius:12px; color:var(--stat-color); background:var(--stat-soft); font-size:.62rem; font-weight:850; letter-spacing:.02em; }
  .dashboard-stat .metric-label { font-size:.78rem; }
  .dashboard-stat .metric-value { position:relative; z-index:1; margin-top:13px; font-size:1.5rem; }
  .dashboard-section-title { font-size:1rem; font-weight:750; letter-spacing:-.02em; }
  .dashboard-chart-card { padding:22px 24px 17px; }
  .sales-chart { display:block; width:100%; height:auto; overflow:visible; }
  .sales-chart text { fill:#8a96ab; font-family:inherit; font-size:11px; }
  .sales-chart .chart-grid { stroke:#edf0f5; stroke-width:1; }
  .sales-chart .chart-line { fill:none; stroke:var(--brand); stroke-width:3; stroke-linecap:round; stroke-linejoin:round; }
  .sales-chart .chart-dot { fill:#fff; stroke:var(--brand); stroke-width:3; }
  .status-bars { display:grid; gap:15px; }
  .status-row { display:grid; grid-template-columns:minmax(90px,1fr) 2fr 28px; align-items:center; gap:10px; font-size:.77rem; }
  .status-track { height:8px; overflow:hidden; border-radius:99px; background:#edf0f5; }
  .status-fill { height:100%; min-width:3px; border-radius:inherit; background:var(--brand); }
  .status-row:nth-child(4n+2) .status-fill { background:#20a37a; }
  .status-row:nth-child(4n+3) .status-fill { background:#e2a83a; }
  .status-row:nth-child(4n) .status-fill { background:#8b6bd1; }
  .status-value { text-align:right; font-weight:700; color:#42506a; }
  .dashboard-recent .table { min-width:680px; }
  .dashboard-recent .table td,.dashboard-recent .table th { padding:13px 17px; }
  .dashboard-quick-card { display:flex; align-items:center; justify-content:space-between; gap:18px; padding:18px 20px; }
  .dashboard-quick-links { display:flex; flex-wrap:wrap; gap:8px; }
  @media(max-width:1100px) { .dashboard-stats { grid-template-columns:repeat(3,minmax(0,1fr)); } }
  @media(max-width:700px) { .dashboard-hero { align-items:flex-start; flex-direction:column; min-height:0; padding:25px; } .dashboard-stats { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; } .dashboard-stat { padding:14px; } .dashboard-stat .metric-value { font-size:1.25rem; } .dashboard-chart-card { padding:17px 14px; } .dashboard-quick-card { align-items:flex-start; flex-direction:column; } }
</style>
<main class="content dashboard-page">
  <section class="card dashboard-hero">
    <div>
      <div class="section-kicker mb-2">BUSINESS OVERVIEW</div>
      <h1 class="fw-bold mb-2">Your business, at a glance</h1>
      <p class="mb-0">A live view of <?= $e($business['name']) ?>, with the latest order activity and stock health.</p>
    </div>
    <div class="text-lg-end">
      <div class="dashboard-date">Today · <?= $e($localDate) ?></div>
      <div class="dashboard-date"><?= $e($business['timezone']) ?></div>
    </div>
  </section>

  <section class="dashboard-stats" aria-label="Business metrics">
    <?php foreach ([
      ['Total orders',number_format($metrics['orders']),'ORD','#4e65d8','#eef0ff'],
      ['Products',number_format($metrics['products']),'SKU','#16805f','#e8f6f0'],
      ['Customers',number_format($metrics['customers']),'CUS','#a05bc7','#f5edfb'],
      ['Low stock variants',number_format($metrics['low_stock']),'LOW','#ce7b2f','#fff2e5'],
      ['Delivered today',$currency . ' ' . $money($metrics['today_revenue']),'BDT','#2477bd','#eaf4fc'],
    ] as [$label,$value,$icon,$color,$soft]): ?>
      <article class="card dashboard-stat" style="--stat-color:<?= $e($color) ?>;--stat-soft:<?= $e($soft) ?>">
        <div class="dashboard-stat-top"><span class="metric-label"><?= $e($label) ?></span><span class="dashboard-stat-icon"><?= $e($icon) ?></span></div>
        <div class="metric-value"><?= $e($value) ?></div>
      </article>
    <?php endforeach; ?>
  </section>

  <div class="row g-4 mb-4">
    <div class="col-xl-8">
      <section class="card h-100 dashboard-chart-card">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
          <div><div class="section-kicker mb-1">SALES PERFORMANCE</div><h2 class="dashboard-section-title mb-1">Delivered revenue</h2><div class="small text-secondary">Daily totals for the last seven days</div></div>
          <span class="badge rounded-pill text-bg-light px-3 py-2"><?= $e($currency) ?> · 7 days</span>
        </div>
        <svg class="sales-chart" viewBox="0 0 760 225" role="img" aria-label="Delivered revenue for the last seven days">
          <defs><linearGradient id="sales-area-fill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="var(--brand)" stop-opacity=".22"/><stop offset="100%" stop-color="var(--brand)" stop-opacity="0"/></linearGradient></defs>
          <?php foreach ([48,92,136,178] as $gridY): ?><line class="chart-grid" x1="42" y1="<?= $gridY ?>" x2="748" y2="<?= $gridY ?>"/><?php endforeach; ?>
          <?php if ($areaPoints !== ''): ?><polygon points="<?= $e($areaPoints) ?>" fill="url(#sales-area-fill)"/><polyline class="chart-line" points="<?= $e($linePoints) ?>"/><?php foreach ($series as $index => $day): $x=48+($index*112); $y=178-((float)$day['revenue']/$maxRevenue*132); ?><circle class="chart-dot" cx="<?= $x ?>" cy="<?= number_format($y,1,'.','') ?>" r="4"><title><?= $e($day['date']) ?>: <?= $e($currency) ?> <?= $money($day['revenue']) ?></title></circle><text x="<?= $x ?>" y="207" text-anchor="middle"><?= $e($day['label']) ?></text><?php endforeach; ?><?php endif; ?>
        </svg>
        <div class="d-flex justify-content-between border-top pt-3 mt-1 small text-secondary"><span>Orders received</span><strong class="text-dark"><?= number_format(array_sum(array_column($series,'orders'))) ?></strong><span>Revenue this week</span><strong class="text-dark"><?= $e($currency) ?> <?= $money(array_sum(array_column($series,'revenue'))) ?></strong></div>
      </section>
    </div>
    <div class="col-xl-4">
      <section class="card h-100 p-4">
        <div class="section-kicker mb-1">ORDER PIPELINE</div><h2 class="dashboard-section-title mb-1">Order status</h2><p class="small text-secondary mb-4"><?= number_format($statusCount) ?> active and completed orders</p>
        <?php if (!$orderStatuses): ?><div class="text-center text-secondary py-5">Order activity will appear here.</div><?php else: ?><div class="status-bars"><?php foreach ($orderStatuses as $status): $count=(int)$status['order_count']; $width=round($count/$maxStatus*100,1); ?><div class="status-row"><span><?= $e($statusLabels[$status['order_status']]??ucwords(str_replace('_',' ',$status['order_status']))) ?></span><div class="status-track"><div class="status-fill" style="width:<?= $width ?>%"></div></div><span class="status-value"><?= $count ?></span></div><?php endforeach; ?></div><?php endif; ?>
      </section>
    </div>
  </div>

  <?php if ($canViewOrders): ?>
    <section class="card overflow-hidden dashboard-recent mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 p-lg-4 border-bottom"><div><div class="section-kicker mb-1">LATEST ACTIVITY</div><h2 class="dashboard-section-title mb-0">Recent orders</h2></div><a class="btn btn-sm btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>">View all orders</a></div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Status</th><th class="text-end">Total</th></tr></thead><tbody>
        <?php foreach ($recentOrders as $order): ?><tr><td class="fw-semibold"><?= $e($order['order_number']) ?></td><td><?= $e($order['customer_name']) ?></td><td class="text-secondary"><?= $e(substr((string)$order['created_at'],0,16)) ?></td><td><span class="badge rounded-pill text-bg-light"><?= $e($statusLabels[$order['order_status']]??ucwords(str_replace('_',' ',$order['order_status']))) ?></span></td><td class="text-end fw-semibold"><?= $e($currency) ?> <?= $money($order['total']) ?></td></tr><?php endforeach; ?>
        <?php if (!$recentOrders): ?><tr><td colspan="5" class="text-center text-secondary py-5">No orders recorded yet. Create the first order to start tracking sales.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
  <?php endif; ?>

  <section class="card dashboard-quick-card"><div><div class="section-kicker mb-1">QUICK ACTIONS</div><div class="dashboard-section-title">Keep work moving</div></div><div class="dashboard-quick-links"><?php if ($can('orders.create')): ?><a class="btn btn-primary btn-sm" href="<?= $e(\App\Helpers\Url::to('/orders/new')) ?>">Create an order</a><?php endif; ?><?php if ($can('products.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $e(\App\Helpers\Url::to('/products')) ?>">Manage products</a><?php endif; ?><?php if ($can('inventory.view')): ?><a class="btn btn-outline-secondary btn-sm" href="<?= $e(\App\Helpers\Url::to('/inventory')) ?>">Review inventory</a><?php endif; ?></div></section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
