<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$k = $t['public_key'];
$fee = (int)$t['reg_fee'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $open = ($_POST['reg'] ?? '') === 'open' ? 1 : 0;
    try {
        if ($open && $fee > 0) {
            if (gateway_ready()) fee_qr($t); // make the QR now, so a problem shows here and not to players
            elseif (!$t['reg_upi']) throw new RuntimeException('Add the UPI ID that should receive the fee in Settings first.');
        }
        db()->prepare('UPDATE tournaments SET reg_open = ? WHERE id = ?')->execute([$open, $t['id']]);
        flash('ok', $open ? 'Registration is open. Share the link with your players.' : 'Registration is closed.');
    } catch (PaymentServiceError $ex) { flash('err', 'Razorpay could not create the QR code: ' . $ex->getMessage()); }
    catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
    redirect('links.php?t=' . (int)$t['id']);
}
$reg = abs_url('register_player.php?k=' . $k);
$invite = sport($t['sport'])['icon'] . ' *' . $t['name'] . "* player registration is open!\n\nFill in your details, add your photo" . ($fee > 0 ? ' and pay the ' . money($fee) . ' fee' : '') . " here:\n" . $reg;
$links = [
    ['📽️', 'Projector / big screen', 'projector.php?k=' . $k, 'Open on the laptop connected to the venue TV or LED wall. Click once to enable sound, then press F for full screen.'],
    ['🎥', 'Live-stream overlay (OBS / vMix)', 'overlay.php?k=' . $k, 'In OBS: Sources → + → Browser, paste this URL, width 1920, height 1080. The background is transparent. Add &ticker=0 to hide the team purse ticker.'],
    ['📱', 'Team owner bidding desk', 'bid/?k=' . $k, 'Send this link to team owners with their PIN (see the Teams page). Mobile bidding is currently ' . ($t['mobile_bidding'] ? 'ON' : 'OFF') . '.'],
];
page_header('Screens & Links', $t, 'links');
?>
<div class="card" style="margin-bottom:18px">
  <div class="row between"><h2 style="margin:0">Player registration link</h2><span class="badge badge-<?= $t['reg_open'] ? 'live' : 'finished' ?>"><?= $t['reg_open'] ? 'Open' : 'Closed' ?></span></div>
  <p class="muted">Share this in your WhatsApp group. Players add their details and photo<?= $fee > 0 ? ', pay ' . money($fee) . ' by QR code and send their Payment ID' . (gateway_ready() ? '' : ' and screenshot') : '' ?>.</p>
  <div class="copy-row"><input type="text" readonly value="<?= e($reg) ?>" id="reg"><button class="btn btn-sm btn-ghost" data-copy="#reg">Copy</button><a class="btn btn-sm btn-ghost" href="<?= e($reg) ?>" target="_blank">Open</a></div>
  <div class="row">
    <?php if ($t['reg_open']): ?><a class="btn btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($invite) ?>">Share on WhatsApp</a><?php endif; ?>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="reg" value="<?= $t['reg_open'] ? 'close' : 'open' ?>"><button class="btn <?= $t['reg_open'] ? 'btn-ghost' : '' ?>"><?= $t['reg_open'] ? 'Close registration' : 'Open registration' ?></button></form>
    <a class="btn btn-ghost" href="<?= e(url('tournament_edit.php?t=' . (int)$t['id'])) ?>"><?= $fee > 0 ? 'Change fee' : 'Set a fee' ?></a>
  </div>
  <?php if ($fee === 0): ?><p class="hint">No fee is set, so sign-ups wait in Players → Waiting approval.</p>
  <?php elseif (gateway_ready()): ?><p class="hint">Payments are checked with Razorpay. Paid players join the player list automatically.</p>
  <?php else: ?><p class="hint">Payments go to <?= e($t['reg_upi'] ?: 'your UPI ID (not set yet)') ?> with no commission. They cannot be checked automatically: approve each one in Players → Waiting approval, or upload your bank statement there to check them all.</p><?php endif; ?>
</div>
<div class="grid g2">
<?php foreach ($links as $i => [$ic, $title, $path, $help]): $full = abs_url($path); ?>
  <div class="card">
    <h2><?= $ic ?> <?= e($title) ?></h2>
    <div class="copy-row"><input type="text" readonly value="<?= e($full) ?>" id="l<?= $i ?>"><button class="btn btn-sm" data-copy="#l<?= $i ?>">Copy</button><a class="btn btn-sm btn-ghost" href="<?= e($full) ?>" target="_blank">Open</a></div>
    <p class="muted small"><?= e($help) ?></p>
    <?php if ($i >= 2): ?><a class="btn btn-sm btn-wa" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode($title . ' - ' . $t['name'] . "\n" . $full) ?>">Share on WhatsApp</a><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<p class="muted small">These links are private to your tournament but anyone who has them can view the screens. The bidding desk also needs each team's PIN.</p>
<?php page_footer();
