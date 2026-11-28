<?php
use App\Helpers\Url;
$title = 'Product gallery - Antiza';
$authenticated = true;
$activeNav = 'product-gallery';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$formatDigits = static fn (string $value): string => $value;
?>
<main class="content">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
      <div class="section-kicker">PRODUCT SHOWCASE</div>
      <h1 class="h3 fw-bold mb-1">Product gallery</h1>
      <div class="text-secondary">A read-only gallery for sharing product details. Manage products from Products &amp; inventory.</div>
    </div>
    <a class="btn btn-outline-secondary" href="<?= $e(Url::to('/products')) ?>">Back to products</a>
  </div>

  <?php if (!$products): ?>
    <div class="card p-5 text-center text-secondary">No active products to display yet.</div>
  <?php else: ?>
    <div class="card p-3 mb-4">
      <div class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label fw-semibold" for="product-gallery-color-search">Color</label><input class="form-control" id="product-gallery-color-search" type="search" placeholder="Search by color" autocomplete="off"></div>
        <div class="col-md-5"><label class="form-label fw-semibold" for="product-gallery-size-search">Size</label><input class="form-control" id="product-gallery-size-search" type="search" placeholder="Search by size" autocomplete="off"></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-secondary" id="product-gallery-search-clear" type="button">Clear filters</button></div>
      </div>
      <label class="form-label fw-semibold mb-2" for="product-gallery-search">Search products</label>
      <div class="input-group">
        <span class="input-group-text" aria-hidden="true">&#128269;</span>
        <input class="form-control" id="product-gallery-search" type="search" placeholder="Search by product name or code" autocomplete="off" aria-describedby="product-gallery-search-count">
      </div>
      <div class="small text-secondary mt-2" id="product-gallery-search-count" aria-live="polite"></div>
    </div>
    <div class="card p-5 text-center text-secondary mb-4" id="product-gallery-no-results" hidden>No products match your search.</div>
    <div class="product-gallery-grid" style="--gallery-columns:<?= max(1, min(6, (int) ($galleryColumns ?? 4))) ?>">
      <?php foreach ($products as $product): ?>
        <?php
          $offerPrice = $product['discount_price'] !== null ? $product['discount_price'] : $product['selling_price'];
          $priceText = rtrim(rtrim(number_format((float) $offerPrice, 2, '.', ''), '0'), '.');
          $colorText = $product['colors'] ? implode(', ', $product['colors']) : 'Not specified';
          $galleryColors = array_values(array_unique(array_filter(array_merge($product['colors'] ?? [], array_column($product['variants'] ?? [], 'color_name')))));
          $gallerySizes = array_values(array_unique(array_filter(array_column($product['variants'] ?? [], 'size_name'))));
          $article = $product['name'] . ($product['code'] ? ' / ' . $product['code'] : '');
          $availableUnits = array_sum(array_map(static fn (array $variant): float => (float) $variant['available'], $product['variants'] ?? []));
          $variantCount = count($product['variants'] ?? []);
          $sizeCount = count($gallerySizes);
          $mainImage = null;
          foreach ($product['images'] as $candidateImage) {
            if (empty($candidateImage['color_name']) && empty($candidateImage['size_name'])) { $mainImage = $candidateImage; break; }
          }
          $mainImage ??= $product['images'][0] ?? null;
          $detail = ['name'=>$product['name'],'code'=>$product['code'],'category'=>$product['category_name'],'brand'=>$product['brand_name'],'description'=>$product['description'],'currency'=>$business['currency'], 'images'=>array_map(static fn($image)=>['url'=>Url::to('/'.$image['file_path']),'color'=>$image['color_name'],'size'=>$image['size_name']],$product['images']), 'variants'=>array_map(static fn($variant)=>['sku'=>$variant['sku'],'color'=>$variant['color_name']??null,'size'=>$variant['size_name']??null,'on_hand'=>(float)$variant['on_hand'],'reserved'=>(float)$variant['reserved'],'available'=>(float)$variant['available'],'price'=>(float)$variant['selling_price']],$product['variants'])];
          $copyText = "Product: {$article}\n"
            . 'Price: ' . $priceText . " BDT\n"
            . "Colors: {$colorText}\n"
            . 'Sizes: ' . ($sizeCount ? implode(', ', $gallerySizes) : 'Not specified') . "\n"
            . 'Available stock: ' . $formatDigits(rtrim(rtrim(number_format($availableUnits, 2, '.', ''), '0'), '.')) . "\n"
            . 'Website: ' . ($product['website_url'] ?: 'Not available');
        ?>
        <div class="product-gallery-item" data-gallery-search="<?= $e($product['name'] . ' ' . ($product['code'] ?? '') . ' ' . ($product['category_name'] ?? '') . ' ' . ($product['brand_name'] ?? '')) ?>" data-gallery-colors="<?= $e(implode(' ', $galleryColors)) ?>" data-gallery-sizes="<?= $e(implode(' ', $gallerySizes)) ?>">
          <article class="card h-100 overflow-hidden border-0 shadow-sm">
            <?php if ($mainImage): ?>
              <button class="product-gallery-main-image product-detail-trigger" type="button" aria-label="View <?= $e($product['name']) ?> color images and sizes" data-product="<?= $e(json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
                <img src="<?= $e(Url::to('/' . $mainImage['file_path'])) ?>" alt="<?= $e($product['name']) ?>" loading="lazy">
                <?php if (count($product['images']) > 1): ?><span class="product-gallery-photo-count"><?= number_format(count($product['images'])) ?> photos</span><?php endif; ?>
              </button>
            <?php else: ?>
              <div class="product-gallery-main-image product-gallery-empty-image"><span>No main image</span></div>
            <?php endif; ?>
            <div class="card-body product-gallery-card-body">
              <div class="product-gallery-title-row">
                <button class="product-gallery-title product-detail-trigger" type="button" data-product="<?= $e(json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>"><?= $e($product['name']) ?></button>
                <?php if ($product['code']): ?><span class="product-gallery-code"><?= $e($product['code']) ?></span><?php endif; ?>
              </div>
              <div class="product-gallery-price-row"><strong>BDT <?= $e($priceText) ?></strong><?php if ($product['discount_price'] !== null): ?><span>Offer price</span><?php endif; ?></div>
              <?php if (!empty($product['category_name']) || !empty($product['brand_name'])): ?><div class="product-gallery-taxonomy"><?php if (!empty($product['category_name'])): ?><span><?= $e($product['category_name']) ?></span><?php endif; ?><?php if (!empty($product['brand_name'])): ?><span><?= $e($product['brand_name']) ?></span><?php endif; ?></div><?php endif; ?>
              <div class="product-gallery-quickfacts">
                <div><small>Available</small><strong><?= $e($formatDigits(rtrim(rtrim(number_format($availableUnits, 2, '.', ''), '0'), '.'))) ?> pcs</strong></div>
                <div><small>Variants</small><strong><?= number_format($variantCount) ?> SKU</strong></div>
                <div><small>Sizes</small><strong><?= $sizeCount ? number_format($sizeCount) : '—' ?></strong></div>
              </div>
              <div class="product-gallery-colors"><small>COLORS</small><div><?php if ($galleryColors): ?><?php foreach (array_slice($galleryColors, 0, 4) as $colorName): ?><span><?= $e($colorName) ?></span><?php endforeach; ?><?php if (count($galleryColors) > 4): ?><span class="product-gallery-more-colors">+<?= count($galleryColors) - 4 ?></span><?php endif; ?><?php else: ?><em>Not specified</em><?php endif; ?></div></div>
              <?php if ($product['website_url']): ?><a class="product-gallery-link" href="<?= $e($product['website_url']) ?>" target="_blank" rel="noopener noreferrer" title="<?= $e($product['website_url']) ?>"><?= $e($product['website_url']) ?></a><?php endif; ?>
              <div class="product-gallery-actions">
                <button class="btn btn-primary product-detail-trigger" type="button" data-product="<?= $e(json_encode($detail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">Details <span aria-hidden="true">↗</span></button>
                <button class="btn btn-outline-secondary copy-product-info" type="button" data-copy="<?= $e($copyText) ?>">Copy info</button>
              </div>
              <div class="small text-secondary text-center product-gallery-copy-feedback" aria-live="polite"></div>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>
    <div id="product-gallery-load-more" class="py-4 text-center small text-secondary" aria-live="polite" hidden>Scroll to load more products</div>
  <?php endif; ?>
