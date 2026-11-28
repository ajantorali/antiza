<?php
use App\Helpers\Url;
$title = 'Product management - Antiza';
$authenticated = true;
$activeNav = 'products';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
      <div class="section-kicker">CATALOG</div>
      <h1 class="h3 fw-bold mb-1">Product management</h1>
      <div class="text-secondary">Manage products, pricing and variants for <?= $e($business['name']) ?>.</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/base-units')) ?>">Base units</a>
      <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/product-gallery')) ?>">Product gallery</a>
      <a class="btn btn-primary" href="<?= $e(Url::to('/products/create')) ?>">+ Add product</a>
    </div>
  </div>

  <?php if ($error): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>
  <section class="card overflow-hidden border-0 shadow-sm">
    <div class="p-3 p-lg-4 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <h2 class="h5 fw-bold mb-1">Products</h2>
        <div class="small text-secondary"><?= number_format(count($products)) ?> records</div>
      </div>
      <form method="get" action="<?= $e(Url::to('/products')) ?>" class="d-flex gap-2" role="search">
        <input class="form-control" type="search" name="q" value="<?= $e($search) ?>" placeholder="Search product, code, category or brand" aria-label="Search products">
        <button class="btn btn-outline-primary" type="submit">Search</button>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light">
          <tr><th>Product</th><th>Article / code</th><th>Category</th><th>Brand</th><th>Variants</th><th>Available stock</th><th>Price</th><th>Status</th><th class="text-end">Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($products as $product): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-3">
                  <?php if ($product['image_path']): ?>
                    <img src="<?= $e(Url::to('/' . $product['image_path'])) ?>" alt="" width="52" height="52" class="rounded object-fit-cover" loading="lazy">
                  <?php else: ?>
                    <span class="rounded bg-light d-inline-flex align-items-center justify-content-center text-secondary" style="width:52px;height:52px" aria-hidden="true">&#128444;</span>
                  <?php endif; ?>
                  <span class="fw-semibold"><?= $e($product['name']) ?></span>
                </div>
              </td>
              <td><?= $e($product['code'] ?: '—') ?></td>
              <td><?= $e($product['category_name'] ?: 'Uncategorized') ?></td>
              <td><?php if ($product['brand_name']): ?><span class="badge rounded-pill brand-chip"><?= $e($product['brand_name']) ?></span><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
              <td><span class="badge rounded-pill text-bg-light"><?= number_format((int) $product['variants']) ?> SKU</span></td>
              <td><strong><?= number_format((float) $product['available_stock'], 2) ?></strong> <span class="small text-secondary"><?= $e($product['unit']) ?></span></td>
              <td>
                <span class="fw-semibold"><?= $e($business['currency']) ?> <?= number_format((float) ($product['discount_price'] ?? $product['selling_price']), 2) ?></span>
                <?php if ($product['discount_price'] !== null): ?><div class="small text-secondary text-decoration-line-through"><?= $e($business['currency']) ?> <?= number_format((float) $product['selling_price'], 2) ?></div><?php endif; ?>
              </td>
              <td><span class="badge rounded-pill <?= $product['status'] === 'active' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $e(ucfirst($product['status'])) ?></span></td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= $e(Url::to('/products/edit?id=' . (int) $product['id'])) ?>">Edit product</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$products): ?>
            <tr><td colspan="9" class="text-center py-5">
              <div class="fw-semibold mb-1"><?= $search !== '' ? 'No matching products' : 'No products yet' ?></div>
              <div class="text-secondary small mb-3"><?= $search !== '' ? 'Try another search term.' : 'Create a product to start building your catalog.' ?></div>
              <?php if ($search === ''): ?><a class="btn btn-sm btn-primary" href="<?= $e(Url::to('/products/create')) ?>">Create your first product</a><?php endif; ?>
            </td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
