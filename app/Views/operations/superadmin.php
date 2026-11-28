<?php
$title='Platform overview  -  Antiza';
$authenticated=true;
$activeNav='superadmin';
require dirname(__DIR__).'/partials/super-admin-header.php';
$e=static fn(mixed $value):string=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=static fn(mixed $value):string=>number_format((float)$value,2);
$revenueTrend=$subscriptionRevenueTrend??[];
$revenueMax=max([1.0,...array_map(static fn(array $month):float=>(float)$month['amount'],$revenueTrend)]);
?>
<main>
  <section class="platform-hero card p-4 p-lg-5 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-4">
      <div><div class="platform-eyebrow">Platform command center</div><h1 class="display-6 fw-bold mt-2 mb-2">Business overview</h1><p class="text-secondary mb-0">Monitor workspace growth, activity, and support health across the platform.</p></div>
      <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary px-3" href="<?= $e(\App\Helpers\Url::to('/super-admin/plans')) ?>">Plans &amp; features</a><a class="btn btn-outline-primary px-3" href="<?= $e(\App\Helpers\Url::to('/super-admin/tickets')) ?>">Manage support tickets<?php if($stats['tickets']>0): ?> <span class="badge text-bg-light text-primary ms-1"><?= number_format((int)$stats['tickets']) ?></span><?php endif; ?></a><a class="btn btn-outline-primary px-3" href="#business-directory">Find a business</a></div>
    </div>
  </section>

  <section class="row g-3 mb-4" aria-label="Platform metrics">
    <?php foreach([
      ['Businesses',$stats['businesses'],'All registered workspaces','blue'],
      ['Active workspaces',$stats['active'],$stats['pending_businesses'].' pending  -  '.$stats['suspended'].' suspended','green'],
      ['Active staff',$stats['staff'],'Across active businesses','violet'],
      ['Orders  -  30 days',$stats['orders_30d'],'Delivered rate '.number_format((float)$stats['delivered_rate_30d'],1).'%','amber'],
      ['Sales  -  30 days','BDT '.$money($stats['sales_30d']),'Recorded order value','teal'],
      ['Business accounts',$stats['users'],'Customer and staff logins','slate'],
    ] as [$label,$value,$note,$tone]): ?>
      <div class="col-6 col-xl-2"><article class="platform-stat platform-stat-<?= $e($tone) ?>"><div class="platform-stat-label"><?= $e($label) ?></div><div class="platform-stat-value"><?= is_numeric($value)?number_format((float)$value,0):$e($value) ?></div><div class="platform-stat-note"><?= $e($note) ?></div></article></div>
    <?php endforeach; ?>
  </section>

  <section class="row g-3 mb-4" aria-label="Subscription revenue">
    <?php foreach([
      ['Collected this month',$stats['subscription_collected_month'],'Cash received from subscription payments','green'],
      ['Collected all time',$stats['subscription_collected'],'Recorded subscription receipts','blue'],
      ['Outstanding invoices',$stats['subscription_outstanding'],'Remaining amount due','amber'],
      ['Total invoiced',$stats['subscription_billed'],'Issued subscription invoice value','violet'],
    ] as [$label,$value,$note,$tone]): ?>
      <div class="col-6 col-xl-3"><article class="platform-stat platform-stat-<?= $e($tone) ?>"><div class="platform-stat-label"><?= $e($label) ?></div><div class="platform-stat-value">BDT <?= $money($value) ?></div><div class="platform-stat-note"><?= $e($note) ?></div></article></div>
    <?php endforeach; ?>
  </section>

  <section class="row g-3 mb-4">
    <div class="col-lg-5"><article class="card p-4 h-100"><div class="d-flex justify-content-between align-items-start gap-3"><div><div class="platform-eyebrow">Cash flow</div><h2 class="h5 fw-bold mt-1 mb-1">Subscription collections</h2><p class="small text-secondary mb-0">Payments received over the last six months.</p></div><span class="badge text-bg-success">BDT <?= $money($stats['subscription_collected_month']) ?> this month</span></div><div class="d-flex align-items-end justify-content-between gap-3 mt-4" style="height:150px"><?php foreach($revenueTrend as $month): $height=max(8,round((float)$month['amount']/$revenueMax*100)); ?><div class="text-center flex-fill d-flex flex-column justify-content-end align-items-center h-100"><span class="small text-secondary mb-2" style="font-size:.65rem"><?= $money($month['amount']) ?></span><div style="height:<?= $height ?>%;min-height:8px;width:min(34px,75%);border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,#55a6ff,#3459d9)" title="BDT <?= $money($month['amount']) ?>"></div><small class="text-secondary mt-2"><?= $e($month['label']) ?></small></div><?php endforeach; ?></div></article></div>
    <div class="col-lg-7"><article class="card h-100 overflow-hidden"><div class="p-4 border-bottom d-flex justify-content-between align-items-center gap-3"><div><div class="platform-eyebrow">Billing</div><h2 class="h5 fw-bold mt-1 mb-1">Recent subscription invoices</h2><div class="small text-secondary">Track paid, partial, and outstanding subscription bills.</div></div><a class="btn btn-sm btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/super-admin/invoices')) ?>">Manage invoices</a></div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Invoice / business</th><th>Package</th><th>Amount</th><th>Balance</th><th>Status</th></tr></thead><tbody><?php foreach($recentSubscriptionInvoices as $invoice): ?><tr><td><a class="fw-semibold text-decoration-none" href="<?= $e(\App\Helpers\Url::to('/super-admin/invoice/print?id='.(int)$invoice['id'])) ?>"><?= $e($invoice['invoice_number']) ?></a><div class="small text-secondary"><?= $e($invoice['business_name']) ?></div></td><td><?= $e($invoice['plan_name']) ?></td><td>BDT <?= $money($invoice['amount']) ?></td><td>BDT <?= $money((float)$invoice['amount']-(float)$invoice['paid_amount']) ?></td><td><span class="badge <?= $invoice['status']==='paid'?'text-bg-success':($invoice['status']==='partial'?'text-bg-warning':($invoice['status']==='void'?'text-bg-secondary':'text-bg-danger')) ?>"><?= $e(ucfirst($invoice['status'])) ?></span></td></tr><?php endforeach; ?><?php if(!$recentSubscriptionInvoices): ?><tr><td colspan="5" class="text-center text-secondary py-4">Subscription invoices will appear when a plan is assigned or approved.</td></tr><?php endif; ?></tbody></table></div></article></div>
  </section>

  <section class="row g-3 mb-4">
    <div class="col-lg-8"><article class="card p-4 h-100"><div class="d-flex flex-wrap justify-content-between align-items-start gap-2"><div><div class="platform-eyebrow">Workspace health</div><h2 class="h5 fw-bold mt-1 mb-1">Growth and access</h2><p class="small text-secondary mb-0">Recent registrations and workspaces requiring attention.</p></div><a class="small fw-semibold text-decoration-none" href="#business-directory">Open business directory -></a></div><div class="row g-3 mt-2"><div class="col-6 col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-secondary">New  -  30 days</div><div class="fs-4 fw-bold"><?= number_format((int)$stats['new_businesses_30d']) ?></div></div></div><div class="col-6 col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-secondary">Pending review</div><div class="fs-4 fw-bold"><?= number_format((int)$stats['pending_businesses']) ?></div></div></div><div class="col-6 col-md-4"><div class="border rounded-3 p-3 h-100"><div class="small text-secondary">Suspended</div><div class="fs-4 fw-bold <?= $stats['suspended']?'text-danger':'' ?>"><?= number_format((int)$stats['suspended']) ?></div></div></div></div></article></div>
    <div class="col-lg-4"><article class="card p-4 h-100 support-queue-card"><div class="d-flex justify-content-between align-items-start"><div><div class="platform-eyebrow">Support queue</div><h2 class="h5 fw-bold mt-1 mb-1">Tickets needing attention</h2></div><span class="support-queue-icon">?</span></div><div class="d-flex align-items-end gap-2 mt-3"><span class="display-6 fw-bold lh-1"><?= number_format((int)$stats['tickets']) ?></span><span class="small text-secondary mb-1">open or waiting</span></div><div class="small mt-2 <?= $stats['tickets_urgent']?'text-danger fw-semibold':'text-secondary' ?>"><?= number_format((int)$stats['tickets_urgent']) ?> urgent / high priority</div><a class="btn btn-primary w-100 mt-3" href="<?= $e(\App\Helpers\Url::to('/super-admin/tickets')) ?>">Open ticket manager</a></article></div>
  </section>

  <section id="business-directory" class="card overflow-hidden mb-4">
    <div class="p-4 border-bottom"><div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><div><div class="platform-eyebrow">Tenants</div><h2 class="h5 fw-bold mt-1 mb-1">Business directory</h2><div class="small text-secondary">Search an owner or workspace and open its activity, subscription, and recovery controls.</div></div><form class="d-flex flex-wrap gap-2" method="get" action="<?= $e(\App\Helpers\Url::to('/super-admin')) ?>"><input class="form-control" name="q" value="<?= $e($q) ?>" placeholder="Business, owner, email, phone" aria-label="Search businesses"><select name="status" class="form-select"><option value="">All statuses</option><?php foreach(['active','pending','suspended','deleted'] as $s): ?><option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select><input type="hidden" name="per_page" value="<?= (int)$pagination['perPage'] ?>"><button class="btn btn-primary">Search</button></form></div></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Business / owner</th><th>Status</th><th>Staff</th><th>Orders  -  30d</th><th>Sales  -  30d</th><th>Delivery</th><th>All orders</th><th></th></tr></thead><tbody>
      <?php foreach($businesses as $business): $owner=explode('|',(string)($business['owner']??''),2); ?><tr><td><a class="fw-semibold text-decoration-none" href="<?= $e(\App\Helpers\Url::to('/super-admin/business?id='.(int)$business['id'])) ?>"><?= $e($business['name']) ?></a><div class="small text-secondary"><?= $e($owner[0]??'Owner unavailable') ?>  -  <?= $e($business['slug']) ?></div></td><td><span class="badge rounded-pill <?= $business['status']==='active'?'text-bg-success':($business['status']==='suspended'?'text-bg-danger':'text-bg-warning') ?>"><?= $e(ucfirst($business['status'])) ?></span></td><td><?= number_format((int)$business['active_staff']) ?></td><td><?= number_format((int)$business['orders_30d']) ?></td><td><?= $e($business['currency']) ?> <?= $money($business['sales_30d']) ?></td><td><?= number_format((float)$business['delivered_rate_30d'],1) ?>%</td><td><?= number_format((int)$business['order_count']) ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/super-admin/business?id='.(int)$business['id'])) ?>">Manage</a></td></tr><?php endforeach; ?>
      <?php if(!$businesses): ?><tr><td colspan="8" class="text-center text-secondary py-5">No matching businesses found.</td></tr><?php endif; ?>
    </tbody></table></div><?php $paginationPath='/super-admin';require dirname(__DIR__).'/partials/pagination.php'; ?>
  </section>

  <section class="card overflow-hidden"><div class="p-4 border-bottom"><div class="platform-eyebrow">Governance</div><h2 class="h5 fw-bold mt-1 mb-1">Platform audit trail</h2><div class="small text-secondary">Recent platform and business administration events.</div></div><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Time</th><th>Business</th><th>Actor</th><th>Action</th><th>Record</th></tr></thead><tbody><?php foreach($activity as $event): ?><tr><td class="text-nowrap"><?= $e($event['created_at']) ?></td><td><?= $event['business_id']?'<a href="'.$e(\App\Helpers\Url::to('/super-admin/business?id='.(int)$event['business_id'])).'">'.$e($event['business_name']??'Business').'</a>':'Platform' ?></td><td><?= $e($event['actor']??'System') ?></td><td><span class="font-monospace small"><?= $e($event['action']) ?></span></td><td><?= $e(($event['entity_type']??'').' '.($event['entity_id']??'')) ?></td></tr><?php endforeach; ?><?php if(!$activity): ?><tr><td colspan="5" class="text-center text-secondary py-4">No audit events recorded.</td></tr><?php endif; ?></tbody></table></div></section>
</main>
<?php require dirname(__DIR__).'/partials/super-admin-footer.php'; ?>
