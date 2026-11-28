<?php
$title = 'Workspace settings - Antiza';
$authenticated = true;
$activeNav = 'settings';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$logoUrl = static fn (string $path): string => \App\Helpers\Url::to('/' . ltrim($path, '/'));
?>
<main class="content">
  <div class="mb-4">
    <div class="section-kicker">WORKSPACE / APPEARANCE</div>
    <h1 class="h3 fw-bold mb-1">Workspace settings</h1>
    <div class="text-secondary">Personalize your workspace, manage logos and set the notes printed on invoices and PDFs.</div>
  </div>
  <?php if (!empty($success)): ?><div class="alert alert-success"><?= $e($success) ?></div><?php endif; ?>
  <?php if (!empty($error)): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= $e(\App\Helpers\Url::to('/settings/documents')) ?>" enctype="multipart/form-data">
    <?= \App\Helpers\Csrf::input() ?>
    <div class="row g-4">
      <div class="col-xl-8">
        <section class="card p-4 mb-4">
          <div class="section-kicker mb-2">PERSONALIZE WORKSPACE</div>
          <h2 class="h5 fw-bold mb-1">Choose a workspace theme</h2>
          <p class="small text-secondary mb-4">The selected theme is saved for <?= $e($business['name'] ?? 'this business') ?> and appears across the workspace for your team.</p>
          <div class="row g-3">
            <?php foreach ($workspaceThemes as $themeKey => $theme): ?>
              <div class="col-sm-6 col-lg-4">
                <label class="theme-choice d-block h-100" for="workspace-theme-<?= $e($themeKey) ?>">
                  <input class="visually-hidden" type="radio" id="workspace-theme-<?= $e($themeKey) ?>" name="workspace_theme" value="<?= $e($themeKey) ?>" <?= ($workspaceTheme ?? 'ocean') === $themeKey ? 'checked' : '' ?>>
                  <span class="theme-preview" style="--preview-brand:<?= $e($theme['brand']) ?>;--preview-soft:<?= $e($theme['soft']) ?>;--preview-page:<?= $e($theme['page']) ?>">
                    <span class="theme-preview-sidebar"></span><span class="theme-preview-main"><i></i><i></i><b></b></span>
                  </span>
                  <span class="d-flex justify-content-between align-items-center mt-3"><strong><?= $e($theme['name']) ?></strong><span class="theme-selected-mark" aria-hidden="true">✓</span></span>
                  <span class="small text-secondary d-block mt-1"><?= $e($theme['description']) ?></span>
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
        <section class="card p-4 mb-4">
          <div class="row align-items-end g-3">
            <div class="col-md-8"><div class="section-kicker mb-2">PRODUCT SHOWCASE</div><h2 class="h5 fw-bold mb-1">Gallery columns</h2><p class="small text-secondary mb-0">Choose how many product cards appear across the gallery on a desktop screen. Smaller screens automatically use fewer columns.</p></div>
            <div class="col-md-4"><label class="form-label fw-semibold" for="gallery_columns">Products per row</label><select class="form-select" id="gallery_columns" name="gallery_columns"><?php for ($columns = 1; $columns <= 6; $columns++): ?><option value="<?= $columns ?>" <?= (int) ($galleryColumns ?? 4) === $columns ? 'selected' : '' ?>><?= $columns ?> columns</option><?php endfor; ?></select></div>
          </div>
        </section>
        <section class="card p-4 mb-4">
          <div class="mb-3">
            <h2 class="h5 fw-bold mb-1">Brand logos</h2>
            <p class="small text-secondary mb-0">JPEG, PNG or WebP; up to 5 MB each. The workspace logo appears in the ERP sidebar.</p>
          </div>
          <div class="row g-4">
            <div class="col-md-6">
              <label class="form-label fw-semibold" for="system_logo">System / workspace logo</label>
              <input class="form-control" id="system_logo" name="system_logo" type="file" accept="image/jpeg,image/png,image/webp">
              <div class="form-text">Displayed in the application and used when no invoice logo is set.</div>
              <?php if (!empty($business['logo_path'])): ?>
                <div class="d-flex align-items-center gap-3 mt-3">
                  <img src="<?= $e($logoUrl((string) $business['logo_path'])) ?>" alt="Current workspace logo" style="max-width:90px;max-height:70px;object-fit:contain">
                  <label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="remove_system_logo" value="1"> Remove logo</label>
                </div>
              <?php endif; ?>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold" for="invoice_logo">Invoice sticker logo</label>
              <input class="form-control" id="invoice_logo" name="invoice_logo" type="file" accept="image/jpeg,image/png,image/webp">
              <div class="form-text">A separate logo for the printed invoice and memo.</div>
              <?php if (!empty($documentSettings['invoice_logo_path'])): ?>
                <div class="d-flex align-items-center gap-3 mt-3">
                  <img src="<?= $e($logoUrl((string) $documentSettings['invoice_logo_path'])) ?>" alt="Current invoice logo" style="max-width:90px;max-height:70px;object-fit:contain">
                  <label class="form-check-label small"><input class="form-check-input me-1" type="checkbox" name="remove_invoice_logo" value="1"> Remove logo</label>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </section>
        <section class="card p-4">
          <h2 class="h5 fw-bold mb-1">Invoice and PDF memo</h2>
          <p class="small text-secondary mb-4">These messages are printed on invoice stickers and can be reused by other workspace PDFs.</p>
          <div class="mb-3">
            <label class="form-label fw-semibold" for="invoice_title">Invoice heading</label>
            <input class="form-control" id="invoice_title" name="invoice_title" maxlength="40" required value="<?= $e($documentSettings['invoice_title']) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold" for="invoice_memo">Invoice memo</label>
            <textarea class="form-control" id="invoice_memo" name="invoice_memo" rows="3" maxlength="500" placeholder="Thank you for your order."><?= $e($documentSettings['invoice_memo']) ?></textarea>
            <div class="form-text">Printed near the bottom of each sticker.</div>
          </div>
          <div>
            <label class="form-label fw-semibold" for="pdf_memo">General PDF memo</label>
            <textarea class="form-control" id="pdf_memo" name="pdf_memo" rows="4" maxlength="1000" placeholder="General note to include on workspace PDF documents."><?= $e($documentSettings['pdf_memo']) ?></textarea>
            <div class="form-text">Shared document note for invoice and other generated PDFs.</div>
          </div>
        </section>
      </div>
      <div class="col-xl-4">
        <aside class="card p-4">
          <div class="section-kicker mb-2">PRINT FORMAT</div>
          <h2 class="h5 fw-bold">Compact shipping sticker</h2>
          <p class="text-secondary small">Each selected invoice prints on its own 3 &times; 4 inch page with a scan-ready barcode, customer details, order items and total.</p>
          <div class="rounded-3 border p-3 bg-light small">
            <strong class="d-block mb-1">Print tip</strong>
            Choose the matching 3 &times; 4 inch label size in your printer settings and enable background graphics for the full design.
          </div>
          <button class="btn btn-primary w-100 mt-4" type="submit">Save document settings</button>
        </aside>
      </div>
    </div>
  </form>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
