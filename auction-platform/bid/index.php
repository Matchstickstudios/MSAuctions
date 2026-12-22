<?php
/** Team owner's mobile bidding desk. Log in with team + 6-digit PIN. */
require __DIR__ . '/../includes/bootstrap.php';
$key = (string)($_GET['k'] ?? '');
$t = tournament_by_key($key);
if (!$t) { http_response_code(404); exit('Auction not found. Check the link you were sent.'); }
$tid = (int)$t['id'];
$pdo = db();

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['do'] ?? '') === 'logout') {
        unset($_SESSION['desk'][$tid]);
        header('Location: ' . url('bid/?k=' . $key));
        exit;
    }
    $st = $pdo->prepare('SELECT * FROM teams WHERE id = ? AND tournament_id = ?');
    $st->execute([(int)($_POST['team_id'] ?? 0), $tid]);
    $team = $st->fetch();
    if (!$team) $err = 'Please choose your team.';
    elseif ($team['pin_locked_until'] && strtotime($team['pin_locked_until']) > time()) $err = 'Too many wrong PINs. This team is locked for a few minutes. Ask the auctioneer for help.';
    elseif (hash_equals($team['pin'], preg_replace('/\D/', '', (string)($_POST['pin'] ?? '')))) {
        $pdo->prepare('UPDATE teams SET pin_fails = 0, pin_locked_until = NULL WHERE id = ?')->execute([$team['id']]);
        session_regenerate_id(true);
        $_SESSION['desk'][$tid] = (int)$team['id'];
        header('Location: ' . url('bid/?k=' . $key));
        exit;
    } else {
        $fails = (int)$team['pin_fails'] + 1;
        $pdo->prepare('UPDATE teams SET pin_fails = ?, pin_locked_until = ? WHERE id = ?')
            ->execute([$fails >= 8 ? 0 : $fails, $fails >= 8 ? date('Y-m-d H:i:s', time() + 600) : null, $team['id']]);
        sleep(1);
        $err = 'Wrong PIN. Please check and try again.';
    }
}

