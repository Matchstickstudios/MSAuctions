<?php
require __DIR__ . '/includes/bootstrap.php';
$t = tournament_by_key((string)($_GET['k'] ?? ''));
if (!$t) stop_page(404, 'Clean bowled', 'There is no auction on this screen', 'The link is wrong, or the auction was deleted. Open the big screen again from the Links page.', ['Home' => url('index.php')]);
$u = current_user();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t['name']) ?> · Live Auction</title>
<?php head_assets(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(asset('app.js')) ?>"></script>
</head>
<body class="proj">
<div class="gate" id="gate">🔊 Click anywhere to start the screen with sound<small>Press F for full screen</small><?php if ($u && (int)$u['id'] === (int)$t['user_id']): ?><a class="btn btn-ghost" href="<?= e(url('control.php?t=' . (int)$t['id'])) ?>">← Back to the auction</a><?php endif; ?></div>
<div class="scr">
  <div class="hdr">
    <div class="tname"><?php if ($t['logo']): ?><img src="<?= e(url($t['logo'])) ?>" alt=""><?php endif; ?><span><?= e($t['name']) ?></span></div>
    <div class="hdr-r"><img class="pbrand" src="<?= e(asset('logo.svg')) ?>" alt=""><span class="live">Live auction</span></div>
  </div>
  <div class="pmain" id="main"></div>
  <div class="pfoot"><div class="ticker" id="ticker"></div><?php watermark(); ?></div>
</div>
<div class="stamp" id="stamp"><div></div></div>
<script>
  let last = null, sound = false, brand = null;
  $('#gate').onclick = e => { if (e.target.closest('a')) { if (opener) { e.preventDefault(); close(); } return; } $('#gate').remove(); Sfx.on(); sound = true; brand = loader(1900); };
  document.addEventListener('keydown', e => { if (e.key.toLowerCase() === 'f') { document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen(); } });

  function photo(p, cls) { return p.photo ? `<img class="${cls}" src="${esc(p.photo)}" alt="">` : `<div class="${cls}">${esc(initials(p.name))}</div>`; }

  function render(s) {
    const p = s.player;
    brand?.now(); // a bid is never hidden behind the loader
    // Entrance animation only when the player changes, not on every bid.
    $('#main').classList.toggle('enter', !last || (last.player?.id ?? null) !== (p?.id ?? null) || (last.bid_status === 'idle') !== (s.bid_status === 'idle'));
    if (!p || s.bid_status === 'idle') {
      $('#main').innerHTML = `<div class="idle"><div style="font-size:10vh">${esc(s.tournament.icon)}</div>
        <h1>${s.tournament.status === 'finished' ? 'Auction complete' : 'Next player coming up…'}</h1>
        <div class="plbl" style="margin-top:2vh">${s.counts.sold} sold · ${s.counts.available} remaining</div>
        <div class="sold-grid">${s.recent.slice(0, 8).map(r => `<div class="sg">${photo(r, 'ph')}<div><b>${esc(r.name)}</b><span>${teamLogo(r.logo)}${esc(r.team)} · ${money(r.price)}</span></div></div>`).join('')}</div></div>`;
    } else {
      const chips = [p.role, ...p.extra, p.age ? p.age + ' yrs' : '', p.city].filter(Boolean).map(x => `<span>${esc(x)}</span>`).join('');
      const L = s.leader;
      $('#main').innerHTML = `<div>${photo(p, 'pphoto')}</div><div>
        <div class="pcat">${esc(p.category || 'Player')}</div>
        <div class="pname">${esc(p.name)}</div>
        <div class="pchips">${chips}<span>Base ${money(p.base_price)}</span></div>
        <div class="pbid"><div><div class="plbl">${L ? 'Current bid' : 'Starting at'}</div><div class="pamt" id="amt">${money(s.current_bid)}</div></div>
          <div class="plead">${L ? `<div class="plbl">Highest bidder</div>${L.logo ? `<img src="${esc(L.logo)}" alt="">` : ''}<div class="tn" style="--c:${esc(L.color)}">${esc(L.name)}</div>` : '<div class="plbl">Waiting for first bid</div>'}</div></div></div>`;
    }
    if (last && p && s.bid_status === 'bidding' && last.player?.id !== p.id) { $('#stamp').className = 'stamp'; brand = loader(1200); brand.gone.then(() => { const m = $('#main'); m.classList.remove('enter'); void m.offsetWidth; m.classList.add('enter'); }); }
    $('#ticker').innerHTML = s.teams.map(tm => `<div class="tk" style="--c:${esc(tm.color)}"><b>${teamLogo(tm.logo)}${esc(tm.short_name)}</b><span>${money(tm.remaining)} · ${tm.count}/${s.tournament.max_squad}</span><span class="hp" style="--p:${Math.max(0, Math.min(100, tm.remaining / (s.tournament.purse || 1) * 100))}%"><i></i></span></div>`).join('');

    // effects
    if (last) {
      if (s.bid_status !== last.bid_status && (s.bid_status === 'sold' || s.bid_status === 'unsold')) {
        const st = $('#stamp');
        st.className = 'stamp on ' + s.bid_status;
        st.firstElementChild.innerHTML = s.bid_status === 'sold' ? `SOLD!<small>${teamLogo(s.leader?.logo)}${esc(s.leader ? s.leader.name : '')} · ${money(s.current_bid)}</small>` : `<div style="all:unset;display:grid;place-items:center;margin-bottom:3vh">${wicket(true, innerHeight * .34)}</div>UNSOLD`;
        if (s.bid_status === 'sold') { flashes(); burst(st.firstElementChild, 60, innerWidth * .42); setTimeout(() => burst(st.firstElementChild, 30, innerWidth * .3), 260); }
        if (sound) s.bid_status === 'sold' ? Sfx.sold() : Sfx.unsold();
        clearTimeout(st._h); st._h = setTimeout(() => (st.className = 'stamp'), 3500);
      } else if (s.bid_status === 'bidding' && last.bid_status === 'bidding' && s.current_bid !== last.current_bid && s.player?.id === last.player?.id) {
        $('#amt')?.classList.add('bump');
        if (s.current_bid > last.current_bid) hit($('.pbid'), '+' + money(s.current_bid - last.current_bid), innerHeight / 380);
        if (sound) Sfx.bid();
      } else if (s.bid_status === 'bidding' && s.player?.id !== last.player?.id && sound) Sfx.next();
    }
    last = s;
  }
  pollState(APP.base + '/api/state.php?k=<?= e($t['public_key']) ?>', render, 800);
</script>
</body>
</html>
