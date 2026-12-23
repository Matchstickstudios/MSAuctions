<?php
/** Public player self-registration form. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/player_fields.php';
$key = (string)($_GET['k'] ?? '');
$t = tournament_by_key($key);
if (!$t) stop_page(404, 'Clean bowled', 'Link not found', 'This sign-up link is wrong, or the auction was removed. Ask the organiser to send the link again.', ['Try again' => here()]);
$sport = sport($t['sport']);
$fee = (int)$t['reg_fee'];
$err = '';
$in = [];

// Step 2: a player who already filled in the form comes back through a private link (&p=...).
$p = null;
if (!empty($_GET['p'])) {
    $st = db()->prepare('SELECT * FROM players WHERE reg_token = ? AND tournament_id = ?');
    $st->execute([(string)$_GET['p'], $t['id']]);
    $p = $st->fetch() ?: null;
    if (!$p) stop_page(404, 'Clean bowled', 'Registration not found', 'We could not find this registration. Ask the organiser, or fill in the form again.', ['Open the form' => url('register_player.php?k=' . $t['public_key'])]);
}
$self = 'register_player.php?k=' . $t['public_key'];
$payOpen = $p && $p['status'] === 'pending' && in_array($p['pay_status'], ['unpaid', 'rejected'], true); // the player can (still) send payment details
$state = $p ? $p['status'] . '-' . $p['pay_status'] : '';
if ($p && isset($_GET['state'])) { header('Content-Type: text/plain'); header('Cache-Control: no-store'); exit($state); }

// Someone who opens the group link again on the same phone gets a way back to their own page.
$cookie = 'reg_' . (int)$t['id'];
$mine = null;
if (!$p && is_string($_COOKIE[$cookie] ?? null)) {
    $st = db()->prepare('SELECT name, reg_token FROM players WHERE reg_token = ? AND tournament_id = ?');
    $st->execute([$_COOKIE[$cookie], $t['id']]);
    $mine = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $p) {
    csrf_check();
    if ($payOpen) $err = submit_payment($t, $p, (string)($_POST['payment_ref'] ?? '')) ?? '';
    if ($err === '') redirect($self . '&p=' . $p['reg_token']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $t['reg_open']) {
    csrf_check();
    $in = $_POST;
    $name = trim($_POST['name'] ?? '');
    $phone = ten_digits($_POST['phone'] ?? '');
    $role = clean_role($sport, $_POST['role'] ?? '');
    if (time() - ($_SESSION['reg_last'] ?? 0) < 20) $err = 'Please wait a few seconds before submitting again.';
    elseif ($name === '' || mb_strlen($name) > 120) $err = 'Please enter your full name.';
    elseif (!$role) $err = 'Please choose your role.';
    elseif (!preg_match('/^[6-9]\d{9}$/', $phone)) $err = 'Please enter a valid 10-digit mobile number.';
    elseif (phone_taken((int)$t['id'], $phone)) $err = 'This mobile number is already registered for this tournament.';
    elseif (empty($_FILES['photo']['tmp_name']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $err = 'Please add your photo.';
    if (!$err) {
        try {
            $qr = $fee > 0 && gateway_ready() ? fee_qr($t) : null;
            $photo = upload_image('photo', 'players');
            $token = bin2hex(random_bytes(16));
            db()->prepare('INSERT INTO players (tournament_id, name, role, extra, age, city, phone, photo, base_price, status, source, pay_status, reg_token, fee_due, fee_qr_id) VALUES (?,?,?,?,?,?,?,?,?, "pending", "self", ?,?,?,?)')
                ->execute([$t['id'], $name, $role, json_encode(player_extra_from_post($sport)), clean_age($_POST['age'] ?? ''),
                    mb_substr(trim($_POST['city'] ?? ''), 0, 100) ?: null, $phone, $photo, $t['base_price'], $fee > 0 ? 'unpaid' : 'none', $token, $fee, $qr['id'] ?? null]);
            $_SESSION['reg_last'] = time();
            setcookie($cookie, $token, ['expires' => time() + 90 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
            redirect($self . '&p=' . $token);
        } catch (PaymentServiceError $ex) { $err = 'The payment service is not available right now. Please try again in a few minutes.'; }
        catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
}

$qrImage = $payLink = '';
if ($payOpen) {
    if ($p['fee_qr_id']) {
        $st = db()->prepare('SELECT image_url, upi_link FROM fee_qrs WHERE id = ?');
        $st->execute([$p['fee_qr_id']]);
        $row = $st->fetch() ?: ['image_url' => '', 'upi_link' => ''];
        $payLink = (string)$row['upi_link'];
        if (!$payLink) $qrImage = $row['image_url'];
    } elseif ($t['reg_upi']) $payLink = upi_link($t, $p);
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register · <?= e($t['name']) ?></title>
<?php head_assets(); theme_start(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(asset('app.js')) ?>" defer></script>
<script src="<?= e(asset('qr.js')) ?>"></script>
<meta name="referrer" content="no-referrer"><!-- the page address holds the player's private link -->
</head>
<body class="enter">
<?php if (!$p && $_SERVER['REQUEST_METHOD'] === 'GET') brand_loader(); // when the group link is opened ?>
<main class="wrap join">
  <div class="card banner">
    <h1><?= e($t['name']) ?></h1>
    <p style="margin:8px 0 0">Player registration<?= $t['auction_date'] ? ' · Auction on ' . e(date('d M Y', strtotime($t['auction_date']))) : '' ?><?= $t['venue'] ? ' · ' . e($t['venue']) : '' ?></p>
    <?php theme_switch(); ?>
  </div>

  <?php if ($payOpen): ?>
    <?php if ($p['pay_status'] === 'rejected'): ?><div class="alert alert-err" role="alert"><div id="wkt" style="float:right;margin:0 0 4px 10px"></div><b>Your payment was not approved.</b><br><?= e($p['pay_note']) ?><br>If you already paid, <?= $p['fee_qr_id'] ? 'check the Payment ID' : 'add the Payment ID or a screenshot' ?> below and send it again. Do not pay twice. Contact the organiser if you need help.</div><?php endif; ?>
    <div class="card paybox">
      <h2><?= $p['pay_status'] === 'rejected' ? 'Pay ' . money($p['fee_due']) . ' if you have not paid' : 'Pay ' . money($p['fee_due']) . ' to finish' ?></h2>
      <?php if ($p['pay_status'] === 'unpaid'): ?><p class="muted">Thanks, <?= e($p['name']) ?>. Your details are saved. You join the player list after the fee is paid.</p><?php endif; ?>
      <?php if ($payLink): ?>
        <div class="qr" id="qr"></div>
        <a class="btn btn-lg only-phone" href="<?= e($payLink) ?>">Pay with a UPI app</a>
        <script>document.getElementById('qr').innerHTML = qrSvg(<?= json_encode($payLink, JSON_HEX_TAG | JSON_HEX_AMP) ?>);</script>
      <?php elseif ($qrImage): ?>
        <div class="qr"><img src="<?= e($qrImage) ?>" alt="Payment QR code"></div>
        <p class="small only-phone">Paying on this phone? Take a screenshot of the QR code, then open it from the scan screen of your UPI app.</p>
      <?php else: ?><div class="alert alert-err">The organiser has not set up payments yet. Please contact them.</div><?php endif; ?>
      <?php if (!$p['fee_qr_id'] && $t['reg_upi']): ?><p class="small muted">UPI ID: <b><?= e($t['reg_upi']) ?></b></p><?php endif; ?>
    </div>
    <form method="post" enctype="multipart/form-data" class="card">
      <?= csrf_field() ?>
      <?php if ($err): ?><div class="alert alert-err" role="alert"><?= e($err) ?></div><?php endif; ?>
      <?php if (!$p['fee_qr_id']): ?><p style="margin-top:0"><b>After you pay, press Send for approval.</b> The two answers below are optional, but they help the organiser find your payment faster.</p><?php endif; ?>
      <div class="field"><label for="ref"><?= $p['fee_qr_id'] ? 'Payment ID after you pay *' : 'Payment ID (optional)' ?></label>
        <input type="text" id="ref" name="payment_ref" value="<?= e($_POST['payment_ref'] ?? $p['payment_ref'] ?? '') ?>" <?= $p['fee_qr_id'] ? 'required maxlength="40" autocapitalize="off" spellcheck="false"' : 'inputmode="numeric" data-num="12" data-kind="utr"' ?> autocomplete="off">
        <div class="balls" id="jballs" aria-hidden="true"><?= str_repeat('<i></i>', 6) ?><span></span><?= str_repeat('<i></i>', 6) ?></div>
        <div class="hint">The 12-digit UPI transaction ID (UTR) in your payment app, under the payment's details.</div></div>
      <?php if (!$p['fee_qr_id']): ?><div class="field"><label for="proof">Payment screenshot (optional)</label>
        <input type="file" id="proof" name="proof" accept="image/*" data-shrink="2200">
        <div class="hint">It should show the amount, the date and the Payment ID.</div></div><?php endif; ?>
      <button class="btn btn-lg" style="width:100%"><?= $p['fee_qr_id'] ? 'Check payment' : 'Send for approval' ?></button>
      <p class="muted small" style="margin-bottom:0">Keep this page open, or save its address, until you have paid. It is your private link back here.</p>
    </form>
  <?php elseif ($p && $p['status'] === 'archived'): ?><div class="card"><h2>Your registration is on hold</h2><p style="margin-bottom:0">Please contact the organiser. Your details are kept.</p></div>
  <?php elseif ($p): $in_pool = $p['status'] !== 'pending'; ?>
    <div class="card" style="text-align:center"><div id="art"><?php if (!$in_pool): ?><div class="bounce" aria-hidden="true"><img src="<?= e(asset('ball.svg')) ?>" alt=""></div><?php endif; ?></div>
      <h2><?= $in_pool ? "You're in!" : ($p['pay_status'] === 'submitted' ? 'Waiting for approval' : 'Details received') ?></h2>
      <p class="muted"><?= $p['pay_status'] === 'verified' ? 'Your payment is confirmed and you are on the player list.' : ($in_pool ? 'You are on the player list.'
        : ($p['pay_status'] === 'submitted' ? 'Your registration was sent. The organiser will check your payment and then add you to the player list. This page updates by itself, and you can come back to it any time.' : 'The organiser will review your details and add you to the player list.')) ?></p>
      <?php if ($p['payment_ref']): ?><p class="small">Payment ID: <b><?= e($p['payment_ref']) ?></b></p><?php endif; ?></div>
    <?php if (!$in_pool): ?><script>
      setInterval(async () => {
        if (document.hidden) return;
        try { const r = await fetch(location.pathname + location.search + '&state=1', { cache: 'no-store' }); if (r.ok && await r.text() !== <?= json_encode($state) ?>) location.reload(); } catch { /* offline: try again later */ }
      }, 20000);
    </script><?php endif; ?>
  <?php else: if ($mine): ?>
    <div class="alert alert-ok"><?= e($mine['name']) ?> is already registered from this phone. <a href="<?= e($self . '&p=' . $mine['reg_token']) ?>"><b>See your status</b></a></div>
  <?php endif; if (!$t['reg_open']): ?>
    <div class="card" style="text-align:center"><h2>Registration is closed</h2><p class="muted">Please contact the organiser.</p></div>
  <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="card" id="jf">
      <?= csrf_field() ?>
      <?php if ($err): ?><div class="alert alert-err shake" role="alert"><?= e($err) ?></div><?php endif; ?>
      <div class="field"><label>Full name *</label><input type="text" name="name" value="<?= e($in['name'] ?? '') ?>" required maxlength="120"></div>
      <?php render_player_fields($sport, ['role' => $in['role'] ?? '', 'age' => $in['age'] ?? '', 'city' => $in['city'] ?? '', 'phone' => $in['phone'] ?? '',
          'extra' => json_encode(array_combine(array_keys($sport['fields']), array_map(fn($k) => $in['x_' . $k] ?? '', array_keys($sport['fields']))) ?: [])], true); ?>
      <div class="field"><label>Your photo *</label><input type="file" name="photo" accept="image/*" required data-shrink><div class="hint">A clear photo of your face.</div></div>
      <button class="btn btn-lg" style="width:100%"><?= $fee > 0 ? 'Continue to payment: ' . money($fee) : 'Submit registration' ?></button>
    </form>
  <?php endif; endif; ?>
