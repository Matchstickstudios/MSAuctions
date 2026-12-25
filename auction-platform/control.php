<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$st = db()->prepare('SELECT id, name FROM categories WHERE tournament_id = ? ORDER BY sort_order, id');
$st->execute([$id]);
$cats = $st->fetchAll();
page_header('Live auction', $t, 'control');
?>
<?php if (empty($_SESSION['brand_live'])) { $_SESSION['brand_live'] = 1; if ($t['bid_status'] !== 'bidding') brand_loader(); } ?>
<div class="row between" style="margin-bottom:12px">
  <span class="muted" id="ctlHint">Choose a player. The bidding opens in a popup.</span>
  <div class="row"><label class="check"><input type="checkbox" id="mobileToggle" <?= $t['mobile_bidding'] ? 'checked' : '' ?>> Teams bid from phones</label>
    <a class="btn btn-sm btn-ghost" href="<?= e(url('projector.php?k=' . $t['public_key'])) ?>" target="_blank">📽️ Open big screen</a></div>
</div>

<div class="cr">
  <div>
    <div class="card">
      <div class="row between" id="pickHead"><h2 style="margin:0">Choose a player <span class="muted small" id="poolCount"></span></h2>
        <button class="btn btn-sm btn-ghost" data-act="requeue_unsold" id="reUn" hidden>Bring back unsold</button></div>
      <div id="ready"><p class="muted">Loading…</p></div>
      <div class="row pick-f"><input type="search" id="poolSearch" placeholder="Search player" aria-label="Search player">
        <select id="catFilter" aria-label="Category"><option value="0">All categories</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
      <div class="pool pick" id="pool"></div>
    </div>
  </div>

  <div>
    <div class="card" id="recentCard">
      <h2>Recently sold</h2>
      <div id="recent"></div>
    </div>

    <div class="card" id="finCard">
      <h2>Finish</h2>
      <p class="muted small">When every player is done, finish the auction. You can reopen it later.</p>
      <?php if ($t['status'] === 'finished'): ?><button class="btn btn-ghost" data-act="reopen">Reopen auction</button>
      <?php else: ?><button class="btn btn-ghost" data-act="finish">Finish auction</button><?php endif; ?>
      <a class="btn btn-ghost" href="<?= e(url("results.php?t=$id")) ?>">See results</a>
    </div>
    <details class="card more"><summary>Sound, live stream and shortcuts</summary><div>
      <div class="row"><label class="check"><input type="checkbox" id="soundToggle"> Play sounds here</label>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('overlay.php?k=' . $t['public_key'])) ?>" target="_blank">🎥 Open stream overlay</a>
        <button class="btn btn-ghost btn-sm" data-act="clear" id="clear">Clear the big screen</button></div>
      <p class="muted small" style="margin-bottom:0">Keyboard: <b>N</b> next · <b>R</b> random. In the popup: <b>1</b> to <b>9</b> and <b>0</b> bid for a team · <b>A</b> type an amount · <b>S</b> sold · <b>U</b> unsold · <b>Z</b> undo bid · <b>Esc</b> close</p></div></details>
  </div>
</div>

<dialog class="pop bidbox" id="bidBox" aria-labelledby="bidT" closedby="none" tabindex="-1">
  <div class="bid-h"><span class="badge" id="bidT"></span><span class="small" id="bidLeft"></span><?php watermark(); ?><button type="button" class="x" data-close aria-label="Close">✕</button></div>
  <div class="bid-b"><div class="stage" id="stage"></div>
    <div class="bid-r"><div class="bid-t"><div class="field nextbid" id="nextBar"><label for="customAmt">Next bid</label>
          <div class="nb"><button type="button" data-less aria-label="Lower the next bid">−</button><input type="text" id="customAmt" data-amt autocomplete="off" enterkeyhint="done" aria-describedby="nbHint"><button type="button" data-more aria-label="Raise the next bid">+</button></div>
          <div class="nb-add"><button type="button" class="chip" data-add></button><button type="button" class="chip" data-add></button><button type="button" class="chip" data-add></button></div>
          <div class="hint" id="nbHint">Type any amount, like 7500 or 7.5k. Then click the team.</div></div>
      <div class="team-bids" id="teamBids"></div></div>
      <div class="big-actions"><button class="btn btn-lg btn-ok" data-act="sold">🔨 SOLD</button><button class="btn btn-lg btn-bad" data-act="unsold">UNSOLD</button><button class="btn btn-lg btn-ghost" data-act="undo_bid">↶ Undo bid</button></div></div></div>
