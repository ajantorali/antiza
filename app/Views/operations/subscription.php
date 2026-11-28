<?php
$title='Subscription & plans - Antiza';
$authenticated=true;
$activeNav='subscription';
require dirname(__DIR__).'/partials/header.php';
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$plan=$summary['plan'];
$orderLimit=$summary['orders_limit'];
$ordersUsed=(int)$summary['orders_used'];
$staffLimit=$summary['staff_limit'];
$staffUsed=(int)$summary['staff_used'];
$supplierLimit=$summary['suppliers_limit'];
$supplierUsed=(int)$summary['suppliers_used'];
$supplierRemaining=$summary['suppliers_remaining'];
$channelLimit=$summary['channels_limit'];
$channelsUsed=(int)$summary['channels_used'];
$channelsRemaining=$summary['channels_remaining'];
$percent=$orderLimit===null?0:($orderLimit>0?min(100,$ordersUsed*100/$orderLimit):($ordersUsed>0?100:0));
$isCurrent=static fn(array $item):bool=>(int)$item['id']===(int)$plan['plan_id'];
$staffAllowance=static fn(array $limits):string=>!array_key_exists('staff_limit',$limits)
    ?(!empty($limits['staff_create'])?'Allowed':'Not included')
    :($limits['staff_limit']===null?'Unlimited staff':number_format((int)$limits['staff_limit']).' staff');
$supplierAllowance=static fn(array $limits):string=>!array_key_exists('supplier_limit',$limits)
    ?'No supplier accounts'
    :($limits['supplier_limit']===null?'Unlimited suppliers':number_format((int)$limits['supplier_limit']).' supplier'.((int)$limits['supplier_limit']===1?'':'s'));
$channelAllowance=static function(array $limits,string $slug):string{$defaults=['basic'=>1,'starter'=>2,'standard'=>5,'premium'=>10,'gold'=>10,'enterprise'=>null];$limit=array_key_exists('sales_channels',$limits)?$limits['sales_channels']:(array_key_exists($slug,$defaults)?$defaults[$slug]:0);return $limit===null?'Unlimited sales channels':number_format((int)$limit).' sales channel'.((int)$limit===1?'':'s');};
$featureCatalog=\App\Services\SubscriptionService::FEATURE_CATALOG;
?>
<main class="content">
  <div class="mb-4"><div class="text-primary small fw-bold text-uppercase">Billing & usage</div><h1 class="h2 fw-bold mb-1">Subscription & plans</h1><p class="text-secondary mb-0">Compare each monthly package, its operating limits and included business tools.</p></div>
  <?php if($flash): ?><div class="alert alert-success"><?= $e($flash) ?></div><?php endif; ?>
  <?php if($error): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <section class="card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between gap-4">
      <div><div class="small text-secondary">Current package</div><h2 class="h3 fw-bold mb-1"><?= $e($plan['plan_name']) ?> <span class="badge text-bg-success">BDT <?= number_format((float)$plan['price_monthly']) ?>/month</span></h2><div class="small text-secondary">Status: <?= $e(ucfirst((string)$plan['subscription_status'])) ?><?php if(!empty($plan['ends_at'])): ?>  -  Renews/expires <?= $e($plan['ends_at']) ?><?php endif; ?></div></div>
      <div class="text-end"><div class="small text-secondary">Orders this calendar month</div><div class="fs-3 fw-bold"><?= number_format($ordersUsed) ?> <span class="fs-6 fw-normal text-secondary">/ <?= $orderLimit===null?'Unlimited':number_format((int)$orderLimit) ?></span></div><?php if($orderLimit!==null): ?><div class="progress mt-2" style="width:min(360px,75vw);height:9px"><div class="progress-bar <?= $percent>=100?'bg-danger':'bg-primary' ?>" style="width:<?= $percent ?>%"></div></div><?php endif; ?></div>
    </div>
    <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between gap-2"><div><strong>Active staff</strong><span class="text-secondary">  -  <?= number_format($staffUsed) ?> / <?= $staffLimit===null?'Unlimited':number_format((int)$staffLimit) ?></span></div><div class="small text-secondary"><?= $summary['staff_create_allowed']?'You can add '.($staffLimit===null?'unlimited':number_format((int)$summary['staff_remaining'])).' more staff member(s).':'The active staff limit has been reached or staff creation is not included.' ?></div></div>
      <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between gap-2"><div><strong>Active suppliers</strong><span class="text-secondary"> | <?= number_format($supplierUsed) ?> / <?= $supplierLimit===null?'Unlimited':number_format((int)$supplierLimit) ?></span></div><div class="small text-secondary"><?= $e($supplierLimit===null?'Unlimited supplier accounts are included.':number_format((int)$supplierRemaining).' supplier account(s) remaining.') ?></div></div>
      <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between gap-2"><div><strong>Active sales channels</strong><span class="text-secondary"> | <?= number_format($channelsUsed) ?> / <?= $channelLimit===null?'Unlimited':number_format((int)$channelLimit) ?></span></div><div class="small text-secondary"><?= $e($channelLimit===null?'Unlimited sales channels are included.':number_format((int)$channelsRemaining).' sales channel(s) remaining.') ?></div></div>
