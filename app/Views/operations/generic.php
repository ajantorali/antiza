<?php
$authenticated=true;
require dirname(__DIR__) . '/partials/header.php';
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?>
<main class="content"><div class="h3 fw-bold mb-1"><?= $e($title) ?></div><div class="text-secondary mb-4">Tenant data for <?= $e($business['name']) ?></div><div class="card overflow-hidden"><div class="table-responsive"><table class="table align-middle mb-0"><thead class="table-light"><tr><?php if($rows): foreach(array_keys($rows[0]) as $column): ?><th><?= $e(str_replace('_',' ',ucwords($column))) ?></th><?php endforeach; else:?><th>Records</th><?php endif;?></tr></thead><tbody><?php foreach($rows as $row):?><tr><?php foreach($row as $value):?><td><?= $e(is_string($value)&&strlen($value)>80?substr($value,0,80).'…':($value===null?'—':$value)) ?></td><?php endforeach;?></tr><?php endforeach; ?><?php if(!$rows):?><tr><td class="text-center text-secondary py-5">No records yet.</td></tr><?php endif;?></tbody></table></div></div></main>
<?php require dirname(__DIR__) . '/partials/footer.php'; ?>
