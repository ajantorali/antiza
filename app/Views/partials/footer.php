<?php if (!empty($authenticated)): ?>
  </section>
  <nav class="mobile-dock" aria-label="Quick navigation">
    <a class="mobile-dock-link <?= in_array(($activeNav ?? ''), ['welcome','dashboard'], true) ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/welcome')) ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3.5 10 8.5-7 8.5 7v10.5a1 1 0 0 1-1 1h-5.5v-6h-4v6H4.5a1 1 0 0 1-1-1V10Z"/></svg><span>Home</span>
    </a>
    <?php $isOrderComposer = str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/orders/new') || str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/orders/edit'); ?>
    <?php if ($can('orders.view')): ?><a class="mobile-dock-link <?= in_array(($activeNav ?? ''), ['orders','fulfillment'], true) && !$isOrderComposer ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14a1 1 0 0 1 1 1v15H4V5a1 1 0 0 1 1-1Z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg><span>Orders</span>
    </a><?php endif; ?>
    <?php if ($can('orders.create')): ?><a class="mobile-dock-link mobile-dock-create <?= $isOrderComposer ? 'active' : '' ?>" href="<?= $e(\App\Helpers\Url::to('/orders/new')) ?>">
      <span class="mobile-dock-create-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></span><span>New order</span>
    </a><?php endif; ?>
    <button class="mobile-dock-link mobile-dock-menu" id="mobile-dock-menu" type="button" aria-label="Open menu" aria-expanded="false">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="6" r="1"/><circle cx="5" cy="12" r="1"/><circle cx="5" cy="18" r="1"/><path d="M9 6h10M9 12h10M9 18h10"/></svg><span>Menu</span>
    </button>
  </nav>
</div>
<?php endif; ?>
<script>
// Bootstrap backdrops are attached to <body>. Keep modals at the same level so
// page-entry transforms and other stacking contexts cannot cover the dialog.
document.querySelectorAll('.modal').forEach((modal) => {
  if (modal.parentElement !== document.body) document.body.appendChild(modal);
});
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<?php if (!empty($authenticated)): ?>
<script>
(() => {
  const shell = document.querySelector('.app-shell');
  const toggle = document.getElementById('mobile-menu-toggle');
  const dockMenu = document.getElementById('mobile-dock-menu');
  const scrim = document.querySelector('.sidebar-scrim');
  const collapseToggle = document.getElementById('sidebar-collapse-toggle');
  if (!shell || !toggle || !scrim) return;
  const desktopSidebar = window.matchMedia('(min-width: 851px)');
  const sidebarStorageKey = 'todaycommerce.sidebar-collapsed';
  let preferCollapsed = false;
  try { preferCollapsed = localStorage.getItem(sidebarStorageKey) === '1'; } catch (_) {}
  const applySidebarWidth = () => {
    const collapsed = desktopSidebar.matches && preferCollapsed;
    shell.classList.toggle('sidebar-collapsed', collapsed);
    collapseToggle?.setAttribute('aria-pressed', String(collapsed));
    collapseToggle?.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    collapseToggle?.setAttribute('title', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
  };
  applySidebarWidth();
  collapseToggle?.addEventListener('click', () => {
    preferCollapsed = !shell.classList.contains('sidebar-collapsed');
    try { localStorage.setItem(sidebarStorageKey, preferCollapsed ? '1' : '0'); } catch (_) {}
    applySidebarWidth();
  });
  desktopSidebar.addEventListener?.('change', applySidebarWidth);
  const closeMenu = (restoreFocus = false) => {
    const wasOpen = shell.classList.contains('sidebar-open');
    shell.classList.remove('sidebar-open');
    document.body.classList.remove('navigation-open');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.setAttribute('aria-label', 'Open navigation');
    dockMenu?.setAttribute('aria-expanded', 'false');
    dockMenu?.setAttribute('aria-label', 'Open menu');
    if (restoreFocus && wasOpen) toggle.focus();
  };
  toggle.addEventListener('click', () => {
    const open = shell.classList.toggle('sidebar-open');
    document.body.classList.toggle('navigation-open', open);
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    dockMenu?.setAttribute('aria-expanded', String(open));
    dockMenu?.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    if (open) shell.querySelector('.sidebar .side-link')?.focus();
  });
  dockMenu?.addEventListener('click', () => toggle.click());
  scrim.addEventListener('click', () => closeMenu(true));
  shell.querySelectorAll('.sidebar .side-link').forEach(link => link.addEventListener('click', () => closeMenu()));
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeMenu(true); });
})();
</script>
<?php endif; ?>
</body>
</html>
