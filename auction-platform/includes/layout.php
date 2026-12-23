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

/** Matchstick Studios watermark, bottom right. */
function watermark(): void { ?>
<div class="wm" aria-hidden="true"><svg viewBox="0 0 814 312"><image href="<?= e(asset('logo-flame.webp')) ?>" x="0" y="0" width="124" height="254"/><image class="mt" href="<?= e(asset('logo-stick.webp')) ?>" x="20" y="214" width="152" height="98"/><image class="mw" href="<?= e(asset('logo-stick-w.webp')) ?>" x="20" y="214" width="152" height="98"/><image href="<?= e(asset('logo-word.webp')) ?>" x="194" y="71" width="620" height="104"/><image class="mt" href="<?= e(asset('logo-studios.webp')) ?>" x="292" y="185" width="408" height="81"/><image class="mw" href="<?= e(asset('logo-studios-w.webp')) ?>" x="292" y="185" width="408" height="81"/></svg></div>
<?php }

/** The eye that shows or hides a password. Put it after the input, inside <span class="pw">. */
function password_eye(): string
{
    return '<button type="button" class="pw-eye" aria-label="Show password" aria-pressed="false" title="Show password"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="cut" d="M4 4l16 16"/></svg></button>';
}

/** The "Powered by Matchstick Studios" loader while a page opens. It goes away by itself (the same look as loader() in app.js). */
function brand_loader(int $ms = 1000): void { ?>
<div class="ld auto" role="status" style="--d:<?= $ms ?>ms"><div><svg viewBox="0 0 172 312" aria-hidden="true"><image class="fl" href="<?= e(asset('logo-flame.webp')) ?>" x="0" y="0" width="124" height="254"/><image class="w" href="<?= e(asset('logo-stick-w.webp')) ?>" x="20" y="214" width="152" height="98"/></svg><small>Powered by</small><svg class="wdm" viewBox="194 71 620 196" role="img" aria-label="Matchstick Studios"><image href="<?= e(asset('logo-word.webp')) ?>" x="194" y="71" width="620" height="104"/><image class="w" href="<?= e(asset('logo-studios-w.webp')) ?>" x="292" y="185" width="408" height="81"/></svg><span class="burn"><u></u></span></div></div>
<?php }

/** One look for everything that can go wrong: a number, what happened, and a way on. $links: label => address. */
function err_card(int $code, string $word, string $title, string $text, array $links = []): void { ?>
<section class="card err"><div class="err-n" aria-hidden="true"><?php foreach (str_split((string)$code) as $c) echo $c === '0' ? '<img src="' . e(asset('ball.svg')) . '" alt="">' : $c; ?></div>
  <p class="eyebrow"><?= e($word) ?> · Error <?= $code ?></p><h1><?= e($title) ?></h1><p class="muted"><?= e($text) ?></p>
  <div class="row"><?php $first = true; foreach ($links as $label => $href): ?><a class="btn btn-lg <?= $first ? '' : 'btn-ghost' ?>" href="<?= e($href) ?>"><?= e($label) ?></a><?php $first = false; endforeach; ?></div></section>
<?php }

/** Stop with an error page. It needs no database, so it also works when the database is down. The api/ files answer in JSON. */
function stop_page(int $code, string $word, string $title, string $text, array $links = []): void {
    while (ob_get_level() > 0) ob_end_clean();
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false) json_out(['ok' => false, 'error' => $title . '. ' . $text], $code);
    if (!headers_sent()) { http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); } ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<?php head_assets(); theme_start(); ?>
</head>
<body><main class="wrap err-page"><?php err_card($code, $word, $title, $text, $links); ?><div class="by"><span>Powered by</span><?php watermark(); ?></div></main></body>
</html>
<?php exit;
}
/** The address of this page, to load it again. */
function here(): string { return (string)($_SERVER['REQUEST_URI'] ?? url()); }

