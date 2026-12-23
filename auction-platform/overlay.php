<?php
/** Transparent lower-third for OBS / vMix. Add as a Browser Source, 1920x1080. */
require __DIR__ . '/includes/bootstrap.php';
$t = tournament_by_key((string)($_GET['k'] ?? ''));
if (!$t) stop_page(404, 'Clean bowled', 'There is no auction for this overlay', 'The link is wrong, or the auction was deleted. Copy the overlay link again from the Links page.', ['Home' => url('index.php')]);
?><!DOCTYPE html>
<html lang="en" style="color-scheme:normal"><!-- keeps the background transparent in OBS -->
<head>
<meta charset="utf-8">
<title>Overlay</title>
<?php head_assets(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(asset('app.js')) ?>"></script>
</head>
<body class="ovl">
<div class="bar" id="bar"><div class="ph" id="ph"></div><div class="info"><div class="cat" id="cat"></div><div class="nm" id="nm"></div><div class="sub" id="sub"></div></div>
  <div class="bid"><small id="bl"></small><b id="amt"></b><span class="tm" id="tm"></span></div></div>
<div class="oticker" id="ticker"></div>
<?php watermark(); ?>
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
      $('#tm').innerHTML = s.bid_status === 'unsold' || !s.leader ? '' : teamLogo(s.leader.logo) + esc(s.leader.name);
    }
    $('#ticker').innerHTML = showTicker ? s.teams.map(tm => `<div class="tk2" style="--c:${esc(tm.color)}"><b>${teamLogo(tm.logo)}${esc(tm.short_name)}</b> ${money(tm.remaining)}</div>`).join('') : '';
  }, 800);
</script>
</body>
</html>
