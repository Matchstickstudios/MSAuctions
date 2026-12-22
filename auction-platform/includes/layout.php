<?php
/** Page header. Pass $t (tournament row) and $tab to show the tournament sub-navigation. */
function page_header(string $title, ?array $t = null, string $tab = ''): void {
    $u = current_user();
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?>};</script>
<script src="<?= e(url('assets/app.js')) ?>" defer></script>
</head>
<body>
<header class="topbar">
  <a class="brand" href="<?= e(url($u ? 'dashboard.php' : 'index.php')) ?>"><span class="brand-mark">🔨</span><?= e(APP_NAME) ?></a>
  <nav>
    <?php if ($u): ?>
      <a href="<?= e(url('dashboard.php')) ?>">My Auctions</a>
      <span class="muted hide-sm"><?= e($u['name']) ?></span>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('logout.php')) ?>">Log out</a>
    <?php else: ?>
      <a href="<?= e(url('login.php')) ?>">Log in</a>
      <a class="btn btn-sm" href="<?= e(url('register.php')) ?>">Create free account</a>
    <?php endif; ?>
  </nav>
</header>
<?php if ($t): $id = (int)$t['id']; ?>
<div class="t-head">
  <div class="wrap t-head-in">
    <div class="t-title">
      <?php if ($t['logo']): ?><img src="<?= e(url($t['logo'])) ?>" alt=""><?php else: ?><span class="t-icon"><?= sport($t['sport'])['icon'] ?></span><?php endif; ?>
      <div><h1><?= e($t['name']) ?></h1><span class="badge badge-<?= e($t['status']) ?>"><?= e(ucfirst($t['status'])) ?></span></div>
    </div>
    <nav class="tabs">
      <?php foreach (['overview' => ['tournament.php', 'Overview'], 'settings' => ['tournament_edit.php', 'Settings'], 'teams' => ['teams.php', 'Teams'],
                      'players' => ['players.php', 'Players'], 'control' => ['control.php', 'Control Room'], 'links' => ['links.php', 'Screens & Links'],
                      'results' => ['results.php', 'Results']] as $k => [$file, $label]): ?>
        <a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= e(url("$file?t=$id")) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</div>
<?php endif; ?>
<main class="wrap">
<?php foreach (take_flash() as [$type, $msg]): ?>
  <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
<?php endforeach;
}

function page_footer(): void { ?>
</main>
<footer class="foot wrap muted">© <?= date('Y') ?> <?= e(APP_NAME) ?> · Live player auctions</footer>
</body>
</html>
<?php }
