<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$k = $t['public_key'];
$links = [
    ['📽️', 'Projector / big screen', 'projector.php?k=' . $k, 'Open on the laptop connected to the venue TV or LED wall. Click once to enable sound, then press F for full screen.'],
    ['🎥', 'Live-stream overlay (OBS / vMix)', 'overlay.php?k=' . $k, 'In OBS: Sources → + → Browser, paste this URL, width 1920, height 1080. The background is transparent. Add &ticker=0 to hide the team purse ticker.'],
    ['📱', 'Team owner bidding desk', 'bid/?k=' . $k, 'Send this link to team owners with their PIN (see the Teams page). Mobile bidding is currently ' . ($t['mobile_bidding'] ? 'ON' : 'OFF') . '.'],
    ['📋', 'Player self-registration', 'register_player.php?k=' . $k, 'Share in WhatsApp groups. New sign-ups wait in Players → Waiting approval. Registration is currently ' . ($t['reg_open'] ? 'OPEN' : 'CLOSED') . '.'],
];
page_header('Screens & Links', $t, 'links');
?>
<div class="grid g2">
<?php foreach ($links as $i => [$ic, $title, $path, $help]): $full = abs_url($path); ?>
  <div class="card">
    <h2><?= $ic ?> <?= e($title) ?></h2>
    <div class="copy-row"><input type="text" readonly value="<?= e($full) ?>" id="l<?= $i ?>"><button class="btn btn-sm" data-copy="#l<?= $i ?>">Copy</button><a class="btn btn-sm btn-ghost" href="<?= e($full) ?>" target="_blank">Open</a></div>
    <p class="muted small"><?= e($help) ?></p>
    <?php if ($i >= 2): ?><a class="btn btn-sm btn-ghost" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($title . ' - ' . $t['name'] . "\n" . $full) ?>">Share on WhatsApp</a><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<p class="muted small">These links are private to your tournament but anyone who has them can view the screens. The bidding desk also needs each team's PIN.</p>
<?php page_footer();
