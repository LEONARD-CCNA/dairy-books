<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Dairy Books</title>
<link rel="stylesheet" href="/style.css">
</head>
<body>
<?php if ($user): ?>
<header>
  <strong>Dairy Books</strong>
  <nav aria-label="Main">
    <?php foreach ($pages as $path => [$name]): ?><a href="<?= e($path) ?>"<?= $name === $title ? ' aria-current="page"' : '' ?>><?= e($name) ?></a><?php endforeach ?>
  </nav>
  <form method="post" action="/logout"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><span><?= e($user['name']) ?>, <?= e($user['role']) ?></span> <button class="link">Sign out</button></form>
</header>
<?php endif ?>
<main class="<?= e($view) ?>">
<h1><?= e($title) ?></h1>
<?php if ($flash): ?><p role="status" class="flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></p><?php endif ?>
<?= $content ?>
</main>
</body>
</html>
