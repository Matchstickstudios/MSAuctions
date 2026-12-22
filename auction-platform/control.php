<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$st = db()->prepare('SELECT id, name FROM categories WHERE tournament_id = ? ORDER BY sort_order, id');
$st->execute([$id]);
$cats = $st->fetchAll();
page_header('Control Room', $t, 'control');
?>
<div class="row between" style="margin-bottom:12px">
  <div class="row">
    <label class="check"><input type="checkbox" id="mobileToggle" <?= $t['mobile_bidding'] ? 'checked' : '' ?>> Mobile bidding</label>
    <label class="check"><input type="checkbox" id="soundToggle"> Sounds</label>
  </div>
  <div class="row small muted">Shortcuts: <b>N</b> next · <b>R</b> random · <b>S</b> sold · <b>U</b> unsold · <b>Z</b> undo bid
    <a class="btn btn-sm" href="<?= e(url('projector.php?k=' . $t['public_key'])) ?>" target="_blank">📽️ Open projector</a>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('overlay.php?k=' . $t['public_key'])) ?>" target="_blank">🎥 Open stream overlay</a></div>
</div>

<div class="cr">
  <div>
    <div class="card stage" id="stage"><p class="muted">Loading…</p></div>

    <div class="card">
      <div class="row between"><h2 style="margin:0">Bid for a team</h2>
        <div class="row"><label class="small muted" for="customAmt" style="margin:0">Custom amount</label><input type="text" id="customAmt" placeholder="optional, e.g. 2.5L" style="width:150px"></div>
      </div>
      <p class="muted small">Click a team to place the next bid for them. Teams that can't afford it are greyed out.</p>
      <div class="team-bids" id="teamBids"></div>
      <div class="big-actions">
        <button class="btn btn-lg btn-ok" data-act="sold">🔨 SOLD</button>
        <button class="btn btn-lg btn-bad" data-act="unsold">UNSOLD</button>
        <button class="btn btn-lg btn-ghost" data-act="undo_bid">↶ Undo bid</button>
      </div>
    </div>
  </div>

  <div>
    <div class="card">
      <h2>Next player</h2>
      <div class="field"><select id="catFilter"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="row">
        <button class="btn" data-act="start" data-mode="next">▶ Next in order</button>
        <button class="btn btn-info" data-act="start" data-mode="random">🎲 Random pick</button>
        <button class="btn btn-ghost btn-sm" data-act="clear">Clear stage</button>
      </div>
    </div>

    <div class="card">
      <div class="row between"><h2 style="margin:0">Player pool <span class="muted small" id="poolCount"></span></h2>
        <button class="btn btn-sm btn-ghost" data-act="requeue_unsold" title="Put all unsold players back in the pool">Re-auction unsold</button></div>
      <input type="search" id="poolSearch" placeholder="Search player" style="margin:10px 0">
      <div class="pool" id="pool"></div>
    </div>

    <div class="card">
      <h2>Recently sold</h2>
      <div id="recent"></div>
    </div>

    <div class="card">
      <h2>Finish</h2>
      <p class="muted small">When every player is done, finish the auction. You can reopen it later.</p>
      <?php if ($t['status'] === 'finished'): ?><button class="btn btn-ghost" data-act="reopen">Reopen auction</button>
      <?php else: ?><button class="btn btn-ghost" data-act="finish" data-confirm="Finish the auction? Mobile bidding will be switched off.">Finish auction</button><?php endif; ?>
      <a class="btn btn-ghost" href="<?= e(url("results.php?t=$id")) ?>">See results</a>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const T = <?= $id ?>, KEY = <?= json_encode($t['public_key']) ?>;
  let S = null, pool = [], lastV = 0, lastBidCount = -1, lastStatus = '';

  async function act(action, extra = {}) {
    const r = await postJSON('api/action.php', { t: T, action, ...extra });
    if (!r.ok) { toast(r.error, true); return; }
    toast(r.message);
    render(r.state);
    if (['start', 'sold', 'unsold', 'undo_sale', 'requeue_unsold', 'clear'].includes(action)) loadPool();
    if (['finish', 'reopen'].includes(action)) location.reload();
  }

  async function loadPool() {
    const r = await fetch(APP.base + '/api/pool.php?t=' + T, { cache: 'no-store' });
    if (r.ok) { pool = (await r.json()).players; renderPool(); }
  }

  function playSounds(s) {
    if (!$('#soundToggle').checked) return;
    Sfx.on();
    if (s.bid_status !== lastStatus) {
      if (s.bid_status === 'sold') Sfx.sold();
      else if (s.bid_status === 'unsold') Sfx.unsold();
      else if (s.bid_status === 'bidding') Sfx.next();
    } else if (s.bids.length > lastBidCount && lastBidCount >= 0) Sfx.bid();
  }

  function render(s) {
    if (!s || s.v === lastV) return;
    if (S) playSounds(s);
    const prev = S;
    S = s; lastV = s.v; lastBidCount = s.bids.length; lastStatus = s.bid_status;
    const p = s.player;
    const stage = $('#stage');
    if (!p) {
      stage.innerHTML = `<div style="padding:30px 0"><div style="font-size:48px">${esc(s.tournament.icon)}</div><h2>Stage is empty</h2>
        <p class="muted">Pick the next player from the right to start bidding.</p>
        <p class="muted small">${s.counts.available} available · ${s.counts.sold} sold · ${s.counts.unsold} unsold</p></div>`;
    } else {
      const badge = s.bid_status === 'sold' ? '<span class="badge badge-sold">SOLD</span>' : s.bid_status === 'unsold' ? '<span class="badge badge-unsold">UNSOLD</span>' : '<span class="badge badge-live">BIDDING</span>';
      const chips = [p.category, p.role, ...p.extra, p.age ? p.age + ' yrs' : '', p.city].filter(Boolean).map(x => `<span class="chip">${esc(x)}</span>`).join('');
      const history = s.bids.map(b => `<span class="chip">${esc(b.team)} ${money(b.amount)}${b.source === 'mobile' ? ' 📱' : ''}</span>`).join('');
      stage.innerHTML = `<div class="stage-player">${avatar(p.photo, p.name, 'stage-photo')}
        <div style="flex:1;min-width:0">${badge}<div class="stage-name">${esc(p.name)}</div><div>${chips}</div>
          <div class="muted small" style="margin-top:6px">Base price ${money(p.base_price)}</div></div></div>
        <div class="stage-bid">${money(s.current_bid)}</div>
        <div class="leader">${s.leader ? `Highest bid: <b class="tmc" style="--c:${esc(s.leader.color)}">${esc(s.leader.name)}</b>` : '<span class="muted">No bids yet. Opening at base price.</span>'}</div>
        ${s.bid_status === 'bidding' ? `<div class="muted small">Next bid: ${money(s.next_bid)}</div>` : ''}
        <div style="margin-top:10px">${history}</div>`;
    }
    if (p && prev) {
      if (!prev.player || prev.player.id !== p.id) $('.stage-player')?.classList.add('pop-in');
      else if (s.current_bid !== prev.current_bid) { $('.stage-bid')?.classList.add('bump'); if (s.current_bid > prev.current_bid) hit($('.stage-bid'), '+' + money(s.current_bid - prev.current_bid)); }
      if (s.bid_status === 'sold' && prev.bid_status !== 'sold') burst($('.stage-bid'), 34, 240);
    }
    // team buttons
    const bidding = s.bid_status === 'bidding';
    $('#teamBids').innerHTML = s.teams.length ? s.teams.map(tm => {
      const leading = s.leader && s.leader.id === tm.id;
      const can = bidding && !leading && tm.max_bid >= s.next_bid;
      return `<button class="team-btn ${leading ? 'leading' : ''}" style="--c:${esc(tm.color)}" data-team="${tm.id}" ${can ? '' : 'disabled'}>
        <b>${esc(tm.name)}</b><small>${tm.count} players · ${money(tm.remaining)} left</small><br><small>Max bid ${money(tm.max_bid)}</small><span class="hp" style="--p:${Math.max(0, Math.min(100, tm.remaining / (s.tournament.purse || 1) * 100))}%"><i></i></span></button>`;
    }).join('') : '<p class="muted">Add teams first.</p>';
    $$('[data-act="sold"]').forEach(b => b.disabled = !(bidding && s.leader));
    $$('[data-act="unsold"]').forEach(b => b.disabled = !(bidding && !s.leader));
    $$('[data-act="undo_bid"]').forEach(b => b.disabled = !(bidding && s.leader));
    $('#mobileToggle').checked = s.tournament.mobile_bidding;
    const hb = $('.t-title .badge');
    if (hb) { hb.className = 'badge badge-' + s.tournament.status; hb.textContent = s.tournament.status.charAt(0).toUpperCase() + s.tournament.status.slice(1); }

    $('#recent').innerHTML = s.recent.length ? s.recent.map(r => `<div class="pool-item">${avatar(r.photo, r.name)}
      <div class="grow"><b>${esc(r.name)}</b><div class="muted small">${esc(r.team)} · ${money(r.price)}</div></div>
      <button class="btn btn-sm btn-ghost" data-undo-sale="${r.id}" title="Return to pool">Undo</button></div>`).join('') : '<p class="muted small">No players sold yet.</p>';
    if (pool.length) renderPool(); // refresh the "On stage" marker
  }

  function renderPool() {
    const q = $('#poolSearch').value.trim().toLowerCase(), cat = +$('#catFilter').value;
    const list = pool.filter(p => (!q || p.name.toLowerCase().includes(q)) && (!cat || p.category_id === cat));
    $('#poolCount').textContent = `(${pool.filter(p => p.status === 'available').length} available)`;
    const onStage = S && S.player && S.bid_status === 'bidding' ? S.player.id : 0;
    $('#pool').innerHTML = list.length ? list.map(p => `<div class="pool-item">${avatar(p.photo, p.name)}
      <div class="grow"><b>${esc(p.name)}</b> ${p.status === 'unsold' ? '<span class="badge badge-unsold">unsold</span>' : ''}
        <div class="muted small">${esc([p.category, p.role].filter(Boolean).join(' · '))} · ${money(p.base_price)}</div></div>
      ${p.status === 'available' ? `<button class="btn btn-sm ${p.id === onStage ? 'btn-ghost' : ''}" data-start="${p.id}" ${p.id === onStage ? 'disabled' : ''}>${p.id === onStage ? 'On stage' : 'Start'}</button>` : ''}</div>`).join('')
      : '<p class="muted small">No players match.</p>';
  }

  document.addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    if (b.dataset.team) {
      const amount = $('#customAmt').value.trim();
      act('bid', { team_id: b.dataset.team, amount });
      $('#customAmt').value = '';
    } else if (b.dataset.start) act('start', { player_id: b.dataset.start });
    else if (b.dataset.undoSale) { if (confirm('Return this player to the pool? The sale will be cancelled.')) act('undo_sale', { player_id: b.dataset.undoSale }); }
    else if (b.dataset.act) {
      if (b.dataset.confirm && !confirm(b.dataset.confirm)) return;
      act(b.dataset.act, { mode: b.dataset.mode || '', category_id: $('#catFilter').value });
    }
  });
  $('#mobileToggle').addEventListener('change', e => act('mobile', { on: e.target.checked ? 1 : 0 }));
  $('#soundToggle').addEventListener('change', e => { if (e.target.checked) { Sfx.on(); Sfx.bid(); } });
  $('#poolSearch').addEventListener('input', renderPool);
  $('#catFilter').addEventListener('change', renderPool);

  document.addEventListener('keydown', e => {
    if (e.target.matches('input, select, textarea') || e.ctrlKey || e.metaKey || e.altKey) return;
    const k = e.key.toLowerCase();
    const map = { n: ['start', { mode: 'next', category_id: $('#catFilter').value }], r: ['start', { mode: 'random', category_id: $('#catFilter').value }], s: ['sold', {}], u: ['unsold', {}], z: ['undo_bid', {}] };
    if (map[k]) { e.preventDefault(); act(map[k][0], map[k][1]); }
  });

  loadPool();
  pollState(APP.base + '/api/state.php?k=' + KEY, s => { const before = S ? S.counts.available : null; render(s); if (before !== null && before !== s.counts.available) loadPool(); });
});
</script>
<?php page_footer();
