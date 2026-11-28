<?php
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$logoPath = (string) ($business['logo_path'] ?? '');
$logoUrl = $logoPath === '' ? '' : \App\Helpers\Url::to('/' . ltrim($logoPath, '/'));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $e($documentSettings['invoice_title']) ?> - <?= $e($printInvoices[0]['invoice']['invoice_number'] ?? 'Invoices') ?></title>
  <style>
    @page { size: 3in 4in; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #e9edf5; color: #172033; font-family: Arial, sans-serif; }
    .print-toolbar { position: sticky; z-index: 3; top: 0; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px; padding: 14px; background: #fff; box-shadow: 0 2px 12px rgba(20,32,55,.12); }
    .print-toolbar button,.print-toolbar a,.print-toolbar select,.print-toolbar input { border: 0; border-radius: 8px; padding: 10px 12px; font: 700 13px Arial,sans-serif; }
    .print-toolbar button,.print-toolbar a { padding: 10px 16px; background: #3659d9; color: #fff; text-decoration: none; cursor: pointer; }
    .print-toolbar button:disabled { opacity: .5; cursor: not-allowed; }
    .print-toolbar a { background: #eef1ff; color: #3659d9; }
    .print-size { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; color: #25334e; font: 700 13px Arial,sans-serif; }
    .print-size__custom { display: flex; align-items: center; gap: 4px; }
    .print-size__custom[hidden] { display: none; }
    .print-size__custom input { width: 68px; border: 1px solid #dfe4ee; }
    .print-size__hint { flex-basis: 100%; color: #657189; font: 12px/1.3 Arial,sans-serif; text-align: center; }
    .sticker { position: relative; display: flex; flex-direction: column; width: 3in; height: 4in; margin: 18px auto; padding: 6mm; overflow: hidden; background: #fff; box-shadow: 0 12px 35px rgba(20,32,55,.16); }
    .sticker:before { content: ""; position: absolute; top: 0; left: 0; width: 100%; height: 4mm; background: linear-gradient(90deg,#172b57 0%,#3659d9 70%,#5ed2c1 100%); }
    .brand-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 13mm; margin-top: 2mm; padding-bottom: 3mm; border-bottom: 1px solid #e8ebf2; }
    .brand-lockup { display: flex; align-items: center; gap: 7px; min-width: 0; }
    .brand-lockup img { max-width: 24mm; max-height: 12mm; object-fit: contain; }
    .brand-name { overflow-wrap: anywhere; color: #172b57; font-size: 18px; font-weight: 800; line-height: 1.2; }
    .document-title { flex: 0 0 auto; padding: 5px 7px; border-radius: 6px; background: #eef1ff; color: #3659d9; font-size: 13px; font-weight: 800; letter-spacing: .06em; }
    .invoice-number { margin: 3mm 0 1mm; color: #172b57; font: 800 22px/1.2 Arial,sans-serif; letter-spacing: .02em; overflow-wrap: anywhere; }
    .order-ref { color: #657189; font: 14px/1.4 Arial,sans-serif; }
    .address-card { margin-top: 3mm; padding: 3mm; border: 1px solid #e7eaf1; border-radius: 8px; background: #f8f9fc; }
    .eyebrow { color: #657189; font: 800 12px/1.2 Arial,sans-serif; letter-spacing: .08em; text-transform: uppercase; }
    .customer-name { margin-top: 1mm; color: #1d2b45; font-size: 18px; font-weight: 800; overflow-wrap: anywhere; }
    .customer-details { margin-top: 1mm; color: #3f4c65; font-size: 15px; line-height: 1.4; overflow-wrap: anywhere; }
    .items { width: 100%; margin-top: 3mm; border-collapse: collapse; }
    .items th { padding: 2mm 1mm; border-bottom: 1px solid #dfe4ee; color: #657189; font-size: 12px; text-align: left; text-transform: uppercase; letter-spacing: .03em; }
    .items td { padding: 2mm 1mm; border-bottom: 1px solid #edf0f5; color: #25334e; font-size: 14px; vertical-align: top; }
    .items th:last-child,.items td:last-child { text-align: right; white-space: nowrap; }
    .item-name { font-weight: 700; overflow-wrap: anywhere; }
    .item-variant,.item-sku { margin-top: 1px; color: #657189; font-size: 12px; overflow-wrap: anywhere; }
    .total-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 3mm; padding: 3mm; border-radius: 8px; background: #172b57; color: #fff; }
    .total-row span { font-size: 13px; font-weight: 700; letter-spacing: .04em; }
    .total-row strong { font-size: 21px; }
    .barcode-block { display: flex; flex-direction: column; align-items: center; margin: auto 0 0; padding-top: 4mm; }
    .barcode-block img { display: block; width: 72mm; max-height: 15mm; }
    .barcode-number { margin-top: 1mm; color: #172b57; font: 700 13px/1.2 ui-monospace,Consolas,monospace; letter-spacing: .05em; }
    .memo { margin-top: 2mm; color: #4c5870; font-size: 12px; line-height: 1.4; text-align: center; overflow-wrap: anywhere; }
    .memo+.memo { margin-top: 1mm; }
    .label-footer { display: flex; justify-content: space-between; gap: 2mm; margin-top: 2mm; padding-top: 2mm; border-top: 1px dashed #dfe4ee; color: #657189; font-size: 11px; }
    @media print {
      body { background: #fff; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
      .print-toolbar { display: none; }
      .sticker { width: 3in; height: 4in; min-height: 0; margin: 0; padding-right: 2mm; padding-left: 2mm; box-shadow: none; break-after: page; page-break-after: always; }
      .sticker:last-child { break-after: auto; page-break-after: auto; }
    }
  </style>
  <style id="print-size-rules"></style>
</head>
<body>
  <div class="print-toolbar">
    <div class="print-size">
      <label for="print-size">Print size</label>
      <select id="print-size">
        <option value="2x1">2 x 1 in</option>
        <option value="3x2">3 x 2 in</option>
        <option value="3x4" selected>3 x 4 in</option>
        <option value="4x6">4 x 6 in</option>
        <option value="custom">Custom</option>
      </select>
      <span class="print-size__custom" id="custom-print-size" hidden>
        <label for="print-width">W</label>
        <input id="print-width" type="number" min="0.5" max="24" step="0.1" value="3" aria-label="Custom width in inches">
        <label for="print-height">H</label>
        <input id="print-height" type="number" min="0.5" max="24" step="0.1" value="4" aria-label="Custom height in inches">
        <span>in</span>
      </span>
      <span class="print-size__hint">For full details and larger text, choose a larger label.</span>
    </div>
    <button id="print-button" type="button" onclick="printInvoices()">Print <?= count($printInvoices) > 1 ? 'all stickers' : 'sticker' ?></button>
    <a href="<?= $e(\App\Helpers\Url::to('/invoices')) ?>">Back to invoices</a>
  </div>
  <?php foreach ($printInvoices as $printData): $invoice = $printData['invoice']; ?>
    <article class="sticker">
      <header class="brand-row">
        <div class="brand-lockup">
          <?php if ($logoUrl !== ''): ?><img src="<?= $e($logoUrl) ?>" alt="" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><div class="brand-name" hidden><?= $e($business['name']) ?></div><?php else: ?><div class="brand-name"><?= $e($business['name']) ?></div><?php endif; ?>
        </div>
        <div class="document-title"><?= $e($documentSettings['invoice_title']) ?></div>
      </header>
      <div class="invoice-number"><?= $e($invoice['invoice_number']) ?></div>
      <div class="order-ref">Order <?= $e($invoice['order_number']) ?>  -  <?= $e(substr((string) $invoice['order_date'], 0, 16)) ?></div>

      <section class="address-card">
        <div class="eyebrow">Ship to</div>
        <div class="customer-name"><?= $e($invoice['customer_name']) ?></div>
        <div class="customer-details"><?= $e($invoice['customer_phone']) ?><br><?= nl2br($e($invoice['shipping_address'] ?? '')) ?></div>
      </section>

      <table class="items">
        <thead><tr><th>Item / variant</th><th>Qty</th><th>Amount</th></tr></thead>
        <tbody>
          <?php foreach ($printData['items'] as $item): ?>
            <tr>
              <td>
                <div class="item-name"><?= $e($item['product_name']) ?></div>
                <?php if (!empty($item['variant_description'])): ?><div class="item-variant"><?= $e($item['variant_description']) ?></div><?php endif; ?>
                <?php if (!empty($item['sku'])): ?><div class="item-sku">SKU <?= $e($item['sku']) ?></div><?php endif; ?>
              </td>
              <td><?= number_format((float) $item['quantity'], 2) ?></td>
              <td><?= $e($business['currency']) ?> <?= number_format((float) $item['line_total'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="total-row"><span>COLLECT / TOTAL</span><strong><?= $e($business['currency']) ?> <?= number_format((float) $invoice['total'], 2) ?></strong></div>
      <div class="barcode-block">
        <img src="<?= $e($printData['barcodeData']) ?>" alt="Barcode for invoice <?= $e($invoice['invoice_number']) ?>">
        <span class="barcode-number"><?= $e($invoice['invoice_number']) ?></span>
      </div>
      <?php if ($documentSettings['invoice_memo'] !== ''): ?><div class="memo"><?= nl2br($e($documentSettings['invoice_memo'])) ?></div><?php endif; ?>
      <?php if ($documentSettings['pdf_memo'] !== ''): ?><div class="memo"><?= nl2br($e($documentSettings['pdf_memo'])) ?></div><?php endif; ?>
      <footer class="label-footer"><span>PACK  -  SCAN  -  SHIP</span></footer>
    </article>
  <?php endforeach; ?>
  <script>
    const printSize = document.getElementById('print-size');
    const customPrintSize = document.getElementById('custom-print-size');
    const printWidth = document.getElementById('print-width');
    const printHeight = document.getElementById('print-height');
    const printButton = document.getElementById('print-button');
    const printSizeRules = document.getElementById('print-size-rules');
    const printPresets = {
      '2x1': [2, 1],
      '3x2': [3, 2],
      '3x4': [3, 4],
      '4x6': [4, 6]
    };

    function updatePrintSize() {
      const isCustom = printSize.value === 'custom';
      customPrintSize.hidden = !isCustom;
      const dimensions = isCustom
        ? [Number(printWidth.value), Number(printHeight.value)]
        : printPresets[printSize.value];
      const isValid = dimensions.every(value => Number.isFinite(value) && value >= 0.5 && value <= 24);
      printButton.disabled = !isValid;
      if (!isValid) {
        return;
      }

      const [width, height] = dimensions;
      printSizeRules.textContent = `@page { size: ${width}in ${height}in; margin: 0; } .sticker { width: ${width}in; height: ${height}in; min-height: 0; }`;
    }

    function printInvoices() {
      if (printSize.value === 'custom' && (!printWidth.reportValidity() || !printHeight.reportValidity())) {
        return;
      }
      updatePrintSize();
      if (!printButton.disabled) {
        window.print();
      }
    }

    printSize.addEventListener('change', updatePrintSize);
    printWidth.addEventListener('input', updatePrintSize);
    printHeight.addEventListener('input', updatePrintSize);
    updatePrintSize();
  </script>
</body>
</html>
