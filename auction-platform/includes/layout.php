<?php
/** Fonts and stylesheet, shared by every page. */
function head_assets(): void { ?>
<link rel="icon" type="image/svg+xml" href="<?= e(asset('logo.svg')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Saira+Condensed:wght@600;700;800&family=Saira:wght@400;500;600;700&family=Jost:wght@500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('style.css')) ?>">
<?php }

/** Dark theme switch. The script right after it shows the saved choice. */
function theme_switch(): void { ?>
<button type="button" class="sw" role="switch" aria-checked="false" data-theme title="Dark theme"><i><img src="<?= e(asset('ball.svg')) ?>" alt=""></i><span>Dark theme</span></button><script>document.querySelector('[data-theme]').setAttribute('aria-checked', document.documentElement.classList.contains('night'));</script>
<?php }

/** Turns the saved dark theme on before the page is drawn. */
function theme_start(): void { ?>
<script>try { if (localStorage.msa_theme === 'dark') document.documentElement.classList.add('night'); } catch { /* private window */ }</script>
<?php }

/** Page header. Pass $t (tournament row) and $tab to show the tournament sub-navigation. */
function page_header(string $title, ?array $t = null, string $tab = ''): void {
    $u = current_user();
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<?php head_assets(); theme_start(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?>};</script>
<script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body class="enter">
<header class="topbar">
  <a class="brand" aria-label="<?= e(APP_NAME) ?>" href="<?= e(url($u ? 'dashboard.php' : 'index.php')) ?>"><img src="<?= e(asset('logo.svg')) ?>" alt=""><?php [$w1, $w2] = explode(' ', APP_NAME, 2) + [1 => '']; ?><span class="word"><b><?= e($w1) ?></b><i><?= e(mb_strtolower($w2)) ?></i></span></a>
  <nav>
    <?php theme_switch(); if ($u): ?>
      <a href="<?= e(url('dashboard.php')) ?>">My Auctions</a>
      <span class="muted hide-sm"><?= e($u['name']) ?></span>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('logout.php')) ?>">Log out</a>
    <?php else: ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('login.php')) ?>">Log in</a>
      <?php if (signup_open()): ?><a class="btn btn-sm" href="<?= e(url('register.php')) ?>">Create account</a><?php endif; ?>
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
<footer class="foot wrap muted">© <?= date('Y') ?> <?= e(APP_NAME) ?></footer>
</body>
</html>
<?php }
