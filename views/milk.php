<?php
use DairyBooks\Stock;

$farmers = $b->db->all('SELECT f.*, l.name location, l.currency, (SELECT COALESCE(SUM(remaining),0) FROM advances a WHERE a.farmer_id = f.id) advance FROM farmers f JOIN locations l ON l.id = f.location_id ORDER BY code');
$recent = $b->db->all('SELECT d.*, f.code, f.name FROM deliveries d JOIN farmers f ON f.id = d.farmer_id ORDER BY d.date DESC, d.id DESC LIMIT 15');
$hidden = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
?>
<?php if ($can('milk')): ?>
<div class="forms">
<form method="post" action="/milk/deliver" class="card"><h2>Record a delivery</h2><?= $hidden ?>
  <label>Farmer<select name="farmer"><?= options($farmers, 'code', fn ($f) => "{$f['code']} {$f['name']}") ?></select></label>
  <?= field('Date', 'date', 'date', $today) . field('Litres', 'litres', 'text', '', 'inputmode="decimal"') ?>
  <label>Grade<select name="grade"><option>A</option><option>B</option><option>C</option></select></label>
  <button>Record</button></form>
<form method="post" action="/milk/import" class="card"><h2>Import from the weighing system</h2><?= $hidden ?>
  <label>CSV rows<textarea name="csv" rows="4" required placeholder="ref,farmer,date,litres,grade"></textarea></label>
  <button>Import</button></form>
<form method="post" action="/milk/farmer" class="card"><h2>Add a farmer</h2><?= $hidden ?>
  <?= field('Code', 'code') . field('Name', 'name') . field('Phone', 'phone', 'tel') ?>
  <label>Delivers to<select name="location"><?= options($b->db->all('SELECT * FROM locations ORDER BY name'), 'id', fn ($l) => $l['name']) ?></select></label>
  <button>Add</button></form>
<?php if ($can('pay.prepare')): ?>
<form method="post" action="/milk/advance" class="card"><h2>Pay an advance</h2><?= $hidden ?>
  <label>Farmer<select name="farmer_id"><?= options($farmers, 'id', fn ($f) => "{$f['code']} {$f['name']} ({$f['currency']})") ?></select></label>
  <?= field('Date', 'date', 'date', $today) . field('Amount', 'amount', 'text', '', 'inputmode="decimal"') ?>
  <button>Pay</button></form>
<?php endif ?>
</div>
<?php endif ?>
<section class="card"><h2>Latest deliveries</h2>
<table><thead><tr><th>Date</th><th>Farmer</th><th class="num">Litres</th><th>Grade</th><th class="num">Amount</th><th>Payment</th></tr></thead><tbody>
<?php foreach ($recent as $d): ?><tr><td><?= e($d['date']) ?></td><td><?= e("{$d['code']} {$d['name']}") ?></td><td class="num"><?= e(Stock::qty($d['litres'])) ?></td><td><?= e($d['grade']) ?></td><td class="num"><?= e($d['currency']) ?> <?= money($d['amount'], $d['currency']) ?></td><td><?= $d['payment_batch_id'] ? '<a href="/payments/' . e($d['payment_batch_id']) . '">Run ' . e($d['payment_batch_id']) . '</a>' : 'Not yet' ?></td></tr><?php endforeach ?>
</tbody></table></section>
<section class="card"><h2>Farmers</h2>
<table><thead><tr><th>Code</th><th>Name</th><th>Delivers to</th><th class="num">Advance left</th></tr></thead><tbody>
<?php foreach ($farmers as $f): ?><tr><td><?= e($f['code']) ?></td><td><?= e($f['name']) ?></td><td><?= e($f['location']) ?></td><td class="num"><?= e($f['currency']) ?> <?= money($f['advance'], $f['currency']) ?></td></tr><?php endforeach ?>
</tbody></table></section>
