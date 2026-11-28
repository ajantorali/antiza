<?php
use App\Helpers\Csrf;
use App\Helpers\Url;
$isEdit = (bool) ($isEdit ?? is_array($product));
$formValues = $formValues ?? [];
$title = ($isEdit ? 'Edit product' : 'Add product') . ' - Antiza';
$authenticated = true;
$activeNav = 'products';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$value = static fn (string $key, mixed $default = ''): mixed => $formValues[$key] ?? $product[$key] ?? $default;
$findUnit = static function (array $baseUnits, array $names): ?array {
    foreach ($baseUnits as $baseUnit) {
        if (in_array(strtolower($baseUnit['name']), $names, true)) {
            return $baseUnit;
        }
    }
    return null;
};
$colorUnit = $findUnit($baseUnits, ['color', 'colour']);
$sizeUnit = $findUnit($baseUnits, ['size']);
$matrixStocks = is_array($matrixStocks ?? null) ? $matrixStocks : [];
$selectedColorValueIds = array_map('intval', is_array($selectedColorValueIds ?? null) ? $selectedColorValueIds : []);
$selectedSizeValueIds = array_map('intval', is_array($selectedSizeValueIds ?? null) ? $selectedSizeValueIds : []);
$primaryWarehouseId = (int) ($primaryWarehouseId ?? 0);
$primaryWarehouseName = (string) ($primaryWarehouseName ?? '');
$colorImages = [];
foreach (($images ?? []) as $image) {
    if (!empty($image['color_name'])) {
        $colorKey = strtolower((string) $image['color_name']);
        if (!isset($colorImages[$colorKey])) {
            $colorImages[$colorKey] = Url::to('/' . $image['file_path']);
        }
    }
}
$otherBaseUnits = array_values(array_filter($baseUnits, static function (array $baseUnit): bool {
    return !in_array(strtolower((string) $baseUnit['name']), ['color', 'colour', 'size'], true);
}));
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
      <a class="small text-decoration-none" href="<?= $e(Url::to('/products')) ?>">← Product management</a>
      <h1 class="h3 fw-bold mt-2 mb-1"><?= $isEdit ? 'Edit product' : 'Create product' ?></h1>
      <div class="text-secondary"><?= $isEdit ? 'Update catalog details, variants and product images.' : 'Add product details, pricing, inventory and gallery images.' ?></div>
    </div>
    <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/base-units')) ?>">Manage base units</a>
  </div>
  <?php if ($error): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>

  <form method="post" action="<?= $e(Url::to($isEdit ? '/products/update' : '/products')) ?>" enctype="multipart/form-data">
    <?= Csrf::input() ?>
    <?php if ($isEdit): ?><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><?php endif; ?>

    <div class="row g-4">
      <div class="col-xl-8">
        <section class="card border-0 shadow-sm p-4 mb-4">
          <div class="section-kicker">PRODUCT INFORMATION</div>
          <h2 class="h5 fw-bold mt-1 mb-4">General details</h2>
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label" for="product-name">Product name <span class="text-danger">*</span></label>
              <input class="form-control" id="product-name" name="name" maxlength="180" value="<?= $e($value('name')) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label" for="product-code">Article / code</label>
              <input class="form-control" id="product-code" name="code" maxlength="80" value="<?= $e($value('code')) ?>" placeholder="e.g. SUN-001">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="product-category">Category / subcategory</label>
              <select class="form-select" id="product-category" name="category_id">
                <option value="">Uncategorized</option>
                <?php foreach (($categories ?? []) as $category): $categoryId=(string)$category['id']; $categoryLabel=!empty($category['parent_name'])?$category['parent_name'].' / '.$category['name']:$category['name']; ?>
                  <option value="<?= (int)$category['id'] ?>" <?= (string)$value('category_id', '') === $categoryId ? 'selected' : '' ?>><?= $e($categoryLabel) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!$categories): ?><div class="form-text">Add categories from Product management.</div><?php endif; ?>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="product-brand">Brand</label>
              <select class="form-select" id="product-brand" name="brand_id">
                <option value="">No brand</option>
                <?php foreach (($brands ?? []) as $brand): ?>
                  <option value="<?= (int)$brand['id'] ?>" <?= (string)$value('brand_id', '') === (string)$brand['id'] ? 'selected' : '' ?>><?= $e($brand['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!$brands): ?><div class="form-text">Add brands from the <a href="<?= $e(Url::to('/base-units')) ?>">Base units</a> page.</div><?php endif; ?>
            </div>
            <div class="col-12">
              <label class="form-label" for="product-website">Default website link</label>
              <input class="form-control" id="product-website" name="website_url" inputmode="url" maxlength="2048" value="<?= $e($value('website_url')) ?>" placeholder="example.com/product">
              <div class="form-text">A missing protocol is automatically saved as https://.</div>
            </div>
            <div class="col-12">
              <label class="form-label" for="product-description">Description</label>
              <textarea class="form-control" id="product-description" name="description" rows="4" maxlength="10000" placeholder="Product details, materials, care instructions..."><?= $e($value('description')) ?></textarea>
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="product-unit">Selling unit</label>
              <input class="form-control" id="product-unit" name="unit" maxlength="30" value="<?= $e($value('unit', 'pcs')) ?>" placeholder="pcs">
            </div>
            <div class="col-sm-6">
              <label class="form-label" for="product-status">Status</label>
              <select class="form-select" id="product-status" name="status">
                <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'archived' => 'Archived'] as $statusValue => $statusLabel): ?>
                  <option value="<?= $e($statusValue) ?>" <?= $value('status', 'active') === $statusValue ? 'selected' : '' ?>><?= $e($statusLabel) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </section>

        <section class="card border-0 shadow-sm p-4 mb-4">
          <div class="section-kicker">PRICING &amp; INVENTORY</div>
          <h2 class="h5 fw-bold mt-1 mb-4">Prices and stock</h2>
          <div class="row g-3">
            <div class="col-sm-6 col-lg-3">
              <label class="form-label" for="purchase-price">Cost price</label>
              <input class="form-control" type="number" step="0.0001" min="0" id="purchase-price" name="purchase_price" value="<?= $e($value('purchase_price', '0')) ?>" required>
            </div>
            <div class="col-sm-6 col-lg-3">
              <label class="form-label" for="selling-price">Selling price <span class="text-danger">*</span></label>
              <input class="form-control" type="number" step="0.0001" min="0" id="selling-price" name="selling_price" value="<?= $e($value('selling_price', '0')) ?>" required>
            </div>
            <div class="col-sm-6 col-lg-3">
              <label class="form-label" for="discount-price">Offer price</label>
              <input class="form-control" type="number" step="0.0001" min="0" id="discount-price" name="discount_price" value="<?= $e($value('discount_price')) ?>" placeholder="Optional">
            </div>
            <div class="col-sm-6 col-lg-3">
              <label class="form-label" for="product-weight">Weight</label>
              <input class="form-control" type="number" step="0.0001" min="0" id="product-weight" name="weight" value="<?= $e($value('weight')) ?>" placeholder="Optional">
            </div>
            <?php if (!$isEdit): ?>
              <div class="col-md-6">
                <label class="form-label" for="product-sku">Default variant SKU <span class="text-danger">*</span></label>
                <input class="form-control" id="product-sku" name="sku" maxlength="100" value="<?= $e($value('sku')) ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="opening-stock">Opening stock</label>
                <input class="form-control" type="number" step="0.0001" min="0" id="opening-stock" name="opening_stock" value="<?= $e($value('opening_stock', '0')) ?>" required>
              </div>
            <?php endif; ?>
          </div>
          <?php if (!$isEdit): ?><div class="form-text mt-3">Opening stock is recorded in the stock movement history.</div><?php endif; ?>
          <div class="form-text mt-2">Cost, selling and offer prices are shared by every size and color of this product.</div>
        </section>

      </div>

      <div class="col-xl-4">
        <section class="card border-0 shadow-sm p-4 mb-4">
          <div class="section-kicker">PRODUCT MEDIA</div>
          <h2 class="h5 fw-bold mt-1 mb-2">Gallery images</h2>
          <p class="small text-secondary">Upload images and optionally associate them with a color and size.</p>
          <label class="form-label" for="product-images">Select images</label>
          <input class="form-control mb-2" id="product-images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="product-image-help">
          <div class="form-text mb-3" id="product-image-help">JPEG, PNG or WebP; maximum 5 MB each, up to 10 images per save.</div>
          <label class="form-label" for="image-color">Color</label>
          <select class="form-select mb-3" id="image-color" name="color_value_id">
            <option value="">General gallery image</option>
            <?php if ($colorUnit): foreach ($colorUnit['values'] as $baseValue): ?>
              <option value="<?= (int) $baseValue['id'] ?>"><?= $e($baseValue['value']) ?></option>
            <?php endforeach; endif; ?>
          </select>
          <label class="form-label" for="image-size">Size</label>
          <select class="form-select" id="image-size" name="size_value_id">
            <option value="">All sizes / general</option>
            <?php if ($sizeUnit): foreach ($sizeUnit['values'] as $baseValue): ?>
              <option value="<?= (int) $baseValue['id'] ?>"><?= $e($baseValue['value']) ?></option>
            <?php endforeach; endif; ?>
          </select>
          <?php if (!$colorUnit || !$sizeUnit): ?>
            <div class="form-text mt-3">Add Color and Size values from <a href="<?= $e(Url::to('/base-units')) ?>">Base units</a> to assign variant images.</div>
          <?php endif; ?>
        </section>

      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button class="btn btn-primary px-4" type="submit"><?= $isEdit ? 'Save product changes' : 'Create product' ?></button>
      <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/products')) ?>">Cancel</a>
    </div>
  </form>

  <?php if ($isEdit): ?>
    <div class="row g-4 mt-1">
      <div class="col-xl-8">
        <section class="card border-0 shadow-sm overflow-hidden">
          <div class="p-3 p-lg-4 border-bottom d-flex justify-content-between align-items-center gap-3">
            <div><h2 class="h5 fw-bold mb-1">Product images</h2><div class="small text-secondary">Remove images that are no longer part of this listing.</div></div>
            <span class="badge rounded-pill text-bg-light"><?= count($images) ?> images</span>
          </div>
          <?php if ($images): ?>
            <div class="row g-3 p-3 p-lg-4">
              <?php foreach ($images as $image): ?>
                <div class="col-6 col-md-4 col-xl-3">
                  <div class="border rounded-3 p-2 h-100">
                    <img src="<?= $e(Url::to('/' . $image['file_path'])) ?>" alt="" class="w-100 rounded object-fit-cover" style="height:140px" loading="lazy">
                    <div class="small fw-semibold mt-2"><?= $e(implode(' / ', array_filter([$image['color_name'], $image['size_name']])) ?: 'General image') ?></div>
                    <form method="post" action="<?= $e(Url::to('/products/images/delete')) ?>" class="mt-2" onsubmit="return confirm('Remove this product image?')">
                      <?= Csrf::input() ?>
                      <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                      <input type="hidden" name="image_id" value="<?= (int) $image['id'] ?>">
                      <button class="btn btn-sm btn-outline-danger w-100" type="submit">Remove image</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="p-4 small text-secondary">No gallery images uploaded yet.</div>
          <?php endif; ?>
        </section>

        <section class="card border-0 shadow-sm p-4 mt-4">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div><div class="section-kicker">VARIANT MATRIX</div><h2 class="h5 fw-bold mt-1 mb-1">Colors, sizes &amp; quantities</h2><div class="small text-secondary">Set stock for each color and size combination. Product prices stay the same for every variant.</div></div>
            <span class="badge rounded-pill text-bg-light"><?= count($variants) ?> variants</span>
          </div>
          <?php if (!$baseUnits): ?>
            <div class="alert alert-warning mb-0">Create Size and Color values on the <a href="<?= $e(Url::to('/base-units')) ?>">Base units</a> page first.</div>
          <?php else: ?>
            <form method="post" action="<?= $e(Url::to('/product-variants')) ?>" enctype="multipart/form-data" id="variant-matrix-form">
              <?= Csrf::input() ?>
              <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
              <?php if ($colorUnit && $sizeUnit): ?>
                <input type="hidden" name="matrix_purchase_price" id="matrix-purchase-price" value="<?= $e($product['purchase_price']) ?>">
                <input type="hidden" name="matrix_selling_price" id="matrix-selling-price" value="<?= $e($product['selling_price']) ?>">
                <input type="hidden" name="matrix_discount_price" id="matrix-discount-price" value="<?= $e($product['discount_price'] ?? '') ?>">
                <div class="row g-3 mb-3">
                  <?php foreach ([
                      ['unit' => $colorUnit, 'selected' => $selectedColorValueIds, 'class' => 'matrix-color-option'],
                      ['unit' => $sizeUnit, 'selected' => $selectedSizeValueIds, 'class' => 'matrix-size-option'],
                  ] as $dimension): ?>
                    <fieldset class="col-md-6">
                      <legend class="form-label fw-semibold"><?= $e($dimension['unit']['name']) ?></legend>
                      <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($dimension['unit']['values'] as $baseValue): ?>
                          <label class="form-check form-check-inline border rounded px-3 py-2 m-0">
                            <input class="form-check-input me-2 <?= $e($dimension['class']) ?>" type="checkbox"
                              name="attributes[<?= (int) $dimension['unit']['id'] ?>][]"
                              value="<?= (int) $baseValue['id'] ?>"
                              data-attribute-id="<?= (int) $dimension['unit']['id'] ?>"
                              data-value-id="<?= (int) $baseValue['id'] ?>"
                              data-value="<?= $e($baseValue['value']) ?>"
                              <?php if ($dimension['class'] === 'matrix-color-option'): ?>
                                data-image-url="<?= $e($colorImages[strtolower((string) $baseValue['value'])] ?? '') ?>"
                              <?php endif; ?>
                              <?= in_array((int) $baseValue['id'], $dimension['selected'], true) ? 'checked' : '' ?>>
                            <span class="form-check-label"><?= $e($baseValue['value']) ?></span>
                          </label>
                        <?php endforeach; ?>
                      </div>
                    </fieldset>
                  <?php endforeach; ?>
                </div>
                <?php if ($otherBaseUnits): ?>
                  <details class="mb-3">
                    <summary class="small fw-semibold text-primary">Additional variant options</summary>
                    <div class="row g-3 mt-1">
                      <?php foreach ($otherBaseUnits as $baseUnit): if (!$baseUnit['values']) continue; ?>
                        <fieldset class="col-md-6">
                          <legend class="form-label fw-semibold"><?= $e($baseUnit['name']) ?></legend>
                          <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($baseUnit['values'] as $baseValue): ?>
                              <label class="form-check form-check-inline border rounded px-3 py-2 m-0">
                                <input class="form-check-input me-2 matrix-extra-option" type="checkbox" name="attributes[<?= (int) $baseUnit['id'] ?>][]" value="<?= (int) $baseValue['id'] ?>"
                                  data-attribute-id="<?= (int) $baseUnit['id'] ?>" data-attribute-name="<?= $e($baseUnit['name']) ?>"
                                  data-value-id="<?= (int) $baseValue['id'] ?>" data-value="<?= $e($baseValue['value']) ?>">
                                <span class="form-check-label"><?= $e($baseValue['value']) ?></span>
                              </label>
                            <?php endforeach; ?>
                          </div>
                        </fieldset>
                      <?php endforeach; ?>
                    </div>
                  </details>
                <?php endif; ?>
                <div class="border rounded-3 bg-light p-3 mb-3">
                  <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                    <strong>Quantities Matrix</strong>
                    <span class="small text-secondary" id="matrix-combination-count">Choose colors and sizes</span>
                  </div>
                  <?php if ($primaryWarehouseName !== ''): ?><div class="small text-secondary mb-3">Warehouse: <?= $e($primaryWarehouseName) ?></div><?php endif; ?>
                  <div class="d-grid gap-3" id="variant-quantity-matrix">
                    <div class="small text-secondary">Select colors and sizes to enter quantities for each combination.</div>
                  </div>
                </div>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="variant-sku-prefix">SKU prefix</label>
                    <input class="form-control" id="variant-sku-prefix" name="sku_prefix" maxlength="30" value="<?= $e($product['code'] ?: '') ?>" placeholder="Optional">
                  </div>
                  <div class="col-md-6 d-flex align-items-end">
                    <button class="btn btn-outline-primary w-100" id="save-variant-matrix" type="submit" <?= !$primaryWarehouseId ? 'disabled' : '' ?>>Save color &amp; size matrix</button>
                  </div>
                </div>
                <div class="form-text mt-2">Stock changes are recorded in the inventory ledger. Only selected combinations are changed; unselected variants are kept.</div>
                <?php if (!$primaryWarehouseId): ?><div class="alert alert-warning mt-3 mb-0">Add an active warehouse before managing variant stock.</div><?php endif; ?>
                <script>
                (() => {
                  const matrix = document.getElementById('variant-quantity-matrix');
                  const count = document.getElementById('matrix-combination-count');
                  const submit = document.getElementById('save-variant-matrix');
                  const matrixForm = document.getElementById('variant-matrix-form');
                  const savedStocks = <?= json_encode($matrixStocks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                  const hasWarehouse = <?= $primaryWarehouseId > 0 ? 'true' : 'false' ?>;
                  const colors = [...document.querySelectorAll('.matrix-color-option')];
                  const sizes = [...document.querySelectorAll('.matrix-size-option')];
                  const extraOptions = [...document.querySelectorAll('.matrix-extra-option')];
                  const selected = options => options.filter(option => option.checked).map(option => ({
                    attributeId: Number(option.dataset.attributeId),
                    id: Number(option.dataset.valueId),
                    label: option.dataset.value,
                    attributeName: option.dataset.attributeName || '',
                    image: option.dataset.imageUrl || ''
                  }));
                  const selectedExtraCombinations = () => {
                    const groups = new Map();
                    selected(extraOptions).forEach(option => {
                      if (!groups.has(option.attributeId)) groups.set(option.attributeId, []);
                      groups.get(option.attributeId).push(option);
                    });
                    return [...groups.values()].reduce(
                      (combinations, group) => combinations.flatMap(combination => group.map(option => [...combination, option])),
                      [[]]
                    );
                  };
                  const stockKey = (color, size, extra) => [[color.attributeId, color.id], [size.attributeId, size.id], ...extra.map(option => [option.attributeId, option.id])]
                    .sort((left, right) => left[0] - right[0])
                    .map(pair => `${pair[0]}_${pair[1]}`).join('__');
                  const makeQuantity = (color, size, extra) => {
                    const key = stockKey(color, size, extra);
                    const field = document.createElement('div');
                    field.className = 'col-6 col-md-4 col-lg-3';
                    const label = document.createElement('label');
                    label.className = 'form-label small mb-1';
                    label.textContent = `Size ${size.label}`;
                    const input = document.createElement('input');
                    input.className = 'form-control form-control-sm';
                    input.type = 'number';
                    input.min = '0';
                    input.step = '0.0001';
                    input.name = `stock_matrix[${key}]`;
                    input.value = savedStocks[key] ?? '0';
                    input.required = true;
                    label.appendChild(input);
                    field.appendChild(label);
                    return field;
                  };
                  const render = () => {
                    const selectedColors = selected(colors);
                    const selectedSizes = selected(sizes);
                    const extraCombinations = selectedExtraCombinations();
                    const extraGroupCount = new Set(selected(extraOptions).map(option => option.attributeId)).size;
                    const savedImageInputs = new Map([...matrix.querySelectorAll('input[type="file"]')].map(input => [input.name, input]));
                    matrix.replaceChildren();
                    count.textContent = `${selectedColors.length} colors × ${selectedSizes.length} sizes${extraGroupCount ? ` × ${extraCombinations.length} extra option combinations` : ''}`;
                    submit.disabled = !hasWarehouse || !selectedColors.length || !selectedSizes.length;
                    if (!selectedColors.length || !selectedSizes.length) {
                      const empty = document.createElement('div');
                      empty.className = 'small text-secondary';
                      empty.textContent = 'Select at least one color and one size to build the stock matrix.';
                      matrix.appendChild(empty);
                      return;
                    }
                    for (const color of selectedColors) {
                      extraCombinations.forEach((extra, extraIndex) => {
                        const card = document.createElement('section');
                        card.className = 'border rounded-3 bg-white p-3';
                        const heading = document.createElement('div');
                        heading.className = 'd-flex justify-content-between align-items-center gap-3 mb-3';
                        const title = document.createElement('strong');
                        title.textContent = [color.label, ...extra.map(option => `${option.attributeName}: ${option.label}`)].join(' / ');
                        heading.appendChild(title);
                        if (extraIndex === 0) {
                          const photo = document.createElement('div');
                          photo.className = 'd-flex align-items-center gap-2';
                          if (color.image) {
                            const image = document.createElement('img');
                            image.src = color.image;
                            image.alt = `${color.label} product`;
                            image.className = 'rounded border';
                            image.width = 52;
                            image.height = 52;
                            image.style.objectFit = 'cover';
                            photo.appendChild(image);
                          }
                          const imageLabel = document.createElement('label');
                          imageLabel.className = 'small text-primary text-decoration-underline';
                          imageLabel.textContent = color.image ? 'Change image' : 'Add image';
                          const inputName = `color_images[${color.id}]`;
                          const imageInput = savedImageInputs.get(inputName) || document.createElement('input');
                          imageInput.type = 'file';
                          imageInput.name = inputName;
                          imageInput.accept = 'image/jpeg,image/png,image/webp';
                          imageInput.className = 'visually-hidden';
                          imageLabel.appendChild(imageInput);
                          photo.appendChild(imageLabel);
                          heading.appendChild(photo);
                        }
                        card.appendChild(heading);
                        const grid = document.createElement('div');
                        grid.className = 'row g-2';
                        for (const size of selectedSizes) {
                          grid.appendChild(makeQuantity(color, size, extra));
                        }
                        card.appendChild(grid);
                        matrix.appendChild(card);
                      });
                    }
                  };
                  [...colors, ...sizes, ...extraOptions].forEach(option => option.addEventListener('change', render));
                  matrixForm.addEventListener('submit', () => {
                    document.getElementById('matrix-purchase-price').value = document.getElementById('purchase-price').value;
                    document.getElementById('matrix-selling-price').value = document.getElementById('selling-price').value;
                    document.getElementById('matrix-discount-price').value = document.getElementById('discount-price').value;
                  });
                  render();
                })();
                </script>
              <?php else: ?>
                <div class="row g-3 mb-3">
                  <?php foreach ($baseUnits as $baseUnit): if (!$baseUnit['values']) continue; ?>
                    <fieldset class="col-md-6">
                      <legend class="form-label fw-semibold"><?= $e($baseUnit['name']) ?></legend>
                      <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($baseUnit['values'] as $baseValue): ?>
                          <label class="form-check form-check-inline border rounded px-3 py-2 m-0">
                            <input class="form-check-input me-2" type="checkbox" name="attributes[<?= (int) $baseUnit['id'] ?>][]" value="<?= (int) $baseValue['id'] ?>">
                            <span class="form-check-label"><?= $e($baseValue['value']) ?></span>
                          </label>
                        <?php endforeach; ?>
                      </div>
                    </fieldset>
                  <?php endforeach; ?>
                </div>
                <div class="row g-3">
                  <div class="col-md-4"><label class="form-label" for="variant-sku-prefix">SKU prefix</label><input class="form-control" id="variant-sku-prefix" name="sku_prefix" maxlength="30" value="<?= $e($product['code'] ?: '') ?>" placeholder="Optional"></div>
                  <div class="col-md-4"><label class="form-label" for="variant-opening-stock">Opening stock each</label><input class="form-control" type="number" step="0.0001" min="0" id="variant-opening-stock" name="variant_opening_stock" value="0" required></div>
                  <div class="col-md-4 d-flex align-items-end"><button class="btn btn-outline-primary w-100" type="submit">Generate selected variants</button></div>
                </div>
              <?php endif; ?>
            </form>
          <?php endif; ?>
        </section>
      </div>
      <div class="col-xl-4">
        <section class="card border-0 shadow-sm p-4">
          <div class="section-kicker">VARIANT PHOTO GUIDE</div>
          <h2 class="h6 fw-bold mt-1">Images by size and color</h2>
          <p class="small text-secondary mb-0">Add or change a photo directly in each color card. General gallery images can still be uploaded above.</p>
        </section>
      </div>
    </div>

    <details class="card border-0 shadow-sm overflow-hidden mt-4">
      <summary class="p-3 p-lg-4 border-bottom">
        <div class="section-kicker">SKU INVENTORY</div>
        <h2 class="h5 fw-bold mt-1 mb-1">Variant stock and identifiers</h2>
        <div class="small text-secondary">Advanced: edit individual SKU, barcode, warehouse stock and status. Prices are shared across all variants.</div>
      </summary>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Variant</th><th>SKU / barcode</th><th>Warehouse</th><th>On hand</th><th>Reserved</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($variants as $variant): ?>
              <?php $combination = json_decode((string) $variant['attribute_combination_json'], true); $combination = is_array($combination) ? $combination : []; ?>
              <?php $variantFormId = 'variant-form-' . (int) $variant['id']; ?>
              <tr>
                <td><?php if ($combination): ?><div class="variant-attribute-list"><?php foreach ($combination as $attributeName => $attributeValue): ?><span class="variant-attribute-chip"><small><?= $e($attributeName) ?></small><?= $e($attributeValue) ?></span><?php endforeach; ?></div><?php else: ?><span class="text-secondary">Default variant</span><?php endif; ?></td>
                <td>
                  <div class="d-flex flex-column gap-2" style="min-width:180px">
                    <input class="form-control form-control-sm" form="<?= $e($variantFormId) ?>" name="sku" value="<?= $e($variant['sku']) ?>" maxlength="100" aria-label="SKU" required>
                    <input class="form-control form-control-sm" form="<?= $e($variantFormId) ?>" name="barcode" value="<?= $e($variant['barcode'] ?? '') ?>" maxlength="100" aria-label="Barcode" placeholder="Barcode">
                  </div>
                </td>
                <td><?= $e($variant['warehouse_name'] ?? 'No warehouse') ?></td>
                <td><input class="form-control form-control-sm" form="<?= $e($variantFormId) ?>" type="number" step="0.0001" min="<?= $e($variant['reserved_quantity'] ?? 0) ?>" name="stock_quantity" value="<?= $e($variant['quantity'] ?? 0) ?>" style="width:110px" aria-label="Stock quantity"></td>
                <td><?= number_format((float) ($variant['reserved_quantity'] ?? 0), 2) ?></td>
                <td><select class="form-select form-select-sm" form="<?= $e($variantFormId) ?>" name="status" style="width:120px"><option value="active" <?= $variant['status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $variant['status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option><option value="archived" <?= $variant['status'] === 'archived' ? 'selected' : '' ?>>Archived</option></select></td>
                <td><form id="<?= $e($variantFormId) ?>" method="post" action="<?= $e(Url::to('/product-variants/update')) ?>">
                  <?= Csrf::input() ?>
                  <input type="hidden" name="variant_id" value="<?= (int) $variant['id'] ?>">
                  <input type="hidden" name="warehouse_id" value="<?= (int) $variant['warehouse_id'] ?>">
                  <button class="btn btn-sm btn-primary" type="submit">Save</button>
                </form></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$variants): ?><tr><td colspan="7" class="text-center text-secondary py-4">No variants created yet. Select size and color options above to generate them.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </details>
  <?php endif; ?>
</main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