</main>
<div class="modal fade" id="product-detail-modal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered"><div class="modal-content"><div class="modal-header"><div><h2 class="modal-title h5 fw-bold" id="detail-title">Product details</h2><div id="detail-code" class="small text-secondary"></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p id="detail-description" class="text-secondary"></p><div class="row g-4"><div class="col-lg-5"><label class="form-label fw-semibold" for="detail-color">Color images</label><select class="form-select mb-3" id="detail-color"><option value="">All colors</option></select><div class="row g-2" id="detail-images"></div></div><div class="col-lg-7"><h3 class="h6 fw-bold">Available sizes &amp; inventory</h3><div class="table-responsive"><table class="table align-middle"><thead class="table-light"><tr><th>Color</th><th>Size</th><th>SKU</th><th>On hand</th><th>Reserved</th><th>Available</th></tr></thead><tbody id="detail-variants"></tbody></table></div></div></div></div></div></div></div>
<script>
const detailModalElement=document.getElementById('product-detail-modal');let activeProductDetail=null;
function renderProductDetail(){const d=activeProductDetail;if(!d)return;const chosen=document.getElementById('detail-color').value;const images=d.images.filter(i=>!chosen||!i.color||i.color===chosen);const imageContainer=document.getElementById('detail-images');imageContainer.replaceChildren();images.forEach(i=>{const col=document.createElement('div');col.className='col-6';const img=document.createElement('img');img.src=i.url;img.alt=`${d.name}${i.color?' - '+i.color:''}`;img.className='w-100 rounded border object-fit-cover';img.style.height='170px';col.appendChild(img);const label=document.createElement('div');label.className='small text-center text-secondary mt-1';label.textContent=[i.color,i.size].filter(Boolean).join(' / ')||'General image';col.appendChild(label);imageContainer.appendChild(col);});const body=document.getElementById('detail-variants');body.replaceChildren();d.variants.filter(v=>!chosen||!v.color||v.color===chosen).forEach(v=>{const tr=document.createElement('tr');[v.color||'—',v.size||'—',v.sku,Number(v.on_hand).toLocaleString(),Number(v.reserved).toLocaleString(),Number(v.available).toLocaleString()].forEach((value,index)=>{const td=document.createElement('td');td.textContent=value;if(index===5)td.className='fw-bold';tr.appendChild(td);});body.appendChild(tr);});if(!body.children.length){const tr=document.createElement('tr');const td=document.createElement('td');td.colSpan=6;td.className='text-center text-secondary py-4';td.textContent='No active variants yet.';tr.appendChild(td);body.appendChild(tr);}}
document.querySelectorAll('.product-detail-trigger').forEach(button=>button.addEventListener('click',()=>{activeProductDetail=JSON.parse(button.dataset.product);document.getElementById('detail-title').textContent=activeProductDetail.name;document.getElementById('detail-code').textContent=[activeProductDetail.code,activeProductDetail.category,activeProductDetail.brand].filter(Boolean).join(' · ');document.getElementById('detail-description').textContent=activeProductDetail.description||'';const select=document.getElementById('detail-color');select.replaceChildren(new Option('All colors',''));[...new Set(activeProductDetail.variants.map(v=>v.color).filter(Boolean))].forEach(color=>select.add(new Option(color,color)));select.value='';renderProductDetail();bootstrap.Modal.getOrCreateInstance(detailModalElement).show();}));
document.getElementById('detail-color').addEventListener('change',renderProductDetail);
const gallerySearch=document.getElementById('product-gallery-search');
const galleryColorSearch=document.getElementById('product-gallery-color-search');
const gallerySizeSearch=document.getElementById('product-gallery-size-search');
const gallerySearchClear=document.getElementById('product-gallery-search-clear');
const galleryItems=[...document.querySelectorAll('.product-gallery-item')];
const galleryNoResults=document.getElementById('product-gallery-no-results');
const gallerySearchCount=document.getElementById('product-gallery-search-count');
const galleryLoadMore=document.getElementById('product-gallery-load-more');
const galleryInitialBatch=30;
const galleryNextBatch=9;
let galleryLoadedCount=galleryInitialBatch;
let galleryMatches=[];
function renderGalleryBatch(){galleryItems.forEach(item=>item.hidden=true);galleryMatches.forEach((item,index)=>{item.hidden=index>=galleryLoadedCount;});const shown=Math.min(galleryLoadedCount,galleryMatches.length);galleryNoResults.hidden=galleryMatches.length!==0;gallerySearchCount.textContent=`Showing ${shown} of ${galleryMatches.length} matching products`;galleryLoadMore.hidden=shown>=galleryMatches.length;}
function filterProductGallery(){const query=gallerySearch.value.trim().toLocaleLowerCase();const color=galleryColorSearch.value.trim().toLocaleLowerCase();const size=gallerySizeSearch.value.trim().toLocaleLowerCase();galleryMatches=galleryItems.filter(item=>item.dataset.gallerySearch.toLocaleLowerCase().includes(query)&&(!color||item.dataset.galleryColors.toLocaleLowerCase().includes(color))&&(!size||item.dataset.gallerySizes.toLocaleLowerCase().includes(size)));galleryLoadedCount=galleryInitialBatch;renderGalleryBatch();}
[gallerySearch,galleryColorSearch,gallerySizeSearch].forEach(input=>input.addEventListener('input',filterProductGallery));
gallerySearchClear.addEventListener('click',()=>{gallerySearch.value='';galleryColorSearch.value='';gallerySizeSearch.value='';filterProductGallery();gallerySearch.focus();});
if('IntersectionObserver' in window){const galleryObserver=new IntersectionObserver(entries=>{if(entries.some(entry=>entry.isIntersecting)&&galleryLoadedCount<galleryMatches.length){galleryLoadedCount=Math.min(galleryLoadedCount+galleryNextBatch,galleryMatches.length);renderGalleryBatch();}},{rootMargin:'300px'});galleryObserver.observe(galleryLoadMore);}else{galleryLoadMore.hidden=false;galleryLoadMore.innerHTML='<button type="button" class="btn btn-outline-primary">Load 9 more products</button>';galleryLoadMore.querySelector('button').addEventListener('click',()=>{galleryLoadedCount=Math.min(galleryLoadedCount+galleryNextBatch,galleryMatches.length);renderGalleryBatch();if(galleryLoadedCount<galleryMatches.length)galleryLoadMore.hidden=false;});}
filterProductGallery();
document.querySelectorAll('.copy-product-info').forEach((button) => {
  button.addEventListener('click', async () => {
    const feedback = button.closest('.product-gallery-card-body').querySelector('.product-gallery-copy-feedback');
    try {
      if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(button.dataset.copy);
      } else {
        const field = document.createElement('textarea');
        field.value = button.dataset.copy;
        field.style.position = 'fixed';
        field.style.opacity = '0';
        document.body.appendChild(field);
        field.select();
        const copied = document.execCommand('copy');
        field.remove();
        if (!copied) throw new Error('Clipboard copy was declined.');
      }
      feedback.textContent = 'Product details copied.';
    } catch (error) {
      feedback.textContent = 'Could not copy. Please try again.';
    }
  });
});
</script>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
