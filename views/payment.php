<?php
use DairyBooks\Stock;

$run = $b->farmers->batch($id);
$lines = $b->farmers->lines($id);
$c = $run['currency'];
$sum = fn (string $k) => array_sum(array_column($lines, $k));
$button = fn (string $action, string $label, string $more = '') => '<form method="post" action="/payments/' . $action . '" class="row"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="back" value="/payments/' . $id . '"><input type="hidden" name="id" value="' . $id . '">' . $more . '<button>' . $label . '</button></form>';
?>
<p>Milk from <?= e($run['from_date']) ?> to <?= e($run['to_date']) ?>. Status: <strong><?= e($run['status']) ?></strong><?= $run['paid_on'] ? ' on ' . e($run['paid_on']) : '' ?>.</p>
<div class="actions">
<?php if ($run['status'] === 'draft' && $can('pay.approve')) echo $button('approve', 'Approve') ?>
<?php if ($run['status'] === 'approved' && $can('pay.prepare')): ?>
  <a class="button" href="/payments/<?= $id ?>/file">Download the payment file</a>
  <?= $button('pay', 'Record as paid', field('Paid on', 'date', 'date', $today)) ?>
<?php endif ?>
<?php if (in_array($run['status'], ['draft', 'approved'], true) && $can('pay.prepare')) echo $button('cancel', 'Cancel this run') ?>
</div>
<section class="card">
<table><thead><tr><th>Farmer</th><th>Phone</th><th class="num">Litres</th><th class="num">Earned (<?= e($c) ?>)</th><th class="num">Advance taken</th><th class="num">To pay</th></tr></thead><tbody>
<?php foreach ($lines as $l): ?><tr><td><?= e("{$l['code']} {$l['name']}") ?></td><td><?= e($l['phone']) ?></td><td class="num"><?= e(Stock::qty($l['litres'])) ?></td><td><?= money($l['gross'], $c) ?></td><td><?= money($l['deduction'], $c) ?></td><td><?= money($l['net'], $c) ?></td></tr><?php endforeach ?>
</tbody><tfoot><tr><th>Total</th><td></td><td class="num"><?= e(Stock::qty($sum('litres'))) ?></td><td><?= money($sum('gross'), $c) ?></td><td><?= money($sum('deduction'), $c) ?></td><td><?= money($sum('net'), $c) ?></td></tr></tfoot></table></section>
