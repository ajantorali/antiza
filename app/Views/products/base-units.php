<?php
use App\Helpers\Csrf;
use App\Helpers\Url;
$title = 'Base units - Antiza';
$authenticated = true;
$activeNav = 'base-units';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
      <div class="section-kicker">PRODUCT SETUP</div>
      <h1 class="h3 fw-bold mb-1">Base units</h1>
      <div class="text-secondary">Manage product options, categories, subcategories and brands in one place.</div>
    </div>
    <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/products')) ?>">Product management</a>
  </div>
  <?php if ($error): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <?php if (!empty($taxonomySuccess)): ?><div class="alert alert-success"><?= $e($taxonomySuccess) ?></div><?php endif; ?>
  <?php if (!empty($taxonomyError)): ?><div class="alert alert-danger"><?= $e($taxonomyError) ?></div><?php endif; ?>

  <div class="row g-3 mb-4">
    <div class="col-xl-7">
      <section class="card border-0 shadow-sm p-3 p-lg-4 h-100">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
          <div><div class="section-kicker">PRODUCT TAXONOMY</div><h2 class="h5 fw-bold mt-1 mb-1">Categories &amp; subcategories</h2><div class="small text-secondary">Organize products into catalog groups.</div></div>
          <span class="badge rounded-pill text-bg-light"><?= count($categories ?? []) ?> active</span>
        </div>
        <?php if ($can('products.create')): ?>
          <form class="row g-2 align-items-end mb-3" method="post" action="<?= $e(Url::to('/products/taxonomy')) ?>">
            <?= Csrf::input() ?><input type="hidden" name="return_to" value="base-units"><input type="hidden" name="taxonomy_type" value="category">
            <div class="col-md-5"><label class="form-label small" for="new-category-name">Category name</label><input class="form-control" id="new-category-name" name="name" maxlength="150" placeholder="e.g. Clothing" required></div>
            <div class="col-md-4"><label class="form-label small" for="new-category-parent">Parent category</label><select class="form-select" id="new-category-parent" name="parent_id"><option value="">Top level</option><?php foreach (($categories ?? []) as $category): if (!empty($category['parent_id'])) continue; ?><option value="<?= (int) $category['id'] ?>"><?= $e($category['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3 d-grid"><button class="btn btn-primary" type="submit">Add category</button></div>
          </form>
        <?php endif; ?>
        <div class="taxonomy-chip-list"><?php foreach (($categories ?? []) as $category): ?><span class="taxonomy-chip"><?= $e(!empty($category['parent_name']) ? $category['parent_name'] . ' / ' . $category['name'] : $category['name']) ?></span><?php endforeach; ?><?php if (empty($categories)): ?><span class="small text-secondary">No categories yet.</span><?php endif; ?></div>
      </section>
    </div>
    <div class="col-xl-5">
      <section class="card border-0 shadow-sm p-3 p-lg-4 h-100">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
          <div><div class="section-kicker">BRAND DIRECTORY</div><h2 class="h5 fw-bold mt-1 mb-1">Brands</h2><div class="small text-secondary">Keep product brand names consistent.</div></div>
          <span class="badge rounded-pill text-bg-light"><?= count($brands ?? []) ?> active</span>
        </div>
        <?php if ($can('products.create')): ?>
          <form class="row g-2 align-items-end mb-3" method="post" action="<?= $e(Url::to('/products/taxonomy')) ?>">
            <?= Csrf::input() ?><input type="hidden" name="return_to" value="base-units"><input type="hidden" name="taxonomy_type" value="brand">
            <div class="col"><label class="form-label small" for="new-brand-name">Brand name</label><input class="form-control" id="new-brand-name" name="name" maxlength="150" placeholder="e.g. North Star" required></div>
            <div class="col-auto d-grid"><button class="btn btn-primary" type="submit">Add brand</button></div>
          </form>
        <?php endif; ?>
        <div class="taxonomy-chip-list"><?php foreach (($brands ?? []) as $brand): ?><span class="taxonomy-chip brand-chip"><?= $e($brand['name']) ?></span><?php endforeach; ?><?php if (empty($brands)): ?><span class="small text-secondary">No brands yet.</span><?php endif; ?></div>
      </section>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-xl-8">
      <?php foreach ($baseUnits as $baseUnit): ?>
        <section class="card border-0 shadow-sm p-4 mb-3">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
              <span class="badge rounded-pill text-bg-light">Base unit</span>
              <h2 class="h5 fw-bold mt-2 mb-1"><?= $e($baseUnit['name']) ?></h2>
              <div class="small text-secondary"><?= count($baseUnit['values']) ?> option<?= count($baseUnit['values']) === 1 ? '' : 's' ?></div>
            </div>
            <?php if ($baseUnit['values']): ?>
              <div class="d-flex flex-wrap gap-2 justify-content-end">
                <?php foreach ($baseUnit['values'] as $baseValue): ?><span class="badge rounded-pill text-bg-light px-3 py-2"><?= $e($baseValue['value']) ?></span><?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <form method="post" action="<?= $e(Url::to('/product-attributes/update')) ?>">
            <?= Csrf::input() ?>
            <input type="hidden" name="attribute_id" value="<?= (int) $baseUnit['id'] ?>">
            <div class="row g-2 align-items-end">
              <div class="col-md-4">
                <label class="form-label" for="attribute-name-<?= (int) $baseUnit['id'] ?>">Name</label>
                <input class="form-control" id="attribute-name-<?= (int) $baseUnit['id'] ?>" name="attribute_name" value="<?= $e($baseUnit['name']) ?>" maxlength="100" required>
              </div>
              <div class="col-md">
                <label class="form-label" for="attribute-values-<?= (int) $baseUnit['id'] ?>">Add or keep values</label>
                <input class="form-control" id="attribute-values-<?= (int) $baseUnit['id'] ?>" name="attribute_values" value="<?= $e(implode(', ', array_column($baseUnit['values'], 'value'))) ?>" maxlength="5000" required>
              </div>
              <div class="col-md-auto"><button class="btn btn-primary" type="submit">Save unit</button></div>
            </div>
            <div class="form-text mt-2">Existing values used by product variants are kept to protect inventory and order history.</div>
          </form>
          <form method="post" action="<?= $e(Url::to('/product-attributes/delete')) ?>" class="mt-3" onsubmit="return confirm('Delete this base unit? Only unused units can be deleted.')">
            <?= Csrf::input() ?>
            <input type="hidden" name="attribute_id" value="<?= (int) $baseUnit['id'] ?>">
            <button class="btn btn-sm btn-outline-danger" type="submit">Delete unused unit</button>
          </form>
        </section>
      <?php endforeach; ?>
      <?php if (!$baseUnits): ?><div class="card p-5 text-center text-secondary">No base units yet. Add Size and Color to enable product variants.</div><?php endif; ?>
    </div>

    <div class="col-xl-4">
      <section class="card border-0 shadow-sm p-4">
        <div class="section-kicker">NEW BASE UNIT</div>
        <h2 class="h5 fw-bold mt-1 mb-3">Add options</h2>
        <form method="post" action="<?= $e(Url::to('/product-attributes')) ?>">
          <?= Csrf::input() ?>
          <label class="form-label" for="new-attribute-name">Unit name</label>
          <input class="form-control mb-3" id="new-attribute-name" name="attribute_name" maxlength="100" placeholder="Size, Color, Material" required>
          <label class="form-label" for="new-attribute-values">Options</label>
          <textarea class="form-control mb-2" id="new-attribute-values" name="attribute_values" rows="4" placeholder="S, M, L, XL" required></textarea>
          <div class="form-text mb-3">Separate options with commas or new lines.</div>
          <button class="btn btn-primary w-100" type="submit">Create base unit</button>
        </form>
      </section>
    </div>
  </div>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
