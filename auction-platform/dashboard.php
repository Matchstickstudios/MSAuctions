<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/league.php';
$u = require_login();

$st = db()->prepare('SELECT t.*,
    (SELECT COUNT(*) FROM teams WHERE tournament_id = t.id) AS n_teams,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status NOT IN ("pending", "archived")) AS n_players,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status = "sold") AS n_sold
    FROM tournaments t WHERE t.user_id = ? ORDER BY t.id DESC');
$st->execute([$u['id']]);
$list = $st->fetchAll();

$hasSample = in_array(SAMPLE_NAME, array_column($list, 'name'), true);
$sampleBtn = function (string $cls): void { ?><form method="post" action="<?= e(url('sample.php')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-ghost <?= $cls ?>">🏏 Try a sample auction</button></form><?php };
$hasLeague = in_array(LEAGUE_NAME, array_column($list, 'name'), true);
$leagueBtn = function (string $cls): void { ?><form method="post" action="<?= e(url('sample.php')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="kind" value="league"><button class="btn btn-ghost <?= $cls ?>">🏆 Try an IPL-style auction</button></form><?php };

page_header('My auctions');
?>
<?php if (empty($_SESSION['brand_home'])) { $_SESSION['brand_home'] = 1; brand_loader(); } ?>
<div class="row between banner" style="margin-bottom:20px">
  <div><h1>My auctions</h1></div>
  <div class="row"><?php if ($list && !$hasSample) $sampleBtn(''); if ($list && !$hasLeague) $leagueBtn(''); ?><a class="btn" href="<?= e(url('tournament_new.php')) ?>">+ Create new auction</a></div>
</div>

<?php if (!$list): ?>
  <div class="card" style="text-align:center;padding:50px 20px">
    <div style="font-size:48px">🏏</div>
    <h2>No auctions yet</h2>
    <p class="muted">New here? Open the sample auction first. It is filled with made-up teams and players, so you can try everything safely.</p>
    <div class="row" style="justify-content:center"><a class="btn btn-lg" href="<?= e(url('tournament_new.php')) ?>">Create new auction</a><?php $sampleBtn('btn-lg'); $leagueBtn('btn-lg'); ?></div>
  </div>
<?php else: ?>
  <div class="grid g3">
  <?php foreach ($list as $t): ?>
    <a class="card t-card" href="<?= e(url('tournament.php?t=' . $t['id'])) ?>">
      <div class="row between">
        <span style="font-size:28px"><?= sport($t['sport'])['icon'] ?></span>
        <span class="badge badge-<?= e($t['status']) ?>"><?= e($t['status']) ?></span>
      </div>
      <h3 style="margin:10px 0 4px"><?= e($t['name']) ?></h3>
      <div class="muted small"><?= e($t['auction_date'] ? date('d M Y', strtotime($t['auction_date'])) : 'Date not set') ?><?= $t['venue'] ? ' · ' . e($t['venue']) : '' ?></div>
      <div class="row small" style="margin-top:12px">
        <span class="chip"><?= (int)$t['n_teams'] ?> teams</span>
        <span class="chip"><?= (int)$t['n_players'] ?> players</span>
        <span class="chip"><?= (int)$t['n_sold'] ?> sold</span>
      </div>
    </a>
  <?php endforeach; ?>
  </div>
<?php endif;
page_footer();
