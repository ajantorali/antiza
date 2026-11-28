<?php
$pagination = $pagination ?? null;
$paginationPath = (string) ($paginationPath ?? '');
if (is_array($pagination)):
  $page = (int) $pagination['page'];
  $perPage = (int) $pagination['perPage'];
  $totalRows = (int) $pagination['totalRows'];
  $totalPages = (int) $pagination['totalPages'];
  $startRow = $totalRows === 0 ? 0 : (($page - 1) * $perPage) + 1;
  $endRow = min($totalRows, $page * $perPage);
  $query = $_GET;
  unset($query['page'], $query['per_page']);
  $linkForPage = static function (int $targetPage) use ($query, $perPage, $paginationPath): string {
      $linkQuery = $query;
      $linkQuery['page'] = $targetPage;
      $linkQuery['per_page'] = $perPage;
      return \App\Helpers\Url::to($paginationPath . '?' . http_build_query($linkQuery));
  };
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 border-top">
  <div class="small text-secondary">Showing <?= number_format($startRow) ?>–<?= number_format($endRow) ?> of <?= number_format($totalRows) ?></div>
  <div class="d-flex flex-wrap align-items-center gap-2">
    <form method="get" action="<?= htmlspecialchars(\App\Helpers\Url::to($paginationPath), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" class="d-flex align-items-center gap-2">
      <?php foreach ($query as $key => $value): if (is_scalar($value)): ?><input type="hidden" name="<?= htmlspecialchars((string)$key, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" value="<?= htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?php endif; endforeach; ?>
      <label class="small text-secondary" for="rows-per-page">Rows/page</label>
      <input class="form-control form-control-sm" id="rows-per-page" name="per_page" type="number" min="1" max="1000" step="1" value="<?= $perPage ?>" style="width:95px" aria-label="Rows per page">
      <button class="btn btn-sm btn-outline-primary" type="submit">Apply</button>
    </form>
    <nav aria-label="Pagination"><ul class="pagination pagination-sm mb-0">
      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($linkForPage(max(1, $page - 1)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Previous</a></li>
      <?php $firstPage = max(1, min($page - 2, $totalPages - 4)); $lastPage = min($totalPages, $firstPage + 4); for ($number = $firstPage; $number <= $lastPage; $number++): ?>
        <li class="page-item <?= $number === $page ? 'active' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($linkForPage($number), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= $number ?></a></li>
      <?php endfor; ?>
      <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= htmlspecialchars($linkForPage(min($totalPages, $page + 1)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">Next</a></li>
    </ul></nav>
  </div>
</div>
<?php endif; ?>
