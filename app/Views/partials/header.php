<?php
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$userPermissions = array_map('strval', $userPermissions ?? []);
$isWorkspaceOwner = (bool) ($isWorkspaceOwner ?? false);
$explicitDeniedPermissions = array_map('strval', $explicitDeniedPermissions ?? []);
$can = static fn (string $permission): bool => !in_array($permission,$explicitDeniedPermissions,true) && (in_array($permission, $userPermissions, true)
    || ($isWorkspaceOwner && $permission !== 'platform.superadmin'));
$navIcon = static function (string $name): string {
    $paths = [
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z"/>',
        'chart' => '<path d="M4 19V5m0 14h16"/><path d="m7 15 4-4 3 2 5-6"/>',
        'box' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="M3 8v9l9 5 9-5V8M12 13v9"/>',
        'sliders' => '<path d="M4 7h9m4 0h3M4 17h3m4 0h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'image' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6m-6 4h6m-6 4h3"/>',
        'package' => '<path d="m12 3 9 5v8l-9 5-9-5V8l9-5Z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
        'file' => '<path d="M6 3h8l5 5v13H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v6h5M8 13h8m-8 4h8"/>',
        'share' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m9 11 6-5m-6 7 6 5"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m15 0v-2a4 4 0 0 0-3-3.87"/><circle cx="10" cy="7" r="4"/><path d="M16 3.2a4 4 0 0 1 0 7.6"/>',
        'return' => '<path d="M4 7h11a5 5 0 0 1 0 10h-1"/><path d="m8 3-4 4 4 4m8 2 4 4-4 4"/>',
        'warehouse' => '<path d="m3 10 9-7 9 7v10H3V10Z"/><path d="M8 20v-6h8v6M7 10h.01M12 10h.01M17 10h.01"/>',
        'store' => '<path d="M4 10v10h16V10M3 4h18l-2 6H5L3 4Z"/><path d="M9 20v-6h6v6"/>',
        'truck' => '<path d="M3 6h11v12H3zM14 10h4l3 3v5h-7"/><circle cx="7.5" cy="18" r="1.5"/><circle cx="17.5" cy="18" r="1.5"/>',
        'wallet' => '<rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18m-5 5h2"/><path d="M6 5V3h12v2"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.6.9l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.6-.9l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-1.9l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.6-.9l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.6.9l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1 0 1.8Z"/>',
        'crown' => '<path d="m3 8 5 4 4-7 4 7 5-4-2 12H5L3 8Z"/><path d="M5 20h14"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.6 2.6 0 1 1 4.4 1.9c-1.2 1-1.9 1.4-1.9 3.1m0 3h.01"/>',
        'workspace' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 8h8M8 12h8M8 16h4"/>',
        'catalog' => '<path d="M4 5h16v14H4zM8 5V3h8v2M8 10h8m-8 4h5"/>',
        'sales' => '<path d="M4 5h16v15H4zM8 3v4m8-4v4M4 10h16"/>',
        'operations' => '<path d="M4 20V9l8-6 8 6v11M8 20v-6h8v6"/>',
        'admin' => '<path d="M12 3 20 6v5c0 5-3.4 8.2-8 10-4.6-1.8-8-5-8-10V6l8-3Z"/><path d="m9 12 2 2 4-4"/>',
    ];
    return '<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['workspace']) . '</svg>';
};
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#111c35">
  <title><?= $e($title ?? 'Antiza') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <?php $workspaceCssPath = dirname(__DIR__, 3) . '/public/assets/css/workspace.css'; $workspaceCssVersion = is_file($workspaceCssPath) ? (string) filemtime($workspaceCssPath) : '1'; ?>
  <link rel="stylesheet" href="<?= $e(\App\Helpers\Url::to('/assets/css/workspace.css?v=' . rawurlencode($workspaceCssVersion))) ?>">