</main>
<script>
// Cricket touches: the same ones as in the standalone app.
document.addEventListener('DOMContentLoaded', () => {
  const now = <?= json_encode($p ? $p['id'] . '-' . $state : '') ?>; let news = false; // play each result's effect once, not on every visit
  if (now) try { news = localStorage.msaSeen !== now; localStorage.msaSeen = now; } catch { /* private window */ }
  const form = $('#jf'), ref = $('#ref');
  if (form) { form.insertAdjacentHTML('afterbegin', OVER); formOver(form); form.addEventListener('submit', () => { $('.over').classList.add('hit'); form.querySelector('button').classList.add('busy'); }); }
  // Sending: the ball is hit first, then the loader covers the wait. Coming back with the Back button removes it.
  let h = 0; document.addEventListener('submit', e => { if (!e.defaultPrevented) h = setTimeout(() => loader(0, 'Sending…'), 450); });
  addEventListener('pageshow', e => { if (e.persisted) { clearTimeout(h); $$('.ld').forEach(x => x.remove()); } });
  if ($('#wkt')) $('#wkt').innerHTML = wicket(news, 118);
  if (ref) {
    const dots = () => { const n = ref.value.replace(/\D/g, '').length; $$('#jballs i').forEach((b, i) => b.classList.toggle('on', i < n)); $('#jballs').classList.toggle('ok', /^\d{12}$/.test(ref.value.replace(/\s/g, ''))); };
    ref.addEventListener('input', dots); dots();
  }
  <?php if ($p && !$payOpen && !in_array($p['status'], ['pending', 'archived'], true)): ?>$('#art').innerHTML = UMPIRE; if (news) sixer(<?= json_encode($p['pay_status'] === 'verified' ? 'Payment approved' : 'You are in') ?>);<?php endif; ?>
});
</script>
<footer class="by" aria-label="Powered by Matchstick Studios"><span>Powered by</span><?php watermark(); ?></footer>
</body>
</html>
