<?php
$isEdit = (bool) ($isEdit ?? false);
$order = is_array($order ?? null) ? $order : null;
$savedDistrict = (string) ($order['district_name'] ?? '');
$savedUpazila = (string) ($order['upazila_name'] ?? '');
$addressForForm = (string) ($order['shipping_address'] ?? '');
foreach (array_filter([$savedDistrict, $savedUpazila]) as $savedSuffix) {
  $addressForForm = trim((string) preg_replace('/(?:[,;]\s*|\s+)' . preg_quote($savedSuffix, '/') . '\s*\z/ui', '', $addressForForm), " \t\n\r\0\x0B,;");
}
$initialItems = $initialItems ?? [['variant_id' => '', 'quantity' => '1']];
$title = ($isEdit ? 'Edit order' : 'New order') . ' - Antiza';
$authenticated = true;
$activeNav = 'orders';
require dirname(__DIR__) . '/partials/header.php';
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$orderProductCatalog = [];
foreach ($variants as $variant) {
  $attrs = json_decode((string)($variant['attribute_combination_json'] ?? ''), true);
  $attrs = is_array($attrs) ? $attrs : [];
  $color = null; $size = null;
  foreach ($attrs as $key=>$value) {
    if (in_array(strtolower(trim((string)$key)), ['color','colour'], true)) $color=(string)$value;
    if (strtolower(trim((string)$key))==='size') $size=(string)$value;
  }
  $orderProductCatalog[] = ['id'=>(int)$variant['product_id'],'product'=>(string)$variant['product_name'],'code'=>(string)($variant['product_code']??''),'variant'=>(int)$variant['id'],'sku'=>(string)$variant['sku'],'color'=>$color,'size'=>$size,'price'=>(float)$variant['selling_price'],'stock'=>(float)$variant['available_stock']];
}
?>
<main class="content order-page">
  <section class="order-hero mb-4">
    <div class="order-hero-copy">
      <div class="order-eyebrow">SALES / <?= $isEdit ? 'EDIT ORDER' : 'NEW ORDER' ?></div>
      <h1><?= $isEdit ? 'Update order details.' : 'Make a sale, keep the flow moving.' ?></h1>
      <p><?= $isEdit ? 'Review customer details, items and charges. Editing is unavailable after packing or courier booking.' : 'Capture the customer and every size or color in one place. Stock is reserved when available; the rest waits safely in pending.' ?></p>
    </div>
    <div class="order-hero-actions">
      <a class="btn btn-light" href="<?= $e(\App\Helpers\Url::to('/orders')) ?>">View all orders</a>
      <a class="btn btn-outline-light" href="<?= $e(\App\Helpers\Url::to('/fulfillment')) ?>">Open fulfillment</a>
    </div>
  </section>

  <?php if ($error !== ''): ?><div class="alert alert-danger"><?= $e($error) ?></div><?php endif; ?>

  <div class="order-flow mb-4">
    <div class="order-flow-step active"><span>01</span><div><strong>Order</strong><small>Customer &amp; items</small></div></div>
    <div class="order-flow-line"></div>
    <div class="order-flow-step"><span>02</span><div><strong>Pack</strong><small>Scan invoice barcode</small></div></div>
    <div class="order-flow-line"></div>
    <div class="order-flow-step"><span>03</span><div><strong>Dispatch</strong><small>Send to Steadfast</small></div></div>
  </div>

  <form method="post" action="<?= $e(\App\Helpers\Url::to($isEdit ? '/orders/update' : '/orders/new')) ?>" id="new-order-form">
    <?= \App\Helpers\Csrf::input() ?>
    <?php if ($isEdit): ?><input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>"><?php endif; ?>
    <div class="row g-4 align-items-start">
      <div class="col-xl-8">
        <section class="card order-form-card p-4 mb-4">
          <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div><div class="section-kicker">01 / CUSTOMER</div><h2 class="h5 fw-bold mb-1">Who is this order for?</h2><div class="text-secondary small">The address is used when you book the parcel.</div></div>
            <span class="order-card-icon" aria-hidden="true">01</span>
          </div>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="customer-name">Customer name</label><input class="form-control" id="customer-name" name="customer_name" maxlength="150" autocomplete="name" value="<?= $e($order['customer_name'] ?? '') ?>" required></div>
            <div class="col-md-6"><label class="form-label" for="customer-phone">Phone number</label><input class="form-control" id="customer-phone" name="customer_phone" maxlength="32" autocomplete="tel" inputmode="tel" value="<?= $e($order['customer_phone'] ?? '') ?>" required><div id="customer-order-history" class="customer-order-history mt-3" aria-live="polite" hidden></div></div>
            <div class="col-md-6"><label class="form-label" for="order-district">District <span class="text-danger">*</span></label><select class="form-select" id="order-district" name="district_name" data-selected="<?= $e($savedDistrict) ?>" required disabled><option value="">Loading districts...</option></select><div class="form-text">Select the delivery district. This will be added to the end of the courier address.</div></div>
            <div class="col-md-6"><label class="form-label" for="order-upazila">Thana / Upazila <span class="text-secondary">(optional)</span></label><select class="form-select" id="order-upazila" name="upazila_name" data-selected="<?= $e($savedUpazila) ?>" disabled><option value="">Choose district first</option></select><div class="form-text">Choose a thana / upazila within the selected district, if known.</div></div>
            <div class="col-12"><label class="form-label" for="shipping-address">House, road, area</label><textarea class="form-control" id="shipping-address" name="shipping_address" rows="2" maxlength="1000" autocomplete="street-address" placeholder="House, road, village or area" required><?= $e($addressForForm) ?></textarea><div class="form-text">Courier address will be saved as this address, then thana / upazila, then district.</div></div>
          </div>
        </section>

        <section class="card order-form-card p-4 mb-4">
          <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
            <div><div class="section-kicker">ORDER ATTRIBUTION</div><h2 class="h5 fw-bold mb-1">Where did this order come from?</h2><div class="text-secondary small">Choose the page/channel and source. The signed-in user is recorded automatically as the order taker.</div></div>
            <a class="btn btn-sm btn-outline-primary" href="<?= $e(\App\Helpers\Url::to('/channels')) ?>">Manage channels</a>
          </div>
          <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="order-channel">Channel / page</label><select class="form-select" id="order-channel" name="channel_id" <?= !empty($channels) ? 'required' : '' ?>><option value="">Choose channel</option><?php foreach (($channels ?? []) as $channel): ?><option value="<?= (int) $channel['id'] ?>" <?= (int) ($order['channel_id'] ?? 0) === (int) $channel['id'] ? 'selected' : '' ?>><?= $e($channel['name']) ?><?= $channel['status'] === 'inactive' ? ' (inactive)' : '' ?></option><?php endforeach; ?></select><?php if (empty($channels)): ?><div class="form-text">No channels yet. Add channels from Manage channels.</div><?php endif; ?></div>
            <div class="col-md-4"><label class="form-label" for="order-source">Source</label><select class="form-select" id="order-source" name="source_id"><option value="">Choose source (optional)</option><?php foreach (($channelSources ?? []) as $source): ?><option value="<?= (int) $source['id'] ?>" data-channel-id="<?= (int) $source['channel_id'] ?>" <?= (int) ($order['source_id'] ?? 0) === (int) $source['id'] ? 'selected' : '' ?>><?= $e($source['name']) ?><?= $source['status'] === 'inactive' ? ' (inactive)' : '' ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4"><label class="form-label">Order taken by</label><div class="form-control bg-light" aria-readonly="true"><?= $e($takenByLabel ?? 'Current account') ?></div><div class="form-text">Assigned automatically when this order is submitted; it cannot be changed here.</div></div>
          </div>
        </section>

        <section class="card order-form-card p-4">
          <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div><div class="section-kicker">02 / ITEMS</div><h2 class="h5 fw-bold mb-1">Build the order</h2><div class="text-secondary small">Choose the exact variant. Availability is shown for each size / color combination.</div></div>
            <span class="order-card-icon" aria-hidden="true">02</span>
          </div>
          <?php if (!$variants): ?>
            <div class="empty-variant-state"><strong>No active variants yet.</strong><span>Add a product and its size/color variants before creating an order.</span><a href="<?= $e(\App\Helpers\Url::to('/products')) ?>">Open product management</a></div>
          <?php else: ?>
            <div id="order-item-list" class="order-item-list">
              <?php foreach ($initialItems as $index => $initialItem): ?>
                <div class="order-item-row" data-item-row>
                  <div class="order-item-number"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></div>
                  <div class="order-item-fields">
                    <label class="form-label">Search product by name or code</label>
                    <div class="product-picker"><input class="form-control product-search" autocomplete="off" placeholder="Type product name or code" aria-label="Search product" aria-autocomplete="list" aria-expanded="false" required><div class="product-search-results" role="listbox" hidden></div></div>
                    <label class="form-label mt-2">Color</label><select class="form-select color-select" disabled required><option value="">Choose product first</option></select>
                    <label class="form-label mt-2">Size</label><select class="form-select size-select" disabled required><option value="">Choose color first</option></select>
                    <input type="hidden" class="variant-select" name="items[<?= (int) $index ?>][variant_id]" value="<?= (int) ($initialItem['variant_id'] ?? 0) ?: '' ?>">
                    <div class="variant-availability small text-secondary mt-2">Search and select a product to see color, size and stock.</div>
                  </div>
                  <div class="order-quantity-field">
                    <label class="form-label">Qty</label>
                    <input class="form-control quantity-input" type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" name="items[<?= (int) $index ?>][quantity]" value="<?= max(1, (int) round((float) ($initialItem['quantity'] ?? 1))) ?>" required>
                  </div>
                  <div class="order-line-total"><span>Line total</span><strong data-line-total>-</strong></div>
                  <button class="btn btn-sm btn-outline-danger remove-order-item" type="button" aria-label="Remove item" <?= count($initialItems) === 1 ? 'disabled' : '' ?>>&times;</button>
                </div>
              <?php endforeach; ?>
            </div>
            <button class="btn btn-sm btn-outline-primary mt-3" type="button" id="add-order-item">+ Add another item</button>
          <?php endif; ?>
        </section>
      </div>

      <div class="col-xl-4">
        <aside class="card order-summary-card p-4">
          <div class="section-kicker">03 / REVIEW</div>
          <h2 class="h5 fw-bold mt-1 mb-4">Order summary</h2>
          <div class="summary-row"><span>Items subtotal</span><strong id="subtotal-preview"><?= $e($business['currency']) ?> 0.00</strong></div>
          <label class="form-label mt-3" for="discount">Discount</label>
          <input class="form-control mb-3" type="number" step="0.0001" min="0" id="discount" name="discount" value="<?= $e($order['discount'] ?? '0') ?>">
          <label class="form-label" for="delivery-charge">Delivery charge</label>
          <input class="form-control mb-3" type="number" step="0.0001" min="0" id="delivery-charge" name="delivery_charge" value="<?= $e($order['delivery_charge'] ?? '0') ?>">
          <div class="summary-total"><span>Total</span><strong id="total-preview"><?= $e($business['currency']) ?> 0.00</strong></div>
          <button class="btn btn-primary btn-lg w-100 mt-4" id="submit-order-button" type="submit" <?= !$variants ? 'disabled' : '' ?>><?= $isEdit ? 'Save order changes' : 'Create order' ?> <span aria-hidden="true">&rarr;</span></button>
          <p class="small text-secondary mt-3 mb-0">Every order gets a unique invoice barcode. Out-of-stock items remain pending and do not reserve inventory.</p>
          <div class="pending-note mt-3"><span class="pending-dot"></span><span><strong>Nothing gets lost.</strong> Pending orders can be scanned after stock arrives.</span></div>
        </aside>
      </div>
    </div>
  </form>
