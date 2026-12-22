<?php
/** Transparent lower-third for OBS / vMix. Add as a Browser Source, 1920x1080. */
require __DIR__ . '/includes/bootstrap.php';
$t = tournament_by_key((string)($_GET['k'] ?? ''));
if (!$t) { http_response_code(404); exit('Auction not found.'); }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Overlay</title>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(url('assets/app.js')) ?>"></script>
<style>
  html, body { margin: 0; background: transparent; font-family: system-ui, "Segoe UI", Roboto, sans-serif; color: #fff; overflow: hidden; }
  .bar { position: fixed; left: 4vw; right: 4vw; bottom: 5vh; display: flex; align-items: stretch; border-radius: 18px; overflow: hidden;
         box-shadow: 0 10px 40px rgba(0,0,0,.5); transform: translateY(160%); transition: transform .5s cubic-bezier(.2,1,.3,1); }
  .bar.on { transform: none; }
  .ph { width: 150px; background: linear-gradient(160deg, #263453, #0d1424); display: grid; place-items: center; font-size: 48px; font-weight: 900; color: #3b4a6b; }
  .ph img { width: 150px; height: 150px; object-fit: cover; display: block; }
  .info { flex: 1; background: rgba(10,16,30,.92); padding: 18px 28px; min-width: 0; }
  .cat { color: #f5b301; font-weight: 800; letter-spacing: .2em; font-size: 16px; text-transform: uppercase; }
  .nm { font-size: 44px; font-weight: 900; text-transform: uppercase; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .sub { color: #b8c4d9; font-size: 20px; }
  .bid { background: #f5b301; color: #1a1300; padding: 18px 30px; display: flex; flex-direction: column; justify-content: center; min-width: 300px; }
  .bid small { font-size: 16px; font-weight: 700; text-transform: uppercase; letter-spacing: .1em; }
  .bid b { font-size: 50px; line-height: 1.1; }
  .bid .tm { font-size: 22px; font-weight: 800; }
  .bar.sold .bid { background: #2fbf71; } .bar.unsold .bid { background: #ef5350; color: #fff; }
  .ticker { position: fixed; top: 3vh; right: 3vw; display: flex; gap: 8px; }
  .tk { background: rgba(10,16,30,.85); border-top: 4px solid var(--c); padding: 6px 12px; border-radius: 8px; font-size: 16px; }
  .tk b { margin-right: 6px; }
</style>
</head>
<body>
<div class="bar" id="bar"><div class="ph" id="ph"></div><div class="info"><div class="cat" id="cat"></div><div class="nm" id="nm"></div><div class="sub" id="sub"></div></div>
  <div class="bid"><small id="bl"></small><b id="amt"></b><span class="tm" id="tm"></span></div></div>
<div class="ticker" id="ticker"></div>
<script>
  const showTicker = new URLSearchParams(location.search).get('ticker') !== '0';
  pollState(APP.base + '/api/state.php?k=<?= e($t['public_key']) ?>', s => {
    const p = s.player, bar = $('#bar');
    if (!p || s.bid_status === 'idle') { bar.className = 'bar'; }
    else {
      bar.className = 'bar on ' + (s.bid_status === 'sold' ? 'sold' : s.bid_status === 'unsold' ? 'unsold' : '');
      $('#ph').innerHTML = p.photo ? `<img src="${esc(p.photo)}" alt="">` : esc(initials(p.name));
      $('#cat').textContent = p.category || 'On the block';
      $('#nm').textContent = p.name;
      $('#sub').textContent = [p.role, ...p.extra, p.city].filter(Boolean).join(' · ') + ' · Base ' + money(p.base_price);
      $('#bl').textContent = s.bid_status === 'sold' ? 'Sold to' : s.bid_status === 'unsold' ? 'Result' : s.leader ? 'Current bid' : 'Starting at';
      $('#amt').textContent = s.bid_status === 'unsold' ? 'UNSOLD' : money(s.current_bid);
      $('#tm').textContent = s.bid_status === 'unsold' ? '' : (s.leader ? s.leader.name : '');
    }
    $('#ticker').innerHTML = showTicker ? s.teams.map(tm => `<div class="tk" style="--c:${esc(tm.color)}"><b>${esc(tm.short_name)}</b>${money(tm.remaining)}</div>`).join('') : '';
  }, 800);
</script>
</body>
</html>
