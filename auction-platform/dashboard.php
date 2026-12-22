<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

$st = db()->prepare('SELECT t.*,
    (SELECT COUNT(*) FROM teams WHERE tournament_id = t.id) AS n_teams,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status <> "pending") AS n_players,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status = "sold") AS n_sold
    FROM tournaments t WHERE t.user_id = ? ORDER BY t.id DESC');
$st->execute([$u['id']]);
$list = $st->fetchAll();

page_header('My auctions');
?>
<div class="row between" style="margin-bottom:20px">
  <div><h1 style="margin:0">My auctions</h1></div>
  <a class="btn" href="<?= e(url('tournament_new.php')) ?>">+ Create new auction</a>
</div>

<?php if (!$list): ?>
  <div class="card" style="text-align:center;padding:50px 20px">
    <div style="font-size:48px">🏏</div>
    <h2>No auctions yet</h2>
    <p class="muted">Create your first tournament auction. It takes about a minute.</p>
    <a class="btn btn-lg" href="<?= e(url('tournament_new.php')) ?>">Create new auction</a>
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
