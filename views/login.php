<form method="post" action="/login" class="card narrow">
  <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <?php if (isset($error)): ?><p role="alert" class="flash error"><?= e($error) ?></p><?php endif ?>
  <?= field('Email', 'email', 'email', $email ?? '', 'autocomplete="username"') ?>
  <?= field('Password', 'password', 'password', '', 'autocomplete="current-password"') ?>
  <button>Sign in</button>
</form>
