<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
page_header('Live player auctions for your tournament');
?>
<section class="hero">
  <span class="badge badge-live">🏏 Cricket · more sports coming</span>
  <h1>Run your player auction live,<br>without Excel or disputes</h1>
  <p>Create your tournament, add teams and players, then run the auction from one control room. Budgets are checked on every bid, the big screen updates instantly, and team owners can bid from their phones.</p>
  <div class="row" style="justify-content:center">
    <a class="btn btn-lg" href="<?= e(url('register.php')) ?>">Create your auction</a>
    <a class="btn btn-lg btn-ghost" href="<?= e(url('login.php')) ?>">Log in</a>
  </div>
</section>
<section class="grid g3">
  <?php foreach ([
    ['🧮', 'Automatic purse checks', 'Every bid is checked against the team\'s remaining budget and squad size. No team can overspend.'],
    ['📱', 'Bid from a phone', 'Each team gets a private 6-digit PIN and bids from its own phone. No app to install.'],
    ['📽️', 'Projector screen', 'A full-screen view for the venue TV or LED wall that updates the moment a bid lands.'],
    ['🎥', 'Live-stream overlay', 'A transparent overlay you add to OBS or vMix for YouTube and Facebook streams.'],
    ['📋', 'Player self-registration', 'Share one link. Players fill their details and photo, you approve them into the pool.'],
    ['📊', 'Excel import & export', 'Import hundreds of players from a spreadsheet and download final squads after the auction.'],
  ] as [$ic, $h, $p]): ?>
    <div class="feature"><div class="ic"><?= $ic ?></div><h3><?= e($h) ?></h3><p class="muted"><?= e($p) ?></p></div>
  <?php endforeach; ?>
</section>
<?php page_footer();