</section>

  <section class="mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3"><div><h2 class="h4 fw-bold mb-1">Available packages</h2><p class="text-secondary mb-0">Paid plan changes are reviewed by the platform administrator.</p></div></div>
    <form method="post" action="<?= $e(\App\Helpers\Url::to('/subscription/request')) ?>"><?= \App\Helpers\Csrf::input() ?>
      <div class="row g-3">
        <?php foreach($plans as $item): $limits=json_decode((string)($item['limits_json']??'-'),true)?:[];$supplierDefaults=['basic'=>1,'starter'=>1,'standard'=>5,'premium'=>20,'gold'=>50,'enterprise'=>null];if(!array_key_exists('supplier_limit',$limits)){$limits['supplier_limit']=array_key_exists($item['slug'],$supplierDefaults)?$supplierDefaults[$item['slug']]:0;}$itemFeatures=\App\Services\SubscriptionService::featuresForPlanFromLimits((string)$item['slug'],$limits);$current=$isCurrent($item); ?>
          <div class="col-md-6 col-xl-4"><label class="card h-100 p-4 d-block <?= $current?'border-primary border-2':'' ?>" style="cursor:pointer"><div class="d-flex justify-content-between align-items-start"><div><h3 class="h5 fw-bold mb-1"><?= $e($item['name']) ?></h3><div class="fs-4 fw-bold">BDT <?= number_format((float)$item['price_monthly']) ?><span class="fs-6 fw-normal text-secondary"> / month</span></div></div><?php if($current): ?><span class="badge text-bg-primary">Current</span><?php else: ?><input class="form-check-input" type="radio" name="plan_id" value="<?= (int)$item['id'] ?>" required><?php endif; ?></div><div class="small fw-bold text-uppercase text-primary mt-3">Package limits</div><ul class="small text-secondary mt-2 mb-3"><li><?= array_key_exists('monthly_orders',$limits)&&$limits['monthly_orders']===null?'Unlimited monthly orders':number_format((int)($limits['monthly_orders']??0)).' orders each month' ?></li><li><?= $e($staffAllowance($limits)) ?></li><li><?= $e($supplierAllowance($limits)) ?></li><li><?= $e($channelAllowance($limits,(string)$item['slug'])) ?></li></ul><div class="small fw-bold text-uppercase text-primary">Included access</div><ul class="small text-secondary mt-2 mb-0"><?php foreach($itemFeatures as $feature=>$enabled): if(!$enabled)continue; ?><li><?= $e($featureCatalog[$feature]) ?></li><?php endforeach; ?></ul></label></div>
        <?php endforeach; ?>
      </div>
      <div class="card p-3 mt-3"><label class="form-label" for="plan-note">Note for the platform team (optional)</label><div class="d-flex flex-wrap gap-2"><input class="form-control flex-grow-1" id="plan-note" name="note" maxlength="500" placeholder="Payment reference or requested start date"><button class="btn btn-primary">Request selected plan</button></div><div class="small text-secondary mt-2">A request does not switch or charge the package automatically. The platform administrator will confirm the plan and payment separately.</div></div>
    </form>
  
</section>

  <section class="card overflow-hidden mb-4"><div class="p-4 border-bottom"><h2 class="h5 fw-bold mb-1">Subscription invoices</h2><div class="small text-secondary">Invoices issued by <?= $e($subscriptionInvoices[0]['issuer_name']??'Antiza') ?> for this workspace.</div></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Invoice</th><th>Package / period</th><th>Amount</th><th>Paid</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($subscriptionInvoices as $invoice): ?><tr><td class="fw-semibold"><?= $e($invoice['invoice_number']) ?><div class="small text-secondary"><?= $e($invoice['created_at']) ?></div></td><td><?= $e($invoice['plan_name']) ?><div class="small text-secondary"><?= $e(substr($invoice['period_start'],0,10)) ?><?= $invoice['period_end']?' – '.$e(substr($invoice['period_end'],0,10)):'' ?></div></td><td>BDT <?= number_format((float)$invoice['amount'],2) ?></td><td>BDT <?= number_format((float)$invoice['paid_amount'],2) ?></td><td>BDT <?= number_format(max(0,(float)$invoice['amount']-(float)$invoice['paid_amount']),2) ?></td><td><span class="badge <?= $invoice['status']==='paid'?'text-bg-success':($invoice['status']==='partial'?'text-bg-warning':'text-bg-danger') ?>"><?= $e(ucfirst($invoice['status'])) ?></span></td><td><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="<?= $e(\App\Helpers\Url::to('/subscription/invoice?id='.(int)$invoice['id'])) ?>">View / Save PDF</a></td></tr><?php endforeach; ?><?php if(!$subscriptionInvoices): ?><tr><td colspan="7" class="text-center text-secondary p-4">Invoices appear here when the platform assigns or approves a subscription.</td></tr><?php endif; ?></tbody></table></div></section>

  <section class="card overflow-hidden"><div class="p-4 border-bottom"><h2 class="h5 fw-bold mb-1">Plan request history</h2><div class="small text-secondary">Status of recent package change requests.</div></div><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><th>Requested plan</th><th>Monthly fee</th><th>Note</th><th>Status</th><th>Requested</th><th>Reviewed</th></tr></thead><tbody><?php foreach($requests as $request): ?><tr><td><?= $e($request['plan_name']) ?></td><td>BDT <?= number_format((float)$request['price_monthly']) ?></td><td><?= $e($request['note']??'-') ?></td><td><span class="badge <?= $request['status']==='approved'?'text-bg-success':($request['status']==='rejected'?'text-bg-danger':($request['status']==='pending'?'text-bg-warning':'text-bg-secondary')) ?>"><?= $e(ucfirst($request['status'])) ?></span></td><td><?= $e($request['created_at']) ?></td><td><?= $e($request['reviewed_at']??'-') ?></td></tr><?php endforeach; ?><?php if(!$requests): ?><tr><td colspan="6" class="text-center text-secondary p-4">No plan requests yet.</td></tr><?php endif; ?></tbody></table></div>
</section>
</main>
<?php require dirname(__DIR__).'/partials/footer.php'; ?>