$teamId = (int)($_SESSION['desk'][$tid] ?? 0);
$team = null;
if ($teamId) {
    $st = $pdo->prepare('SELECT id, name, short_name, color, logo FROM teams WHERE id = ? AND tournament_id = ?');
    $st->execute([$teamId, $tid]);
    $team = $st->fetch();
    if (!$team) unset($_SESSION['desk'][$tid]);
}
$st = $pdo->prepare('SELECT id, name FROM teams WHERE tournament_id = ? ORDER BY name');
$st->execute([$tid]);
$teams = $st->fetchAll();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<meta name="theme-color" content="#0d1117">
<title><?= e($team ? $team['name'] . ' · ' : '') . e($t['name']) ?> · Bidding Desk</title>
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?>};</script>
<script src="<?= e(url('assets/app.js')) ?>"></script>
<style>
  body { padding-bottom: 120px; }
  body.light { --bg: #f4f6f9; --panel: #fff; --panel2: #eef1f5; --line: #d8dee6; --text: #10161f; --muted: #5b6776; }
  .desk { max-width: 520px; margin: 0 auto; padding: 14px; }
  .dhead { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
  .purse { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-bottom: 12px; }
  .purse div { background: var(--panel); border: 1px solid var(--line); border-radius: 10px; padding: 10px; text-align: center; }
  .purse b { display: block; font-size: 1.05rem; } .purse span { font-size: .75rem; color: var(--muted); }
  .pcard { text-align: center; }
  .pcard .stage-photo { margin: 0 auto 10px; width: 130px; height: 130px; }
  .bidbar { position: fixed; left: 0; right: 0; bottom: 0; padding: 14px; background: var(--panel); border-top: 1px solid var(--line); }
  .bidbar .btn { width: 100%; max-width: 520px; display: flex; margin: 0 auto; padding: 20px; font-size: 1.35rem; }
  .status { text-align: center; font-weight: 700; padding: 10px; border-radius: 10px; margin-top: 10px; }
  .status.lead { background: rgba(47,191,113,.15); color: var(--ok); }
  .status.out { background: rgba(239,83,80,.12); color: var(--bad); }
  .tabs2 { display: flex; gap: 6px; margin: 14px 0 8px; } .tabs2 button { flex: 1; }
</style>
</head>
<body>
<div class="desk">
<?php if (!$team): ?>
  <div class="card" style="margin-top:30px">
    <div style="text-align:center;font-size:40px"><?= sport($t['sport'])['icon'] ?></div>
    <h2 style="text-align:center"><?= e($t['name']) ?></h2>
    <p class="muted" style="text-align:center">Team owner bidding desk</p>
    <?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
    <?php if (!$teams): ?><p class="muted">No teams have been added yet.</p><?php else: ?>
    <form method="post"><?= csrf_field() ?>
      <div class="field"><label>Your team</label><select name="team_id" required><option value="">Choose team</option>
        <?php foreach ($teams as $tm): ?><option value="<?= (int)$tm['id'] ?>" <?= (int)($_POST['team_id'] ?? 0) === (int)$tm['id'] ? 'selected' : '' ?>><?= e($tm['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>6-digit team PIN</label><input type="tel" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" required class="pin" style="text-align:center;font-size:1.6rem" autocomplete="one-time-code"></div>
      <button class="btn btn-lg" style="width:100%">Enter bidding desk</button>
    </form>
    <p class="muted small" style="text-align:center">Your PIN was sent by the organiser. Don't share it.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="dhead">
    <div class="row" style="flex-wrap:nowrap">
      <?php if ($team['logo']): ?><img class="avatar avatar-sq" src="<?= e(url($team['logo'])) ?>" alt=""><?php else: ?><span class="avatar avatar-sq" style="background:<?= e($team['color']) ?>;color:#000"><?= e($team['short_name']) ?></span><?php endif; ?>
      <div><b><?= e($team['name']) ?></b><div class="muted small"><?= e($t['name']) ?></div></div>
    </div>
    <div class="row">
      <button class="btn btn-sm btn-ghost" id="themeBtn" title="Light / dark">☀️</button>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="logout"><button class="btn btn-sm btn-ghost">Exit</button></form>
    </div>
  </div>
  <div class="purse"><div><b id="rem">-</b><span>Purse left</span></div><div><b id="maxb">-</b><span>Max bid</span></div><div><b id="cnt">-</b><span>Players</span></div></div>
  <div class="tabs2"><button class="btn btn-sm" data-tab="live">Live</button><button class="btn btn-sm btn-ghost" data-tab="squad">My squad</button><button class="btn btn-sm btn-ghost" data-tab="teams">All teams</button></div>
  <div id="tab-live"><div class="card pcard" id="pcard">Loading…</div></div>
  <div id="tab-squad" hidden><div class="card" id="squad"></div></div>
  <div id="tab-teams" hidden><div class="card" id="allteams"></div></div>
  <div class="bidbar"><button class="btn btn-ok" id="bidBtn" disabled>Waiting…</button></div>

<script>
  const KEY = <?= json_encode($key) ?>, ME = <?= (int)$team['id'] ?>;
  let S = null, sending = false;
  if (localStorage.deskLight === '1') document.body.classList.add('light');
  $('#themeBtn').onclick = () => { document.body.classList.toggle('light'); localStorage.deskLight = document.body.classList.contains('light') ? '1' : '0'; };
  $$('[data-tab]').forEach(b => b.onclick = () => {
    $$('[data-tab]').forEach(x => x.classList.toggle('btn-ghost', x !== b));
    ['live', 'squad', 'teams'].forEach(k => $('#tab-' + k).hidden = k !== b.dataset.tab);
  });

  function render(s) {
    S = s;
    const me = s.teams.find(t => t.id === ME);
    if (!me) { location.reload(); return; }
    $('#rem').textContent = money(me.remaining);
    $('#maxb').textContent = money(me.max_bid);
    $('#cnt').textContent = me.count + '/' + s.tournament.max_squad;
    const p = s.player, btn = $('#bidBtn');
    let status = '';
    if (!p || s.bid_status === 'idle') {
      $('#pcard').innerHTML = `<p class="muted" style="padding:30px 0">${s.tournament.status === 'finished' ? 'The auction has finished.' : 'Waiting for the next player…'}</p>`;
    } else {
      const chips = [p.category, p.role, ...p.extra, p.age ? p.age + ' yrs' : '', p.city].filter(Boolean).map(x => `<span class="chip">${esc(x)}</span>`).join('');
      const leadMe = s.leader && s.leader.id === ME;
      if (s.bid_status === 'sold') status = `<div class="status ${leadMe ? 'lead' : 'out'}">${leadMe ? '🎉 You bought this player!' : 'Sold to ' + esc(s.leader?.name || '')}</div>`;
      else if (s.bid_status === 'unsold') status = '<div class="status out">Unsold</div>';
      else if (leadMe) status = '<div class="status lead">✅ You are the highest bidder</div>';
      else if (s.leader) status = `<div class="status out">${esc(s.leader.name)} is leading</div>`;
      $('#pcard').innerHTML = `${avatar(p.photo, p.name, 'stage-photo')}<h2 style="margin:0">${esc(p.name)}</h2><div style="margin:6px 0">${chips}</div>
        <div class="muted small">Base ${money(p.base_price)}</div><div class="stage-bid">${money(s.current_bid)}</div>${status}`;
    }
    // bid button
    const bidding = s.bid_status === 'bidding' && p;
    const leadMe = s.leader && s.leader.id === ME;
    if (!s.tournament.mobile_bidding) { btn.disabled = true; btn.textContent = 'Mobile bidding is paused'; }
    else if (!bidding) { btn.disabled = true; btn.textContent = 'Waiting for next player…'; }
    else if (leadMe) { btn.disabled = true; btn.textContent = 'You are leading'; }
    else if (me.max_bid < s.next_bid) { btn.disabled = true; btn.textContent = me.slots_left <= 0 ? 'Squad full' : 'Not enough purse'; }
    else { btn.disabled = sending; btn.textContent = 'BID ' + money(s.next_bid); btn.dataset.expect = s.next_bid; }

    const sq = (s.me && s.me.squad) || [];
    $('#squad').innerHTML = sq.length ? sq.map(r => `<div class="pool-item">${avatar(r.photo, r.name)}<div class="grow"><b>${esc(r.name)}</b><div class="muted small">${esc(r.role || '')}</div></div><b>${money(r.price)}</b></div>`).join('')
      : '<p class="muted">No players bought yet.</p>';
    $('#allteams').innerHTML = s.teams.map(t => `<div class="pool-item"><span class="chip" style="background:${esc(t.color)};color:#000">${esc(t.short_name)}</span><div class="grow">${esc(t.name)}<div class="muted small">${t.count} players</div></div><b>${money(t.remaining)}</b></div>`).join('');
  }

  $('#bidBtn').onclick = async () => {
    const b = $('#bidBtn');
    if (b.disabled || sending) return;
    sending = true; b.disabled = true; b.textContent = 'Sending…';
    if (navigator.vibrate) navigator.vibrate(40);
    const r = await postJSON('api/bid.php', { k: KEY, expect: b.dataset.expect });
    sending = false;
    if (!r.ok) toast(r.error, true); else toast(r.message);
    poll.refresh();
  };
  const poll = pollState(APP.base + '/api/state.php?k=' + KEY, render, 800);
</script>
<?php endif; ?>
</div>
</body>
</html>
