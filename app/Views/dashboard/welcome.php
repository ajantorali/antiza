<?php
$title = 'Welcome - Antiza';
$authenticated = true;
$activeNav = 'welcome';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$userPermissions = array_map('strval', $userPermissions ?? []);
$isWorkspaceOwner = (bool) ($isWorkspaceOwner ?? false);
$links = [
    ['dashboard.view', 'Dashboard', '/dashboard', 'See your business overview and today’s activity.'],
    ['orders.view', 'Orders', '/orders', 'Review and manage your order queue.'],
    ['orders.create', 'Create an order', '/orders/new', 'Record a new customer order.'],
    ['products.view', 'Products', '/products', 'View the product catalog.'],
    ['products.view', 'Base units', '/base-units', 'Manage measurement units for products.'],
    ['products.view', 'Product gallery', '/product-gallery', 'Browse product images and variants.'],
    ['channels.manage', 'Sales channels', '/channels', 'Manage pages and order sources.'],
    ['orders.view', 'Fulfillment', '/fulfillment', 'Pack orders and manage delivery.'],
    ['orders.view', 'Invoices', '/invoices', 'View and print customer invoices.'],
    ['inventory.view', 'Inventory', '/inventory', 'Check current stock and movements.'],
    ['customers.view', 'Customers', '/customers', 'View customer records.'],
    ['purchases.manage', 'Suppliers', '/suppliers', 'Manage suppliers and purchases.'],
    ['returns.manage', 'Returns', '/returns', 'Review and process returned orders.'],
    ['couriers.manage', 'Couriers', '/couriers', 'Configure courier services and accounts.'],
    ['couriers.manage', 'Courier tracking', '/courier-tracking', 'Track processing, delivered, returned and held parcels.'],
    ['finance.view', 'Accounts', '/finance', 'Review business accounts and transactions.'],
    ['staff.manage', 'Staff & permissions', '/staff', 'Manage team access and roles.'],
    ['reports.view', 'Reports', '/reports', 'Review business reports.'],
    ['settings.manage', 'Document settings', '/settings', 'Configure business documents and preferences.'],
    ['settings.manage', 'Subscription', '/subscription', 'View your plan and package usage.'],
    ['support.owner', 'Support', '/support', 'Contact Antiza and follow your support tickets.'],
];
$availableLinks = array_values(array_filter(
    $links,
    static fn (array $link): bool => $isWorkspaceOwner || in_array($link[0], $userPermissions, true)
));
?>
<style>
  .welcome-content { width:100%; }
  .welcome-hero { background:linear-gradient(120deg,#fff,var(--brand-soft));border-color:var(--line); }
  .welcome-grid { display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:16px; }
  .welcome-card { display:flex;min-height:166px;flex-direction:column;padding:20px;text-decoration:none;color:var(--ink);transition:transform .16s ease,box-shadow .16s ease,border-color .16s ease; }
  .welcome-card:hover { color:var(--ink);transform:translateY(-2px);border-color:var(--brand);box-shadow:0 10px 24px rgba(27,39,70,.08); }
  .welcome-card-title { font-size:1.05rem;font-weight:700; }
  .welcome-card-icon { display:grid;place-items:center;width:32px;height:32px;border-radius:9px;background:var(--brand-soft);color:var(--brand); }
  .welcome-card-info { display:grid;gap:3px;margin-top:auto;padding-top:13px;border-top:1px solid var(--line);font-size:.78rem;font-weight:700;color:var(--ink); }
  .welcome-card-info span+span { color:var(--muted);font-size:.73rem;font-weight:500; }
  @media(max-width:600px) { .welcome-hero { padding:24px!important; } .welcome-card { min-height:148px;padding:18px; } }
</style>
<main class="content welcome-content">
  <section class="card welcome-hero p-4 p-lg-5 mb-4">
    <div class="section-kicker">YOUR WORKSPACE</div>
    <h1 class="display-6 fw-bold mt-2 mb-2">Welcome back, <?= $e($userName) ?></h1>
    <p class="fs-5 text-secondary mb-1">You are working with <strong class="text-dark"><?= $e($business['name']) ?></strong>.</p>
    <p class="text-secondary mb-0">Your workspace and available pages are based on the access assigned to your account.</p>
  </section>

  <section>
    <div class="d-flex justify-content-between align-items-end gap-3 mb-3"><div><div class="section-kicker">QUICK ACCESS</div><h2 class="h4 fw-bold mt-1 mb-0">Your available pages</h2></div></div>
    <div class="welcome-grid">
      <?php foreach ($availableLinks as [$permission, $label, $path, $description]): $info = $pageInfo[$path] ?? []; ?>
        <a class="card welcome-card" href="<?= $e(\App\Helpers\Url::to($path)) ?>">
          <div class="d-flex justify-content-between align-items-start gap-3"><strong class="welcome-card-title"><?= $e($label) ?></strong><span class="welcome-card-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M4.5 11.5 11.25 4.75M5.25 4.75h6v6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></span></div>
          <div class="small text-secondary mt-3"><?= $e($description) ?></div>
          <?php if ($info !== []): ?><div class="welcome-card-info"><span><?= $e($info[0] ?? '') ?></span><?php if (!empty($info[1])): ?><span><?= $e($info[1]) ?></span><?php endif; ?></div><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <?php if ($availableLinks === []): ?><div class="card p-4 text-secondary">No workspace pages have been assigned yet. Please contact your workspace owner.</div><?php endif; ?>
    </div>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
