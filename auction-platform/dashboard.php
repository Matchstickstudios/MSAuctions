<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/league.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') { // delete the ticked auctions, only ever the user's own
    csrf_check();
    $ids = array_values(array_unique(array_map('intval', array_filter((array)($_POST['ids'] ?? []), 'is_scalar'))));
    $st = db()->prepare('SELECT * FROM tournaments WHERE id = ? AND user_id = ?'); $n = 0;
    foreach ($ids as $id) { $st->execute([$id, $u['id']]); if ($t = $st->fetch()) { delete_tournament($t); $n++; } }
    flash($n ? 'ok' : 'err', !$n ? 'Nothing was deleted.' : ($n === 1 ? 'Auction deleted.' : "$n auctions deleted."));
    redirect('dashboard.php');
}

$st = db()->prepare('SELECT t.*,
    (SELECT COUNT(*) FROM teams WHERE tournament_id = t.id) AS n_teams,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status NOT IN ("pending", "archived")) AS n_players,
    (SELECT COUNT(*) FROM players WHERE tournament_id = t.id AND status = "sold" AND is_icon = 0) AS n_sold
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
  <div class="row"><?php if ($list): ?><button type="button" class="btn btn-ghost" id="pickOn">🗑 Select and delete</button><?php endif; if ($list && !$hasSample) $sampleBtn(''); if ($list && !$hasLeague) $leagueBtn(''); ?><a class="btn" href="<?= e(url('tournament_new.php')) ?>">+ Create new auction</a></div>
</div>

<?php if (!$list): ?>
  <div class="card" style="text-align:center;padding:50px 20px">
    <div style="font-size:48px">🏏</div>
    <h2>No auctions yet</h2>
    <p class="muted">New here? Open the sample auction first. It is filled with made-up teams and players, so you can try everything safely.</p>
    <div class="row" style="justify-content:center"><a class="btn btn-lg" href="<?= e(url('tournament_new.php')) ?>">Create new auction</a><?php $sampleBtn('btn-lg'); $leagueBtn('btn-lg'); ?></div>
  </div>
<?php else: ?>
  <form method="post" id="pickForm" data-bad data-word="delete" data-ok="Delete forever" data-confirm="This cannot be undone."><?= csrf_field() ?>
  <div class="grid g3" id="tGrid">
  <?php foreach ($list as $t): ?>
    <div class="t-wrap"><a class="card t-card" href="<?= e(url('tournament.php?t=' . $t['id'])) ?>">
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
    </a><label class="t-pick"><input type="checkbox" name="ids[]" value="<?= (int)$t['id'] ?>" data-name="<?= e($t['name']) ?>" aria-label="Select <?= e($t['name']) ?>"></label></div>
  <?php endforeach; ?>
  </div>
  <div class="pickbar" id="pickBar" hidden><b role="status"></b><button type="button" class="btn btn-ghost" id="pickAll">Select all</button><button type="button" class="btn btn-ghost" id="pickOff">Cancel</button><button class="btn btn-bad" id="pickDel">Delete</button></div>
  </form>
  <script>
  (() => {
    const q = s => document.querySelector(s), all = s => [...document.querySelectorAll(s)], boxes = all('#tGrid .t-pick input'), form = q('#pickForm');
    let on = false;
    const show = () => {
      const sel = boxes.filter(b => b.checked), n = sel.length, one = n === 1;
      q('#tGrid').classList.toggle('picking', on); all('#tGrid .t-card').forEach(a => { a.inert = on; }); q('#pickBar').hidden = !on; q('#pickOn').hidden = on;
      q('#pickBar b').textContent = n ? n + ' selected' : 'Tap the auctions you want to delete'; q('#pickDel').disabled = !n; q('#pickDel').textContent = n ? 'Delete ' + n : 'Delete'; q('#pickAll').textContent = n === boxes.length ? 'Clear all' : 'Select all';
      form.dataset.title = one ? 'Delete this auction?' : 'Delete these ' + n + ' auctions?';
      form.dataset.confirm = sel.map(b => b.dataset.name).join(', ') + '. All ' + (one ? 'its' : 'their') + ' teams, players, photos and bids are deleted. This cannot be undone.';
    };
    const mode = v => { on = v; boxes.forEach(b => { b.checked = false; }); show(); };
    boxes.forEach(b => { b.onchange = show; });
    q('#pickOn').onclick = () => { mode(true); boxes[0].focus({ preventScroll: true }); };
    q('#pickOff').onclick = () => { mode(false); q('#pickOn').focus(); };
    q('#pickAll').onclick = () => { const v = boxes.some(b => !b.checked); boxes.forEach(b => { b.checked = v; }); show(); };
    mode(false);
  })();
  </script>
<?php endif;
page_footer();
