<section class="card"><table><thead><tr><th>When (UTC)</th><th>Who</th><th>Did</th><th>Details</th></tr></thead><tbody>
<?php foreach ($b->db->all('SELECT a.*, u.name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200') as $r): ?><tr><td><?= e($r['at']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['action']) ?></td><td class="detail"><?= e($r['detail']) ?></td></tr><?php endforeach ?>
</tbody></table></section>