</head>
<body class="<?= !empty($authPage) ? 'auth-document' : '' ?>" data-theme="<?= $e($workspaceTheme ?? 'ocean') ?>">
<?php if (!empty($authenticated)): ?>
<div class="app-shell">
  <aside class="sidebar" id="workspace-sidebar" aria-label="Workspace navigation">
    <div class="sidebar-brand-row"><a class="brand" href="<?= $e(\App\Helpers\Url::to('/welcome')) ?>" aria-label="<?= $e($business['name'] ?? 'Workspace') ?> home" title="<?= $e($business['name'] ?? 'Workspace') ?> home"><?php if (!empty($business['logo_path'])): ?><img class="brand-logo" src="<?= $e(\App\Helpers\Url::to('/' . ltrim((string) $business['logo_path'], '/'))) ?>" alt="<?= $e($business['name'] ?? 'Workspace') ?> logo"><?php else: ?><span class="brand-wordmark">Antiza</span><span class="brand-mark" aria-hidden="true">A</span><?php endif; ?></a><button class="sidebar-collapse-toggle" id="sidebar-collapse-toggle" type="button" aria-label="Collapse sidebar" title="Collapse sidebar" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6M4 5v14"/></svg></button></div>
    <a class="side-link <?= ($activeNav ?? '') === 'welcome' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/welcome')) ?>" aria-label="Welcome" title="Welcome"><?= $navIcon('home') ?><span class="side-link-label">Welcome</span></a><?php if ($can('dashboard.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'dashboard' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/dashboard')) ?>" aria-label="Dashboard" title="Dashboard"><?= $navIcon('chart') ?><span class="side-link-label">Dashboard</span></a><?php endif; ?>
    <?php if ($can('products.view')): ?><div class="nav-label"><?= $navIcon('catalog') ?><span class="nav-section-label">CATALOG</span></div><a class="side-link <?= ($activeNav ?? '') === 'products' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/products')) ?>" aria-label="Products" title="Products"><?= $navIcon('box') ?><span class="side-link-label">Products</span></a><a class="side-link <?= ($activeNav ?? '') === 'base-units' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/base-units')) ?>" aria-label="Base units" title="Base units"><?= $navIcon('sliders') ?><span class="side-link-label">Base units</span></a><a class="side-link <?= ($activeNav ?? '') === 'product-gallery' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/product-gallery')) ?>" aria-label="Product gallery" title="Product gallery"><?= $navIcon('image') ?><span class="side-link-label">Product gallery</span></a><?php endif; ?>
    <?php if ($can('orders.view') || $can('orders.create') || $can('channels.manage') || $can('customers.view') || $can('returns.manage')): ?><div class="nav-label"><?= $navIcon('sales') ?><span class="nav-section-label">SALES</span></div><?php endif; ?>
    <?php if ($can('orders.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'orders' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>" aria-label="Orders" title="Orders"><?= $navIcon('receipt') ?><span class="side-link-label">Orders</span></a><a class="side-link <?= ($activeNav ?? '') === 'fulfillment' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/fulfillment')) ?>" aria-label="Fulfillment" title="Fulfillment"><?= $navIcon('package') ?><span class="side-link-label">Fulfillment</span></a><a class="side-link <?= ($activeNav ?? '') === 'invoices' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/invoices')) ?>" aria-label="Invoices" title="Invoices"><?= $navIcon('file') ?><span class="side-link-label">Invoices</span></a><?php endif; ?>
    <?php if ($can('channels.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'channels' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/channels')) ?>" aria-label="Sales channels" title="Sales channels"><?= $navIcon('share') ?><span class="side-link-label">Sales channels</span></a><?php endif; ?>
    <?php if ($can('customers.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'customers' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/customers')) ?>" aria-label="Customers" title="Customers"><?= $navIcon('users') ?><span class="side-link-label">Customers</span></a><?php endif; ?>
    <?php if ($can('returns.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'returns' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/returns')) ?>" aria-label="Returns" title="Returns"><?= $navIcon('return') ?><span class="side-link-label">Returns</span></a><?php endif; ?>
    <?php if ($can('inventory.view') || $can('purchases.manage') || $can('couriers.manage')): ?><div class="nav-label"><?= $navIcon('operations') ?><span class="nav-section-label">OPERATIONS</span></div><?php endif; ?>
    <?php if ($can('inventory.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'inventory' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/inventory')) ?>" aria-label="Inventory" title="Inventory"><?= $navIcon('warehouse') ?><span class="side-link-label">Inventory</span></a><?php endif; ?>
    <?php if ($can('purchases.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'suppliers' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/suppliers')) ?>" aria-label="Suppliers" title="Suppliers"><?= $navIcon('store') ?><span class="side-link-label">Suppliers</span></a><?php endif; ?>
    <?php if ($can('couriers.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'couriers' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/couriers')) ?>" aria-label="Couriers" title="Couriers"><?= $navIcon('truck') ?><span class="side-link-label">Couriers</span></a><a class="side-link <?= ($activeNav ?? '') === 'shipments' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/shipments')) ?>" aria-label="Shipments and tracking" title="Shipments and tracking"><?= $navIcon('package') ?><span class="side-link-label">Shipments &amp; tracking</span></a><a class="side-link <?= ($activeNav ?? '') === 'courier-tracking' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/courier-tracking')) ?>" aria-label="Courier parcel tracking" title="Courier parcel tracking"><?= $navIcon('truck') ?><span class="side-link-label">Courier tracking</span></a><a class="side-link <?= ($activeNav ?? '') === 'courier-reconciliation' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/courier-reconciliation')) ?>" aria-label="Courier reconciliation and accounts" title="Courier reconciliation and accounts"><?= $navIcon('wallet') ?><span class="side-link-label">Courier accounts</span></a><?php endif; ?>
    <?php if ($can('finance.view') || $can('reports.view')): ?><div class="nav-label"><?= $navIcon('wallet') ?><span class="nav-section-label">FINANCE</span></div><?php endif; ?>
    <?php if ($can('finance.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'finance' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/finance')) ?>" aria-label="Accounts" title="Accounts"><?= $navIcon('wallet') ?><span class="side-link-label">Accounts</span></a><?php endif; ?>
    <?php if ($can('reports.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'reports' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/reports')) ?>" aria-label="Reports" title="Reports"><?= $navIcon('chart') ?><span class="side-link-label">Reports</span></a><?php endif; ?>
    <?php if ($can('reports.view')): ?><div class="nav-label"><?= $navIcon('chart') ?><span class="nav-section-label">ANALYTICS</span></div>
      <a class="side-link <?= ($activeNav ?? '') === 'analytics-customers' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/analytics/customers')) ?>" aria-label="Customer analytics" title="Customer analytics"><?= $navIcon('users') ?><span class="side-link-label">Customer analytics</span></a>
      <a class="side-link <?= ($activeNav ?? '') === 'analytics-articles' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/analytics/articles')) ?>" aria-label="Article breakdown" title="Article breakdown"><?= $navIcon('box') ?><span class="side-link-label">Article breakdown</span></a>
      <a class="side-link <?= ($activeNav ?? '') === 'analytics-sizes' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/analytics/sizes')) ?>" aria-label="Size breakdown" title="Size breakdown"><?= $navIcon('sliders') ?><span class="side-link-label">Size breakdown</span></a><?php endif; ?>
    <?php if ($can('reports.view')): ?><a class="side-link <?= ($activeNav ?? '') === 'analytics-areas' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/analytics/areas')) ?>" aria-label="Area analytics" title="Area analytics"><?= $navIcon('warehouse') ?><span class="side-link-label">Area analytics</span></a><?php endif; ?>
    <?php if ($can('settings.manage') || $can('staff.manage') || $isWorkspaceOwner): ?><div class="nav-label"><?= $navIcon('admin') ?><span class="nav-section-label">ADMIN</span></div><?php endif; ?>
    <?php if ($can('settings.manage')): ?><?php $settingsUnlocked = !empty($hasWorkspaceSettingsAccess); ?><a class="side-link <?= ($activeNav ?? '') === 'settings' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to($settingsUnlocked ? '/settings' : '/subscription')) ?>" aria-label="Workspace settings<?= $settingsUnlocked ? '' : ', Unlock' ?>" title="Workspace settings<?= $settingsUnlocked ? '' : ' · Unlock' ?>"><?= $navIcon('settings') ?><span class="side-link-label">Workspace settings<?php if (!$settingsUnlocked): ?> <span class="workspace-settings-unlock">Unlock</span><?php endif; ?></span></a><?php endif; ?>
    <?php if ($can('staff.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'staff' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/staff')) ?>" aria-label="Staff" title="Staff"><?= $navIcon('users') ?><span class="side-link-label">Staff</span></a><?php endif; ?>
    <?php if ($can('settings.manage')): ?><a class="side-link <?= ($activeNav ?? '') === 'subscription' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/subscription')) ?>" aria-label="Subscription" title="Subscription"><?= $navIcon('crown') ?><span class="side-link-label">Subscription</span></a><?php endif; ?>
    <?php if ($isWorkspaceOwner): ?><a class="side-link <?= ($activeNav ?? '') === 'support' ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/support')) ?>" aria-label="Support" title="Support"><?= $navIcon('help') ?><span class="side-link-label">Support</span></a><?php endif; ?>
  </aside>
  <button class="sidebar-scrim" type="button" aria-label="Close navigation"></button>
  <section class="main">
    <header class="topbar">
      <div class="topbar-workspace"><button class="mobile-menu-toggle" id="mobile-menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="fw-semibold"><?= $e($business['name'] ?? 'Workspace') ?></div></div>
      <div class="topbar-actions">
        <nav class="topbar-quicklinks" aria-label="Order quick links">
          <?php if ($can('orders.create')): ?><a href="<?= $e(\App\Helpers\Url::to('/orders/new')) ?>">+ New order</a><?php endif; ?>
          <?php if ($can('orders.view')): ?><a href="<?= $e(\App\Helpers\Url::to('/fulfillment')) ?>">Fulfillment</a><?php endif; ?>
        </nav>
        <form method="post" action="<?= $e(\App\Helpers\Url::to('/logout')) ?>">
          <?= \App\Helpers\Csrf::input() ?>
          <button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button>
        </form>
      </div>
    </header>
<?php endif; ?>
