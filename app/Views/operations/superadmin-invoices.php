<?php
$title = 'Subscription invoices - Platform Admin';
$authenticated = true;
require dirname(__DIR__) . '/partials/super-admin-header.php';
$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn(mixed $value): string => number_format((float) $value, 2);
?>
<main>
  <section class="platform-hero card p-4 p-lg-5 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div><div class="platform-eyebrow">Billing &amp; collections</div><h1 class="h2 fw-bold mt-2 mb-2">Subscription invoices</h1><p class="text-secondary mb-0">Track platform subscription revenue, outstanding balances, and payment receipts.</p></div>
      <span class="badge text-bg-light fs-6"><?= number_format((int) ($pagination['totalRows'] ?? 0)) ?> invoices</span>
    </div>
  </section>
  <?php if ($success !== ''): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>

  <section class="card p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
      <div><div class="platform-eyebrow">Invoice issuer</div><h2 class="h5 fw-bold mt-1 mb-1"><?= $e($companyName) ?></h2><p class="small text-secondary mb-0">New invoices use this company name. Existing invoices keep their original issuer name.</p></div>
      <form class="d-flex flex-wrap gap-2" method="post" action="<?= $e(\App\Helpers\Url::to('/super-admin/settings')) ?>"><?= \App\Helpers\Csrf::input() ?><input class="form-control" name="company_name" maxlength="190" minlength="2" required value="<?= $e($companyName) ?>" aria-label="Platform company name"><button class="btn btn-outline-primary">Save company name</button></form>
    </div>
  </section>

  <section class="card overflow-hidden">
    <div class="p-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div><div class="platform-eyebrow">Billing register</div><h2 class="h5 fw-bold mt-1 mb-0">Issued invoices</h2></div>
      <form class="d-flex flex-wrap gap-2" method="get" action="<?= $e(\App\Helpers\Url::to('/super-admin/invoices')) ?>"><input class="form-control" name="q" value="<?= $e($search) ?>" placeholder="Invoice, business, owner"><select class="form-select" name="status"><option value="">All statuses</option><?php foreach(['pending','partial','paid','void'] as $item): ?><option value="<?= $e($item) ?>" <?= $statusFilter===$item?'selected':'' ?>><?= ucfirst($item) ?></option><?php endforeach; ?></select><button class="btn btn-primary">Filter</button></form>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead class="table-light"><tr><th>Invoice / business</th><th>Plan / period</th><th>Issued</th><th>Amount</th><th>Received</th><th>Balance</th><th>Status</th><th>Actions</th></tr></thead><tbody>
      <?php foreach($invoices as $invoice): $paid=(float)$invoice['total_paid']; $due=max(0,(float)$invoice['amount']-$paid); ?><tr>
        <td><a class="fw-semibold text-decoration-none" href="<?= $e(\App\Helpers\Url::to('/super-admin/invoice/print?id='.(int)$invoice['id'])) ?>"><?= $e($invoice['invoice_number']) ?></a><div class="small text-secondary"><?= $e($invoice['business_name']) ?></div><div class="small text-secondary"><?= $e($invoice['recipient_name']??'') ?><?= !empty($invoice['recipient_email'])?' · '.$e($invoice['recipient_email']):'' ?></div></td>
        <td><?= $e($invoice['plan_name']) ?><div class="small text-secondary"><?= $e(substr($invoice['period_start'],0,10)) ?><?= $invoice['period_end']?' – '.$e(substr($invoice['period_end'],0,10)):'' ?></div></td>
        <td class="text-nowrap"><?= $e(substr($invoice['created_at'],0,16)) ?></td><td>BDT <?= $money($invoice['amount']) ?></td><td class="text-success fw-semibold">BDT <?= $money($paid) ?></td><td class="<?= $due>0?'text-danger fw-semibold':'' ?>">BDT <?= $money($due) ?></td>
        <td><span class="badge <?= $invoice['status']==='paid'?'text-bg-success':($invoice['status']==='partial'?'text-bg-warning':($invoice['status']==='void'?'text-bg-secondary':'text-bg-danger')) ?>"><?= $e(ucfirst($invoice['status'])) ?></span></td>
        <td class="text-nowrap"><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="<?= $e(\App\Helpers\Url::to('/super-admin/invoice/print?id='.(int)$invoice['id'])) ?>">View / PDF</a><?php if($due>0): ?><details class="mt-2"><summary class="small text-primary" style="cursor:pointer">Record payment</summary><form class="border rounded-3 p-3 mt-2" style="min-width:250px" method="post" action="<?= $e(\App\Helpers\Url::to('/super-admin/invoice/payment')) ?>"><?= \App\Helpers\Csrf::input() ?><input type="hidden" name="invoice_id" value="<?= (int)$invoice['id'] ?>"><label class="form-label small mb-1">Amount (due BDT <?= $money($due) ?>)</label><input class="form-control form-control-sm mb-2" type="number" name="amount" min="0.01" max="<?= $e(number_format($due,2,'.','')) ?>" step="0.01" required><label class="form-label small mb-1">Received through</label><select class="form-select form-select-sm mb-2" name="payment_method" required><?php foreach(['cash'=>'Cash','bank_transfer'=>'Bank transfer','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card','other'=>'Other'] as $value=>$label): ?><option value="<?= $e($value) ?>"><?= $e($label) ?></option><?php endforeach; ?></select><input class="form-control form-control-sm mb-2" name="reference" maxlength="150" placeholder="Transaction / reference"><button class="btn btn-sm btn-primary w-100">Save receipt</button></form></details><?php endif; ?></td>
      </tr><?php endforeach; ?>
      <?php if(!$invoices): ?><tr><td colspan="8" class="text-center text-secondary py-5">No subscription invoices match this filter.</td></tr><?php endif; ?>
    </tbody></table></div><?php $paginationPath='/super-admin/invoices'; require dirname(__DIR__).'/partials/pagination.php'; ?>
  </section>
</main>
<?php require dirname(__DIR__).'/partials/super-admin-footer.php'; ?>
