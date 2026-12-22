<?php
require __DIR__ . '/includes/bootstrap.php';
$t = tournament_by_key((string)($_GET['k'] ?? ''));
if (!$t) { http_response_code(404); exit('Auction not found.'); }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['name']) ?> · Live Auction</title>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(url('assets/app.js')) ?>"></script>
<style>
  * { box-sizing: border-box; }
  html, body { margin: 0; height: 100%; overflow: hidden; background: radial-gradient(ellipse at top, #1d2a44 0%, #070b14 70%); color: #fff; font-family: system-ui, "Segoe UI", Roboto, sans-serif; }
  .scr { display: grid; grid-template-rows: auto 1fr auto; height: 100vh; padding: 2vh 3vw; gap: 2vh; }
  .hdr { display: flex; justify-content: space-between; align-items: center; }
  .hdr .tname { display: flex; align-items: center; gap: 1vw; font-size: 2.6vh; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; }
  .hdr img { height: 6vh; border-radius: 1vh; }
  .live { background: #e53935; padding: .4vh 1.2vw; border-radius: 99px; font-weight: 800; font-size: 1.8vh; animation: pulse 1.5s infinite; }
  @keyframes pulse { 50% { opacity: .55; } }
  .main { display: grid; grid-template-columns: 38% 1fr; gap: 3vw; align-items: center; min-height: 0; }
  .photo { width: 100%; aspect-ratio: 1; max-height: 62vh; object-fit: contain; border-radius: 3vh; background: linear-gradient(160deg, #263453, #0d1424); border: .4vh solid rgba(245,179,1,.6); display: grid; place-items: center; font-size: 14vh; font-weight: 900; color: #3b4a6b; }
  .cat { color: #f5b301; font-weight: 800; letter-spacing: .2em; text-transform: uppercase; font-size: 2.4vh; }
  .pname { font-size: 8vh; font-weight: 900; line-height: 1; margin: 1vh 0 2vh; text-transform: uppercase; }
  .chips span { display: inline-block; background: rgba(255,255,255,.1); border-radius: 99px; padding: .6vh 1.4vw; margin: 0 .6vw .8vh 0; font-size: 2.2vh; }
  .bidbox { margin-top: 3vh; background: rgba(0,0,0,.35); border: .3vh solid rgba(255,255,255,.12); border-radius: 3vh; padding: 2.5vh 2.5vw; display: flex; justify-content: space-between; align-items: center; gap: 2vw; }
  .lbl { color: #9fb0cc; font-size: 2vh; text-transform: uppercase; letter-spacing: .15em; }
  .amt { font-size: 9vh; font-weight: 900; color: #f5b301; line-height: 1.05; }
  .amt.bump { animation: bump .4s; }
  @keyframes bump { 40% { transform: scale(1.08); color: #fff; } }
  .lead { text-align: right; }
  .lead .tn { font-size: 4vh; font-weight: 900; }
  .lead img { height: 8vh; border-radius: 1vh; }
  .stamp { position: fixed; inset: 0; display: none; place-items: center; z-index: 10; background: rgba(0,0,0,.55); }
  .stamp.on { display: grid; }
  .stamp div { font-size: 22vh; font-weight: 900; border: 1.4vh solid; padding: 0 5vw; border-radius: 4vh; transform: rotate(-8deg); animation: slam .5s cubic-bezier(.2,1.6,.5,1); text-align: center; line-height: 1.1; }
  .stamp small { display: block; font-size: 5vh; }
  .stamp.sold div { color: #2fbf71; } .stamp.unsold div { color: #ef5350; }
  @keyframes slam { from { transform: scale(3) rotate(-8deg); opacity: 0; } }
  .ticker { display: flex; gap: 1vw; overflow: hidden; }
  .tk { flex: 1; min-width: 0; background: rgba(255,255,255,.06); border-top: .6vh solid var(--c); border-radius: 1.2vh; padding: 1vh 1vw; }
  .tk b { display: block; font-size: 2.2vh; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .tk span { font-size: 1.8vh; color: #9fb0cc; }
  .idle { text-align: center; grid-column: 1 / -1; }
  .idle h1 { font-size: 7vh; margin: 0; }
  .sold-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5vw; margin-top: 4vh; text-align: left; }
  .sg { background: rgba(255,255,255,.06); border-radius: 1.5vh; padding: 1.5vh 1vw; display: flex; gap: 1vw; align-items: center; }
  .sg img, .sg .ph { width: 7vh; height: 7vh; border-radius: 50%; object-fit: cover; background: #263453; display: grid; place-items: center; font-weight: 800; flex: none; }
  .sg b { font-size: 2.2vh; display: block; } .sg span { color: #f5b301; font-size: 2vh; }
  .hint { position: fixed; bottom: 1vh; right: 1vw; font-size: 1.4vh; color: #556; }
  .gate { position: fixed; inset: 0; background: rgba(0,0,0,.75); display: grid; place-items: center; z-index: 20; cursor: pointer; font-size: 3vh; text-align: center; }
</style>
</head>
<body>
<div class="gate" id="gate">🔊 Click anywhere to start the screen with sound<br><small style="font-size:2vh;color:#889">Press F for full screen</small></div>
<div class="scr">
  <div class="hdr">
    <div class="tname"><?php if ($t['logo']): ?><img src="<?= e(url($t['logo'])) ?>" alt=""><?php endif; ?><span><?= e($t['name']) ?></span></div>
    <span class="live">● LIVE AUCTION</span>
  </div>
  <div class="main" id="main"></div>
  <div class="ticker" id="ticker"></div>
</div>
<div class="stamp" id="stamp"><div></div></div>
<div class="hint">F = full screen</div>
<script>
  let last = null, sound = false;
  $('#gate').onclick = () => { $('#gate').remove(); Sfx.on(); sound = true; };
  document.addEventListener('keydown', e => { if (e.key.toLowerCase() === 'f') { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); } });

  function photo(p, cls) { return p.photo ? `<img class="${cls}" src="${esc(p.photo)}" alt="">` : `<div class="${cls}">${esc(initials(p.name))}</div>`; }

  function render(s) {
    const p = s.player;
    if (!p || s.bid_status === 'idle') {
      $('#main').innerHTML = `<div class="idle"><div style="font-size:10vh">${esc(s.tournament.icon)}</div>
        <h1>${s.tournament.status === 'finished' ? 'Auction complete' : 'Next player coming up…'}</h1>
        <div class="lbl" style="margin-top:2vh">${s.counts.sold} sold · ${s.counts.available} remaining</div>
        <div class="sold-grid">${s.recent.slice(0, 8).map(r => `<div class="sg">${photo(r, 'ph')}<div><b>${esc(r.name)}</b><span>${esc(r.team)} · ${money(r.price)}</span></div></div>`).join('')}</div></div>`;
    } else {
      const chips = [p.role, ...p.extra, p.age ? p.age + ' yrs' : '', p.city].filter(Boolean).map(x => `<span>${esc(x)}</span>`).join('');
      const L = s.leader;
      $('#main').innerHTML = `<div>${photo(p, 'photo')}</div><div>
        <div class="cat">${esc(p.category || 'Player')}</div>
        <div class="pname">${esc(p.name)}</div>
        <div class="chips">${chips}<span>Base ${money(p.base_price)}</span></div>
        <div class="bidbox"><div><div class="lbl">${L ? 'Current bid' : 'Starting at'}</div><div class="amt" id="amt">${money(s.current_bid)}</div></div>
          <div class="lead">${L ? `<div class="lbl">Highest bidder</div>${L.logo ? `<img src="${esc(L.logo)}" alt="">` : ''}<div class="tn" style="color:${esc(L.color)}">${esc(L.name)}</div>` : '<div class="lbl">Waiting for first bid</div>'}</div></div></div>`;
    }
    $('#ticker').innerHTML = s.teams.map(tm => `<div class="tk" style="--c:${esc(tm.color)}"><b>${esc(tm.short_name)}</b><span>${money(tm.remaining)} · ${tm.count}/${s.tournament.max_squad}</span></div>`).join('');

    // effects
    if (last) {
      if (s.bid_status !== last.bid_status && (s.bid_status === 'sold' || s.bid_status === 'unsold')) {
        const st = $('#stamp');
        st.className = 'stamp on ' + s.bid_status;
        st.firstElementChild.innerHTML = s.bid_status === 'sold' ? `SOLD!<small>${esc(s.leader ? s.leader.name : '')} · ${money(s.current_bid)}</small>` : 'UNSOLD';
        if (sound) s.bid_status === 'sold' ? Sfx.sold() : Sfx.unsold();
        clearTimeout(st._h); st._h = setTimeout(() => (st.className = 'stamp'), 3500);
      } else if (s.bid_status === 'bidding' && last.bid_status === 'bidding' && s.current_bid !== last.current_bid && s.player?.id === last.player?.id) {
        $('#amt')?.classList.add('bump');
        if (sound) Sfx.bid();
      } else if (s.bid_status === 'bidding' && s.player?.id !== last.player?.id && sound) Sfx.next();
    }
    last = s;
  }
  pollState(APP.base + '/api/state.php?k=<?= e($t['public_key']) ?>', render, 800);
</script>
</body>
</html>