</dialog>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const T = <?= $id ?>, KEY = <?= json_encode($t['public_key']) ?>, box = $('#bidBox');
  let S = null, pool = [], lastV = 0;
  const live = () => S?.bid_status === 'bidding', STEPS = <?= json_encode(increment_slabs($t)) ?>;
  const bar = bidBar(n => (STEPS.filter(r => n >= r.from).pop() || STEPS[0]).step, <?= (int)$t['purse'] ?>, () => drawTeams());

  async function act(action, extra = {}) {
    const r = await postJSON('api/action.php', { t: T, action, ...extra });
    if (!r.ok) { toast(r.error, true); return false; }
    if (!['start', 'bid', 'undo_bid', 'sold', 'unsold'].includes(action)) toast(r.message); // the popup itself shows the others
    render(r.state);
    if (['start', 'sold', 'unsold', 'undo_sale', 'requeue_unsold', 'clear'].includes(action)) loadPool();
    if (['finish', 'reopen'].includes(action)) location.reload();
    return true;
  }

  async function loadPool() {
    const r = await fetch(APP.base + '/api/pool.php?t=' + T, { cache: 'no-store' });
    if (r.ok) { pool = (await r.json()).players; renderPool(); }
  }

  function playSounds(s, prev) {
    if (!$('#soundToggle').checked) return;
    Sfx.on();
    if (s.bid_status !== prev.bid_status) {
      if (s.bid_status === 'sold') Sfx.sold();
      else if (s.bid_status === 'unsold') Sfx.unsold();
      else if (s.bid_status === 'bidding') Sfx.next();
    } else if (s.bids.length > prev.bids.length) Sfx.bid();
  }

  /** The one thing to do next, whenever nobody is being bid on. */
  function nextBtns(s) {
    const left = s.counts.available, back = s.counts.unsold;
    return s.tournament.status === 'finished' ? '' : `<div class="big-next">${left ? '<button class="btn btn-lg" data-act="start" data-mode="next">▶ Next player</button><button class="btn btn-lg btn-ghost" data-act="start" data-mode="random">🎲 Random</button>'
      : `${back ? `<button class="btn btn-lg" data-act="requeue_unsold">Bring back ${back} unsold</button>` : ''}<button class="btn btn-lg ${back ? 'btn-ghost' : ''}" data-act="finish">Finish auction</button>`}</div>`;
  }

  function render(s) {
    if (!s || s.v === lastV) return;
    const prev = S;
    if (prev) playSounds(s, prev);
    S = s; lastV = s.v;
    paint(prev);
  }

  const total = s => s.counts.available + s.counts.sold + s.counts.unsold, needs = () => S.tournament.status !== 'finished' && !live() && (S.teams.length < 2 || !total(S));
  function paint(prev) {
    const s = S, p = s.player, bidding = live(), done = ['sold', 'unsold'].includes(s.bid_status), show = p && (bidding || (box.open && done));
    // the page behind the popup
    const left = s.counts.available, finished = s.tournament.status === 'finished', begun = s.counts.sold + s.counts.unsold > 0 || finished, need = needs();
    const none = need || (!left && !s.counts.unsold); // nobody to choose
    $$('#pickHead,.pick-f,#pool').forEach(x => { x.hidden = none; }); $('#ctlHint').textContent = none ? '' : 'Choose a player. The bidding opens in a popup.';
    $('#recentCard').hidden = !begun; $('#finCard').hidden = !begun || (!left && !finished); // at the end, the big button on the left finishes the auction
    $('#reUn').hidden = !s.counts.unsold || !left;
    $('#clear').disabled = !p || bidding;
    $('#ready').innerHTML = need ? setupFirst(s.teams.length, total(s), { teams: 'teams.php?t=' + T, players: 'players.php?t=' + T, link: 'links.php?t=' + T }) : (left && !finished ? '' : `<h3 style="margin:${none ? 0 : 16}px 0 4px">${finished ? 'Auction finished' : 'Every player has had a turn'}</h3>`)
      + `<p class="muted small" style="margin:6px 0 0">${left} available · ${s.counts.sold} sold · ${s.counts.unsold} unsold</p>` + (show ? '' : nextBtns(s));
    $('#mobileToggle').checked = s.tournament.mobile_bidding;
    const hb = $('.t-title .badge');
    if (hb) { hb.className = 'badge badge-' + s.tournament.status; hb.textContent = s.tournament.status.charAt(0).toUpperCase() + s.tournament.status.slice(1); }
    $('#recent').innerHTML = s.recent.length ? s.recent.map(r => `<div class="pool-item">${avatar(r.photo, r.name)}
      <div class="grow"><b>${esc(r.name)}</b><div class="muted small">${teamLogo(r.logo)}${esc(r.team)} · ${money(r.price)}</div></div>
      <button class="btn btn-sm btn-ghost" data-undo-sale="${r.id}" data-name="${esc(r.name)}" data-was="sold">Undo</button></div>`).join('') : '<p class="muted small">No players sold yet.</p>';
    if (pool.length) renderPool();

    // the popup
    if (!show) { if (box.open) box.close(); $('#stage').innerHTML = ''; return; }
    const had = document.activeElement?.dataset?.team, fresh = !prev?.player || prev.player.id !== p.id || prev.bid_status !== s.bid_status;
    const won = s.bid_status === 'sold' && s.leader; box.classList.toggle('done', done); box.classList.toggle('won', !!won);
    if (won) { $('#stage').style.setProperty('--c', won.color); $('#stage').style.setProperty('--ink', inkOn(won.color)); }
    $('#bidT').className = 'badge badge-' + (bidding ? 'live' : s.bid_status); $('#bidT').textContent = bidding ? 'Bidding' : s.bid_status.toUpperCase();
    $('#bidLeft').textContent = `${left - (bidding ? 1 : 0)} more to come`;
    $('#stage').innerHTML = `${won ? '<div class="congrats">🎉 Congratulations!</div>' : ''}<div class="stage-player">${avatar(p.photo, p.name, 'stage-photo')}<div style="flex:1;min-width:0">
        <div class="stage-name">${esc(p.name)}</div><div>${[p.category, p.role, ...p.extra, p.age ? p.age + ' yrs' : '', p.city].filter(Boolean).map(x => `<span class="chip">${esc(x)}</span>`).join('')}</div>
        <div class="muted small" style="margin-top:6px">Base price ${money(p.base_price)}</div>${p.photo && !won ? `<div class="ph-b"><button type="button" class="btn btn-sm btn-ghost" data-edit-photo="${p.id}" data-t="<?= $id ?>" data-name="${esc(p.name)}">✂ Edit photo</button><button type="button" class="btn btn-sm btn-ghost" data-save-photo="${esc(p.name)}">⬇ Download photo</button></div>` : ''}</div></div>
      ${s.bid_status === 'unsold' ? '<div class="stage-bid">Unsold</div><div class="muted">You can bring unsold players back later.</div>' : `<div class="stage-bid">${money(s.current_bid)}</div>
      <div aria-live="polite">${s.leader ? `${bidding ? 'Highest bid' : 'Sold to'}: <b class="tmc ${bidding ? '' : 'bid-result'}" style="--c:${esc(s.leader.color)}">${teamLogo(s.leader.logo)}${esc(s.leader.name)}</b>` : '<span class="muted">No bids yet. Opening at base price.</span>'}</div>`}
      ${bidding ? `${s.bids.length ? `<div class="bid-log" style="margin-top:10px">${s.bids.map(b => `<span class="chip">${teamLogo(b.logo)}${esc(b.team)} ${money(b.amount)}${b.source === 'mobile' ? ' 📱' : ''}</span>`).join('')}</div>` : ''}` : `<div class="bid-done">${nextBtns(s)}<div class="row"><button class="btn btn-ghost" data-close>Choose another player</button><button class="btn btn-ghost" data-undo-sale="${p.id}" data-name="${esc(p.name)}" data-was="${s.bid_status}">Undo ${s.bid_status}</button></div></div>`}`;
    bar.update(s.next_bid, s.current_bid, !!s.leader, Math.max(0, ...s.teams.filter(x => x.id !== s.leader?.id).map(x => x.max_bid)), fresh); drawTeams();
    $$('[data-act="sold"]').forEach(b => b.disabled = !(bidding && s.leader));
    $$('[data-act="unsold"]').forEach(b => b.disabled = !(bidding && !s.leader));
    $$('[data-act="undo_bid"]').forEach(b => b.disabled = !(bidding && s.leader));
    if (!box.open) box.showModal();
    if (!$('dialog.ask') && document.activeElement?.id !== 'customAmt') ((done && $('#stage .big-next .btn')) || (had && $(`[data-team="${+had}"]:not(:disabled)`)) || box).focus({ preventScroll: true }); // the keyboard keeps working after every bid
    if (fresh) $$('.bid-b,.bid-t,.stage', box).forEach(x => { x.scrollTop = 0; });
    if (prev) {
      if (!prev.player || prev.player.id !== p.id) $('.stage-player')?.classList.add('pop-in');
      else if (s.current_bid !== prev.current_bid) $('.stage-bid')?.classList.add('bump');
      if (s.bid_status === 'sold' && prev.bid_status === 'bidding') burst($('.stage-bid'), 34, 240);
      else if (bidding && prev.bid_status === 'bidding' && prev.player?.id === p.id && s.current_bid > prev.current_bid) hit($('.stage-bid'), '+' + money(s.current_bid - prev.current_bid));
    }
  }

  /** The team buttons, with the amount from the Next bid bar. */
  function drawTeams() {
    const s = S, bidding = live(), amt = bar.amount(), low = !!bar.why();
    $('#teamBids').innerHTML = s.teams.length ? s.teams.map((tm, i) => {
      const lead = s.leader && s.leader.id === tm.id, can = bidding && !lead && !low && tm.max_bid >= amt;
      return `<button class="team-btn ${lead ? 'leading' : ''}" style="--c:${esc(tm.color)};--ink:${inkOn(tm.color)}" data-team="${tm.id}" ${can ? '' : 'disabled'}>${i < 10 ? `<kbd aria-hidden="true">${(i + 1) % 10}</kbd>` : ''}<b>${teamLogo(tm.logo)}${esc(tm.name)}</b><span class="go">${lead ? 'Highest bid' : can ? 'Bid ' + money(amt) : low ? 'Check the amount' : tm.slots_left <= 0 ? 'Squad is full' : 'Cannot bid more'}</span><small>${money(tm.remaining)} left · ${tm.count}/${tm.count + tm.slots_left}</small><small>Max bid ${money(tm.max_bid)}</small><span class="hp" style="--p:${Math.max(0, Math.min(100, tm.remaining / (s.tournament.purse || 1) * 100))}%"><i></i></span></button>`;
    }).join('') : '<p class="muted">Add teams first.</p>';
  }

  function renderPool() {
    const q = $('#poolSearch').value.trim().toLowerCase(), cat = +$('#catFilter').value, finished = S?.tournament.status === 'finished';
    const list = pool.filter(p => (!q || p.name.toLowerCase().includes(q)) && (!cat || p.category_id === cat));
    $('#poolCount').textContent = `(${pool.filter(p => p.status === 'available').length} available)`;
    $('#pool').innerHTML = list.length ? list.map(p => `<button type="button" class="pick-p" data-start="${p.id}" ${p.status === 'available' && !finished ? '' : 'disabled'}>${avatar(p.photo, p.name)}<span class="grow"><b>${esc(p.name)}</b>${p.status === 'unsold' ? ' <span class="badge badge-unsold">unsold</span>' : ''}
      <small>${esc([p.category, p.role].filter(Boolean).join(' · '))}</small><small>Base ${money(p.base_price)}</small></span></button>`).join('') : `<p class="muted small">${pool.length ? 'No players match.' : 'No players left.'}</p>`;
  }

  /** Leave the popup. A player who is still being bid on goes back to the list. */
  async function leave() {
    if (live()) {
      const { leader, player: p, current_bid } = S;
      if (leader && (!await sure(`${leader.name} has bid ${money(current_bid)}. If you stop now, all bids for this player are removed and the player goes back to the list.`, 'Stop bidding', { title: `Stop bidding for ${p.name}?`, no: 'Keep bidding', bad: true }) || !live() || S.player.id !== p.id)) return;
      while (live() && S.player.id === p.id && S.leader) if (!await act('undo_bid')) return;
      if (live() && S.player.id === p.id) await act('clear');
      return;
    }
    box.close(); paint(S);
  }

  function bid(id) {
    const c = $('#customAmt'), why = bar.why();
    if (why) { showWhy(c, why); return c.focus(); }
    c.blur(); act('bid', { team_id: id, amount: bar.amount() });
  }

  document.addEventListener('click', async e => {
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    if (b.dataset.close != null) leave();
    else if (b.dataset.team) bid(b.dataset.team);
    else if (b.dataset.start) act('start', { player_id: b.dataset.start });
    else if (b.dataset.undoSale) {
      const id = b.dataset.undoSale, sold = b.dataset.was === 'sold';
      if (await sure(sold ? 'The sale is cancelled, the team gets its money back, and the player returns to the list.' : 'The player returns to the list.', sold ? 'Cancel the sale' : 'Return to the list', { title: `Undo ${b.dataset.name}?`, no: 'Keep it' })) act('undo_sale', { player_id: id });
    } else if (b.dataset.act) {
      const x = { mode: b.dataset.mode || '', category_id: $('#catFilter').value };
      if (b.dataset.act === 'finish' && !await sure('No more bids can be placed, and phone bidding is switched off. You can reopen it later.', 'Finish auction', { title: 'Finish the auction?' })) return;
      act(b.dataset.act, x);
    }
  });
  box.addEventListener('cancel', e => { if (e.target === box) e.preventDefault(); });
  box.addEventListener('close', () => { if (live()) setTimeout(() => paint(S)); }); // some browsers close a popup on a second Escape
  $('#mobileToggle').addEventListener('change', e => act('mobile', { on: e.target.checked ? 1 : 0 }));
  $('#soundToggle').addEventListener('change', e => { if (e.target.checked) { Sfx.on(); Sfx.bid(); } });
  $('#poolSearch').addEventListener('input', renderPool);
  $('#catFilter').addEventListener('change', renderPool);

  document.addEventListener('keydown', e => {
    if ($('dialog.ask') || e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
    if (e.key === 'Escape' && box.open) { e.preventDefault(); return leave(); }
    if (e.target.matches?.('input, select, textarea')) return;
    const k = e.key.toLowerCase(), category_id = $('#catFilter').value;
    if (live() && k === 'a') { e.preventDefault(); return $('#customAmt').focus(); }
    if (live() && /^\d$/.test(k)) { const b = $$('#teamBids [data-team]')[(+k + 9) % 10]; if (b && !b.disabled) { e.preventDefault(); bid(b.dataset.team); } return; }
    const m = { n: ['start', { mode: 'next', category_id }], r: ['start', { mode: 'random', category_id }], s: ['sold'], u: ['unsold'], z: ['undo_bid'] }[k];
    if (!m || (m[0] === 'start') === live() || !S || (!live() && needs())) return; // N and R choose a player; the others belong to the open popup
    e.preventDefault(); act(m[0], m[1] || {});
  });

  loadPool();
  pollState(APP.base + '/api/state.php?k=' + KEY, s => { const before = S ? S.counts.available : null; render(s); if (before !== null && before !== s.counts.available) loadPool(); });
});
</script>
<?php page_footer();