// Anything unexpected: written to the server's log, never shown to the visitor.
if (PHP_SAPI !== 'cli') ob_start(); // keeps a half-made page back, so an error page can replace it
if (PHP_SAPI !== 'cli') set_exception_handler(function (Throwable $ex): void {
    error_log((string)$ex);
    if ($ex instanceof PDOException && in_array((int)($ex->errorInfo[1] ?? $ex->getCode()), [1040, 1044, 1045, 1049, 2002, 2003, 2006], true))
        stop_page(503, 'Rain stopped play', 'The site is not ready', 'The database is not answering. Please try again in a few minutes.', ['Try again' => here()]);
    stop_page(500, 'Rain stopped play', 'Something went wrong', 'Nothing you saved is lost. Please try again. If it keeps happening, tell the organiser.', ['Try again' => here(), 'Home' => url('index.php')]);
});

/** The small pictures in the tab bar and menu (same as the standalone app). */
function ico(string $k): string {
    static $all = [
        'overview' => '<path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'teams' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
        'players' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.5 3.5-7 8-7s8 2.5 8 7"/>',
        'control' => '<path d="M14.5 12.500l-8 8a2.12 2.12 0 1 1-3-3l8-8M16 16l6-6M8 8l6-6M9 7l8 8M21 11l-8-8"/>',
        'results' => '<path d="M7 4h10v5a5 5 0 0 1-10 0zM7 5H4v1a4 4 0 0 0 3 4M17 5h3v1a4 4 0 0 1-3 4M12 14v7M8 21h8"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'all' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'new' => '<path d="M12 5v14M5 12h14"/>',
        'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="4"/>',
        'install' => '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
        'links' => '<path d="M10 13a5 5 0 0 0 7.5.500l3-3a5 5 0 0 0-7-7l-1.7 1.700M14 11a5 5 0 0 0-7.5-.500l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' . $all[$k] . '</svg>';
}

/** Pages of one auction: key => [file, label]. */
const AUCTION_TABS = ['overview' => ['tournament.php', 'Overview'], 'teams' => ['teams.php', 'Teams'], 'players' => ['players.php', 'Players'],
    'links' => ['links.php', 'Links'], 'control' => ['control.php', 'Live auction'], 'results' => ['results.php', 'Results'], 'settings' => ['tournament_edit.php', 'Settings']];

/** Phones: the tab bar at the bottom, and the menu behind "More". */
function phone_nav(?array $t, string $tab): void {
    $a = function (string $path, string $icon, string $label, bool $on = false): void { ?>
<a href="<?= e(url($path)) ?>" <?= $on ? 'class="active" aria-current="page"' : '' ?>><?= ico($icon) ?><?= e($label) ?></a><?php };
    if (!$t) {
        $here = basename($_SERVER['SCRIPT_NAME']); ?>
<nav class="tabbar" aria-label="Main"><?php $a('dashboard.php', 'all', 'My auctions', $here === 'dashboard.php'); $a('tournament_new.php', 'new', 'New auction', $here === 'tournament_new.php'); ?></nav>
<?php return;
    }
    $main = ['overview', 'teams', 'players', 'control'];
    $rest = array_diff_key(AUCTION_TABS, array_flip($main));
    $go = fn(string $k) => $a(AUCTION_TABS[$k][0] . '?t=' . (int)$t['id'], $k, $k === 'control' ? 'Live' : AUCTION_TABS[$k][1], $tab === $k); ?>
<nav class="tabbar" aria-label="Auction pages"><?php foreach ($main as $k) $go($k); ?><button type="button" data-menu aria-haspopup="dialog" <?= isset($rest[$tab]) ? 'class="active" aria-current="page"' : '' ?>><?= ico('more') ?>More</button></nav>
<dialog class="pop sheet" id="menu" aria-labelledby="menuT"><div class="bid-h"><h2 id="menuT">More</h2><button type="button" class="x" aria-label="Close">✕</button></div>
  <nav class="menu"><?php foreach (array_keys($rest) as $k) $go($k); ?><hr><?php $a('dashboard.php', 'all', 'My auctions'); $a('tournament_new.php', 'new', 'New auction'); $a('logout.php', 'players', 'Log out'); ?>
    <button type="button" data-install hidden><?= ico('install') ?>Install app</button></nav></dialog>
<?php }

/** Popup with a form, for adding and editing. $back is the page behind it. Close the form with form_pop_end(). */
function form_pop(string $title, string $back, string $error = ''): void { ?>
<dialog class="pop form-pop" tabindex="-1" aria-labelledby="popT" data-back="<?= e($back) ?>"><form method="post" enctype="multipart/form-data">
  <div class="bid-h"><h2 id="popT"><?= e($title) ?></h2><button type="button" class="x" data-close aria-label="Close">✕</button></div>
  <div class="pop-in"><?= csrf_field() ?><input type="hidden" name="do" value="save"><?php if ($error !== ''): ?><div class="alert alert-err" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php }
function form_pop_end(string $save, bool $new): void { ?>
  </div><div class="pop-b"><button class="btn"><?= e($save) ?></button><?php if ($new): ?><button class="btn btn-ghost" name="more" value="1">Save and add another</button><?php else: ?><button type="button" class="btn btn-ghost" data-close>Cancel</button><?php endif; ?></div></form></dialog>
<?php }
/** What was typed in a form the server could not save, so the popup opens again with it. Given back once. */
function form_kept(string $form): ?array {
    $k = $_SESSION['kept'][$form] ?? null;
    unset($_SESSION['kept'][$form]);
    return $k;
}

/** Page header. Pass $t (tournament row) and $tab to show the tournament sub-navigation. */
function page_header(string $title, ?array $t = null, string $tab = ''): void {
    $u = current_user();
    $GLOBALS['phone_nav'] = $u ? [$t, $tab] : null;
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#1F1713">
<link rel="manifest" href="<?= e(url('assets/app/manifest.json')) ?>"><link rel="apple-touch-icon" href="<?= e(url('assets/app/icon-180.png')) ?>">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<?php head_assets(); theme_start(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?>};</script>
<script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body class="enter">
<header class="topbar">
  <a class="brand" aria-label="<?= e(APP_NAME) ?>" href="<?= e(url($u ? 'dashboard.php' : 'index.php')) ?>"><img src="<?= e(asset('logo.svg')) ?>" alt=""><span class="word"><b><?= e(APP_NAME) ?></b><i>cricket auction</i></span></a>
  <nav>
    <?php theme_switch(); if ($u): ?>
      <a href="<?= e(url('dashboard.php')) ?>">My Auctions</a>
      <span class="muted hide-sm"><?= e($u['name']) ?></span>
      <button type="button" class="btn btn-ghost btn-sm" data-install hidden>Install app</button>
      <a class="btn btn-ghost btn-sm <?= $t ? '' : 'keep' ?>" href="<?= e(url('logout.php')) ?>">Log out</a>
    <?php else: ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('login.php')) ?>">Log in</a>
      <?php if (signup_open()): ?><a class="btn btn-sm" href="<?= e(url('register.php')) ?>">Create account</a><?php endif; ?>
    <?php endif; ?>
  </nav>
</header>
<?php if ($t): $id = (int)$t['id']; ?>
<div class="t-head">
  <div class="wrap t-head-in">
    <div class="t-title"><a class="t-back" href="<?= e(url('dashboard.php')) ?>" aria-label="Back to My Auctions"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
      <?php if ($t['logo']): ?><img src="<?= e(url($t['logo'])) ?>" alt=""><?php else: ?><span class="t-icon"><?= sport($t['sport'])['icon'] ?></span><?php endif; ?>
      <div><h1><?= e($t['name']) ?></h1><span class="badge badge-<?= e($t['status']) ?>"><?= e(ucfirst($t['status'])) ?></span></div>
    </div>
    <nav class="tabs">
      <?php foreach (AUCTION_TABS as $k => [$file, $label]): ?>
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
<footer class="foot wrap muted">© <?= date('Y') ?> <?= e(APP_NAME) ?> · Powered by Matchstick Studios</footer>
<?php watermark(); if ($GLOBALS['phone_nav'] ?? null) phone_nav(...$GLOBALS['phone_nav']); ?>
</body>
</html>
<?php }
