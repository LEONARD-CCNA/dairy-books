<?php $hidden = '<input type="hidden" name="csrf" value="' . e($csrf) . '">'; ?>
<section class="card"><table><thead><tr><th>Asset</th><th>Bought</th><th>Method</th><th class="num">Cost (KES)</th><th class="num">Depreciated</th><th class="num">Book value</th></tr></thead><tbody>
<?php foreach ($b->db->all('SELECT * FROM assets ORDER BY id') as $a): ?><tr><td><?= e($a['name']) ?></td><td><?= e($a['bought_on']) ?></td><td><?= $a['method'] === 'straight' ? 'Straight line, ' . e($a['life_months']) . ' months' : 'Reducing balance, ' . e((string) ($a['yearly_rate'] / 100)) . '% a year' ?></td><td><?= money($a['cost']) ?></td><td><?= money($a['depreciated']) ?></td><td><?= money($a['cost'] - $a['depreciated']) ?></td></tr><?php endforeach ?>
</tbody></table></section>
<?php if ($can('assets')): ?><div class="forms">
<form method="post" action="/assets/buy" class="card"><h2>Buy an asset</h2><?= $hidden ?>
  <?= field('Name', 'name') . field('Date', 'date', 'date', $today) . field('Cost (KES)', 'cost') . field('Value at the end (KES)', 'residual', 'text', '0') ?>
  <label>Method<select name="method"><option value="straight">Straight line</option><option value="reducing">Reducing balance</option></select></label>
  <?= field('Life in months, or % a year', 'term') ?><button>Add</button></form>
<form method="post" action="/assets/depreciate" class="card"><h2>Charge a month</h2><?= $hidden ?>
  <?= field('Month', 'month', 'month', substr($today, 0, 7)) ?><button>Charge depreciation</button></form>
</div><?php endif ?>
