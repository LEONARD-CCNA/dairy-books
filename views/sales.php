<?php
$invoices = $b->db->all('SELECT i.*, c.name FROM invoices i JOIN customers c ON c.id = i.customer_id ORDER BY i.id DESC LIMIT 50');
$hidden = '<input type="hidden" name="csrf" value="' . e($csrf) . '">';
$open = array_values(array_filter($invoices, fn ($i) => $i['outstanding'] > 0));
$products = $b->db->all('SELECT * FROM products WHERE raw = 0 ORDER BY name');
?>
<div class="forms">
<?php if ($can('sell')): ?>
<form method="post" action="/sales/invoice" class="card wide"><h2>New invoice</h2><?= $hidden ?>
  <label>Customer<select name="customer"><?= options($b->db->all('SELECT * FROM customers ORDER BY name'), 'id', fn ($c) => "{$c['name']} ({$c['currency']})") ?></select></label>
  <label>Sold from<select name="location"><?= options($b->db->all("SELECT * FROM locations ORDER BY kind = 'plant' DESC, name"), 'id', fn ($l) => $l['name']) ?></select></label>
  <?= field('Date', 'date', 'date', $today) ?>
  <table><thead><tr><th>Product</th><th>Quantity</th><th>Price each</th></tr></thead><tbody>
  <?php foreach ($products as $p): ?><tr><td><?= e($p['name']) ?><input type="hidden" name="sku[]" value="<?= e($p['sku']) ?>"></td><td><input name="qty[]" inputmode="decimal" aria-label="Quantity of <?= e($p['name']) ?>"></td><td><input name="price[]" inputmode="decimal" aria-label="Price of <?= e($p['name']) ?>"></td></tr><?php endforeach ?>
  </tbody></table>
  <button>Save invoice</button></form>
<?php endif ?>
<?php if ($can('receipts') && $open): ?>
<form method="post" action="/sales/receive" class="card"><h2>Record a payment</h2><?= $hidden ?>
  <label>Invoice<select name="invoice"><?= options($open, 'id', fn ($i) => "{$i['number']} {$i['name']}") ?></select></label>
  <?= field('Date', 'date', 'date', $today) . field('Amount', 'amount', 'text', '', 'inputmode="decimal"') ?>
  <button>Record</button></form>
<?php endif ?>
</div>
<section class="card"><h2>Invoices</h2>
<table><thead><tr><th>Number</th><th>Customer</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Left to pay</th></tr></thead><tbody>
<?php foreach ($invoices as $i): ?><tr><td><?= e($i['number']) ?></td><td><?= e($i['name']) ?></td><td><?= e($i['date']) ?></td><td><span class="tag <?= $i['outstanding'] > 0 && $i['due_on'] < $today ? 'bad' : '' ?>"><?= e($i['due_on']) ?></span></td><td class="num"><?= e($i['currency']) ?> <?= money($i['net'] + $i['tax'], $i['currency']) ?></td><td><?= money($i['outstanding'], $i['currency']) ?></td></tr><?php endforeach ?>
</tbody></table></section>