</main>

<script>
(() => {
  const channel = document.getElementById('order-channel');
  const source = document.getElementById('order-source');
  if (!channel || !source) return;
  const filterSources = () => {
    const chosen = channel.value;
    [...source.options].forEach((option, index) => {
      if (index === 0) return;
      option.hidden = Boolean(chosen) && option.dataset.channelId !== chosen;
      if (option.hidden && option.selected) source.value = '';
    });
  };
  channel.addEventListener('change', filterSources);
  filterSources();
})();
</script>

<script>
(() => {
  const phone = document.getElementById('customer-phone');
  const panel = document.getElementById('customer-order-history');
  if (!phone || !panel || <?= $isEdit ? 'true' : 'false' ?>) return;
  const endpoint = <?= json_encode(\App\Helpers\Url::to('/orders/customer-history'), JSON_UNESCAPED_SLASHES) ?>;
  let timer;
  let controller;
  const escapeText = (value) => String(value ?? '');
  const addText = (parent, tag, text, className = '') => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = escapeText(text);
    parent.appendChild(node);
    return node;
  };
  const render = (data) => {
    panel.replaceChildren();
    if (!data.total) { panel.hidden = true; return; }
    panel.hidden = false;
    panel.className = 'customer-order-history mt-3';
    const heading = document.createElement('div');
    heading.className = 'customer-order-history-heading';
    addText(heading, 'strong', `⚠ আগের ${data.total}টি অর্ডার পাওয়া গেছে`);
    addText(heading, 'span', 'ডুপ্লিকেট অর্ডার এড়াতে আগের অর্ডারগুলো দেখে নিন।');
    panel.appendChild(heading);
    const list = document.createElement('div');
    list.className = 'customer-order-history-list';
    for (const order of data.orders || []) {
      const card = document.createElement('article');
      card.className = 'customer-order-history-item';
      const top = document.createElement('div');
      top.className = 'customer-order-history-top';
      const date = order.created_at ? new Date(String(order.created_at).replace(' ', 'T') + 'Z').toLocaleString() : 'তারিখ নেই';
      addText(top, 'strong', `${order.order_number} · ${date}`);
      const courierStatus = order.shipment_status
        ? `${order.courier_name || 'কুরিয়ার'} · ${order.shipment_status}${order.consignment_id ? ` · ${order.consignment_id}` : ''}`
        : `কুরিয়ার স্ট্যাটাস: ${order.fulfillment_status || order.order_status || 'বুক হয়নি'}`;
      addText(top, 'span', courierStatus, 'customer-order-courier-status');
      card.appendChild(top);
      const itemList = document.createElement('ul');
      itemList.className = 'customer-order-history-products';
      for (const item of order.items || []) {
        const details = [item.variant, item.sku ? `SKU ${item.sku}` : '', `পরিমাণ ${item.quantity}`].filter(Boolean).join(' · ');
        const li = document.createElement('li');
        addText(li, 'strong', item.product);
        if (details) addText(li, 'span', details);
        itemList.appendChild(li);
      }
      if (!itemList.children.length) addText(itemList, 'li', 'পণ্যের তথ্য পাওয়া যায়নি।');
      card.appendChild(itemList);
      list.appendChild(card);
    }
    panel.appendChild(list);
    if (data.total > (data.orders || []).length) addText(panel, 'small', `সাম্প্রতিক ${data.orders.length}টি দেখানো হচ্ছে।`, 'customer-order-history-more');
  };
  const lookup = async () => {
    const digits = phone.value.replace(/\D/g, '');
    if (digits.length < 8) { panel.hidden = true; panel.replaceChildren(); return; }
    if (controller) controller.abort();
    controller = new AbortController();
    panel.hidden = false;
    panel.className = 'customer-order-history customer-order-history-loading mt-3';
    panel.textContent = 'আগের অর্ডার খোঁজা হচ্ছে…';
    try {
      const response = await fetch(`${endpoint}?phone=${encodeURIComponent(phone.value)}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
      if (!response.ok) throw new Error('lookup failed');
      render(await response.json());
    } catch (error) {
      if (error.name !== 'AbortError') {
        panel.className = 'customer-order-history customer-order-history-error mt-3';
        panel.textContent = 'আগের অর্ডারের তথ্য এখন আনা যাচ্ছে না।';
      }
    }
  };
  phone.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(lookup, 450); });
})();
</script><?php if ($variants): ?>
<template id="order-item-template">
  <div class="order-item-row" data-item-row>
    <div class="order-item-number"></div>
    <div class="order-item-fields">
      <label class="form-label">Search product by name or code</label><div class="product-picker"><input class="form-control product-search" autocomplete="off" placeholder="Type product name or code" aria-autocomplete="list" aria-expanded="false" required><div class="product-search-results" role="listbox" hidden></div></div>
      <label class="form-label mt-2">Color</label><select class="form-select color-select" disabled required><option value="">Choose product first</option></select>
      <label class="form-label mt-2">Size</label><select class="form-select size-select" disabled required><option value="">Choose color first</option></select>
      <input type="hidden" class="variant-select" name="items[__INDEX__][variant_id]">
      <div class="variant-availability small text-secondary mt-2">Search and select a product to see color, size and stock.</div>
    </div>
    <div class="order-quantity-field"><label class="form-label">Qty</label><input class="form-control quantity-input" type="number" step="1" min="1" inputmode="numeric" pattern="[0-9]*" name="items[__INDEX__][quantity]" value="1" required></div>
    <div class="order-line-total"><span>Line total</span><strong data-line-total>-</strong></div>
    <button class="btn btn-sm btn-outline-danger remove-order-item" type="button" aria-label="Remove item">&times;</button>
  </div>
</template>
<script>
(() => {
  const list = document.getElementById('order-item-list');
  const template = document.getElementById('order-item-template');
  const addButton = document.getElementById('add-order-item');
  const orderForm = document.getElementById('new-order-form');
  const submitButton = document.getElementById('submit-order-button');
  const currency = <?= json_encode((string) $business['currency'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const catalog = <?= json_encode($orderProductCatalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const products = [...new Map(catalog.map(item => [item.id, {id:item.id, name:item.product, code:item.code}])).values()];
  const normalize = value => String(value || '').trim().toLocaleLowerCase();
  const productLabel = product => `${product.name}${product.code ? ` [${product.code}]` : ''}`;
  let nextIndex = <?= count($initialItems) ?>;
  const money = value => `${currency} ${Number(value || 0).toFixed(2)}`;
  const hideSuggestions = row => { const input=row.querySelector('.product-search'), results=row.querySelector('.product-search-results'); results.hidden=true; results.replaceChildren(); input.setAttribute('aria-expanded','false'); };
  const showSuggestions = (row, query) => {
    const input=row.querySelector('.product-search'), results=row.querySelector('.product-search-results'), term=normalize(query);
    const matches=term ? products.filter(product=>normalize(product.name).includes(term)||normalize(product.code).includes(term)).sort((a,b)=>{
      const aStart=normalize(a.name).startsWith(term)||normalize(a.code).startsWith(term), bStart=normalize(b.name).startsWith(term)||normalize(b.code).startsWith(term);
      return Number(bStart)-Number(aStart)||a.name.localeCompare(b.name);
    }).slice(0,10) : [];
    results.replaceChildren();
    matches.forEach((product,index)=>{
      const option=document.createElement('button'); option.type='button'; option.className='product-search-option'; option.setAttribute('role','option'); option.dataset.productId=String(product.id); option.id=`product-option-${row.querySelector('.order-item-number').textContent}-${product.id}`;
      const name=document.createElement('strong'); name.textContent=product.name; option.appendChild(name);
      if(product.code){const code=document.createElement('span');code.textContent=product.code;option.appendChild(code);}
      option.setAttribute('aria-selected',index===0?'true':'false'); results.appendChild(option);
    });
    results.hidden=matches.length===0; input.setAttribute('aria-expanded',matches.length?'true':'false');
  };
  const fillSizes = (row, selectedSize = '') => {
    const productId=Number(row.dataset.productId||0), color=row.querySelector('.color-select').value;
    const variants=catalog.filter(v=>v.id===productId && (v.color||'Default')===color), size=row.querySelector('.size-select');
    size.innerHTML='<option value="">Choose size</option>'; size.disabled=false;
    const seen=new Set();
    variants.forEach(v=>{const label=v.size||'Default';if(seen.has(label))return;seen.add(label);const match=variants.find(x=>(x.size||'Default')===label);const option=document.createElement('option');option.value=label;option.dataset.variant=match.variant;option.textContent=`${label} — ${Number(match.stock).toLocaleString()} pcs available`;size.appendChild(option);});
    if(selectedSize)size.value=selectedSize;
    if(size.options.length===2 && !selectedSize)size.selectedIndex=1;
    const selected=size.selectedOptions[0];row.querySelector('.variant-select').value=selected?.dataset.variant||'';
  };
  const selectProduct = (row, productId, selectedVariant = '') => {
    const product=products.find(item=>item.id===Number(productId));
    const input=row.querySelector('.product-search');
    if(!product){row.dataset.productId='';hideSuggestions(row);row.querySelector('.variant-select').value='';row.querySelector('.color-select').innerHTML='<option value="">Choose product first</option>';row.querySelector('.size-select').innerHTML='<option value="">Choose color first</option>';row.querySelector('.color-select').disabled=true;row.querySelector('.size-select').disabled=true;return;}
    row.dataset.productId=String(product.id);input.value=productLabel(product);hideSuggestions(row);
    const variants=catalog.filter(v=>v.id===product.id);
    const color=row.querySelector('.color-select'), size=row.querySelector('.size-select');
    color.innerHTML='<option value="">Choose color</option>';size.innerHTML='<option value="">Choose size</option>';row.querySelector('.variant-select').value='';
    color.disabled=!variants.length;size.disabled=true;
    [...new Set(variants.map(v=>v.color||'Default'))].forEach(value=>{const option=document.createElement('option');option.value=value;option.textContent=value;color.appendChild(option);});
    const current=catalog.find(v=>String(v.variant)===String(selectedVariant));
    if(current){color.value=current.color||'Default';fillSizes(row,current.size||'Default');}
    else if(color.options.length===2){color.selectedIndex=1;fillSizes(row);}
  };
  const refresh = () => {
    let subtotal = 0;
    [...list.querySelectorAll('[data-item-row]')].forEach((row, index) => {
      row.querySelector('.order-item-number').textContent = String(index + 1).padStart(2, '0');
      row.querySelector('.remove-order-item').disabled = list.querySelectorAll('[data-item-row]').length === 1;
      const pickerResults=row.querySelector('.product-search-results'), pickerInput=row.querySelector('.product-search');
      pickerResults.id=`order-product-options-${index}`; pickerInput.setAttribute('aria-controls',pickerResults.id);
      const variant = catalog.find(v=>String(v.variant)===row.querySelector('.variant-select').value);
      const quantity = Number(row.querySelector('.quantity-input').value || 0);
      const price = Number(variant?.price || 0);
      const lineTotal = price * quantity;
      subtotal += lineTotal;
      row.querySelector('[data-line-total]').textContent = variant ? money(lineTotal) : '-';
      const available = Number(variant?.stock || 0);
      row.querySelector('.variant-availability').textContent = variant ? `${variant.sku} · ${money(price)} each · ${available.toLocaleString()} pcs available` : 'Select product, color and size to see stock and price.';
      row.querySelector('.variant-availability').classList.toggle('text-danger', Boolean(variant) && available <= 0);
    });
    const discount = Number(document.getElementById('discount').value || 0);
    const delivery = Number(document.getElementById('delivery-charge').value || 0);
    document.getElementById('subtotal-preview').textContent = money(subtotal);
    document.getElementById('total-preview').textContent = money(Math.max(0, subtotal - discount + delivery));
  };
  addButton.addEventListener('click', () => {
    const html = template.innerHTML.replaceAll('__INDEX__', String(nextIndex++));
    list.insertAdjacentHTML('beforeend', html);
    refresh();
  });
  list.addEventListener('input', event=>{
    if(!event.target.matches('.product-search'))return;
    const row=event.target.closest('[data-item-row]'), query=event.target.value, term=normalize(query);
    row.dataset.productId='';row.querySelector('.variant-select').value='';row.querySelector('.color-select').innerHTML='<option value="">Choose product first</option>';row.querySelector('.size-select').innerHTML='<option value="">Choose color first</option>';row.querySelector('.color-select').disabled=true;row.querySelector('.size-select').disabled=true;
    const exact=products.filter(product=>[product.name,product.code,productLabel(product)].some(label=>normalize(label)===term));
    if(exact.length===1)selectProduct(row,exact[0].id);else showSuggestions(row,query);
    refresh();
  });
  list.addEventListener('keydown',event=>{
    if(!event.target.matches('.product-search'))return;
    const row=event.target.closest('[data-item-row]'), results=row.querySelector('.product-search-results'), options=[...results.querySelectorAll('.product-search-option')], current=options.findIndex(option=>option.getAttribute('aria-selected')==='true');
    if(event.key==='ArrowDown'&&options.length){event.preventDefault();const next=options[Math.min(current+1,options.length-1)];options.forEach(option=>option.setAttribute('aria-selected',option===next?'true':'false'));next.scrollIntoView({block:'nearest'});}
    else if(event.key==='ArrowUp'&&options.length){event.preventDefault();const next=options[Math.max(current-1,0)];options.forEach(option=>option.setAttribute('aria-selected',option===next?'true':'false'));next.scrollIntoView({block:'nearest'});}
    else if(event.key==='Enter'&&options.length){event.preventDefault();const option=options[current>=0?current:0];selectProduct(row,option.dataset.productId);refresh();}
    else if(event.key==='Escape')hideSuggestions(row);
  });
  list.addEventListener('change', event=>{const row=event.target.closest('[data-item-row]');if(event.target.matches('.color-select'))fillSizes(row);if(event.target.matches('.size-select'))row.querySelector('.variant-select').value=event.target.selectedOptions[0]?.dataset.variant||'';refresh();});
  list.addEventListener('mousedown',event=>{if(event.target.closest('.product-search-option'))event.preventDefault();});
  list.addEventListener('click',event=>{const option=event.target.closest('.product-search-option');if(option){selectProduct(option.closest('[data-item-row]'),option.dataset.productId);refresh();}});
  list.addEventListener('click', event => {
    const button = event.target.closest('.remove-order-item');
    if (button && list.querySelectorAll('[data-item-row]').length > 1) {
      button.closest('[data-item-row]').remove();
      refresh();
    }
  });
  document.getElementById('discount').addEventListener('input', refresh);
  document.getElementById('delivery-charge').addEventListener('input', refresh);
  orderForm.addEventListener('submit', (event) => {
    if ([...list.querySelectorAll('.variant-select')].some(input=>!input.value)) { event.preventDefault(); const row=[...list.querySelectorAll('[data-item-row]')].find(item=>!item.querySelector('.variant-select').value); row?.querySelector('.product-search').focus(); return; }
    submitButton.disabled = true;
    submitButton.textContent = <?= json_encode($isEdit ? 'Saving order...' : 'Submitting order...', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  });
  [...list.querySelectorAll('[data-item-row]')].forEach(row=>{const variantId=row.querySelector('.variant-select').value;const selected=catalog.find(v=>String(v.variant)===variantId);if(selected)selectProduct(row,selected.id,variantId);});
  refresh();
})();
</script>
<?php endif; ?>
<script>
(() => {
  const district = document.getElementById('order-district');
  const upazila = document.getElementById('order-upazila');
  const form = document.getElementById('new-order-form');
  if (!district || !upazila || !form) return;
  const selectedDistrict = district.dataset.selected || '';
  const selectedUpazila = upazila.dataset.selected || '';
  let districts = [];
  let upazilas = [];
  const fillUpazilas = (districtId, selected = '') => {
    upazila.replaceChildren(new Option(districtId ? 'Choose thana / upazila (optional)' : 'Choose district first', ''));
    const matches = upazilas.filter(item => String(item.district_id) === String(districtId));
    matches.forEach(item => upazila.add(new Option(`${item.name}${item.bn_name ? ` (${item.bn_name})` : ''}`, item.name)));
    upazila.disabled = !districtId || !matches.length;
    if (!districtId) upazila.add(new Option('Choose district first', ''));
    if (selected) upazila.value = selected;
  };
  Promise.all([
    fetch('<?= $e(\App\Helpers\Url::to('/assets/data/bd-districts.json')) ?>').then(response => { if (!response.ok) throw new Error('district data unavailable'); return response.json(); }),
    fetch('<?= $e(\App\Helpers\Url::to('/assets/data/bd-upazilas.json')) ?>').then(response => { if (!response.ok) throw new Error('upazila data unavailable'); return response.json(); })
  ]).then(([districtData, upazilaData]) => {
    districts = districtData.districts || [];
    upazilas = upazilaData.upazilas || [];
    district.replaceChildren(new Option('Choose district', ''));
    districts.forEach(item => { const option = new Option(`${item.name}${item.bn_name ? ` (${item.bn_name})` : ''}`, item.name); option.dataset.id = item.id; district.add(option); });
    district.disabled = false;
    if (selectedDistrict) district.value = selectedDistrict;
    fillUpazilas(district.selectedOptions[0]?.dataset.id || '', selectedUpazila);
  }).catch(() => {
    district.replaceChildren(new Option('District list unavailable - reload the page', ''));
    district.disabled = true;
  });
  district.addEventListener('change', () => fillUpazilas(district.selectedOptions[0]?.dataset.id || ''));
  form.addEventListener('submit', event => {
    if (!district.value || district.disabled) { event.preventDefault(); district.focus(); }
  });
})();
</script>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
