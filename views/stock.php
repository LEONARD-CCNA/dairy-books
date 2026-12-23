<?php
use DairyBooks\Stock;

$products = $b->db->all('SELECT * FROM products ORDER BY raw, name');
$places = $b->db->all('SELECT * FROM locations ORDER BY name');
$expired = array_filter($b->stock->alerts($today), fn ($a) => $a['days_left'] < 0);
$hidden = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
$where = fn (string $label, string $name) => '<label>' . $label . '<select name="' . $name . '">' . options($places, 'id', fn ($l) => $l['name']) . '</select></label>';
?>
<section class="card"><h2>In stock</h2>
<table><thead><tr><th>Location</th><th>Product</th><th class="num">Quantity</th><th class="num">Cost (KES)</th><th>Next to expire</th></tr></thead><tbody>
<?php foreach ($b->stock->onHand() as $r): ?><tr><td><?= e($r['location']) ?></td><td><?= e($r['name']) ?></td><td class="num"><?= e(Stock::qty($r['qty'])) ?> <?= e($r['unit']) ?></td><td><?= money($r['cost']) ?></td><td><span class="tag <?= $r['next_expiry'] < $today ? 'bad' : '' ?>"><?= e($r['next_expiry']) ?></span></td></tr><?php endforeach ?>
</tbody></table>
<?php if ($expired && $can('stock')): ?><form method="post" action="/stock/writeoff"><?= $hidden ?><button><?= count($expired) === 1 ? 'Write off the 1 expired batch' : 'Write off the ' . count($expired) . ' expired batches' ?></button></form><?php endif ?>
</section>
<?php if ($can('stock')): ?><div class="forms">
<form method="post" action="/stock/produce" class="card"><h2>Record production</h2><?= $hidden ?>
  <label>Product<select name="product"><?= options(array_values(array_filter($products, fn ($p) => !$p['raw'])), 'id', fn ($p) => $p['name']) ?></select></label>
  <?= $where('Made at', 'location') . field('Date', 'date', 'date', $today) . field('Raw milk used (litres)', 'litres', 'text', '', 'inputmode="decimal"') . field('Quantity made', 'output', 'text', '', 'inputmode="decimal"') ?>
  <button>Record</button></form>
<form method="post" action="/stock/transfer" class="card"><h2>Move stock</h2><?= $hidden ?>
  <label>Product<select name="product"><?= options($products, 'id', fn ($p) => $p['name']) ?></select></label>
  <?= $where('From', 'from') . $where('To', 'to') . field('Date', 'date', 'date', $today) . field('Quantity', 'quantity', 'text', '', 'inputmode="decimal"') ?>
  <button>Move</button></form>
</div><?php endif ?>
