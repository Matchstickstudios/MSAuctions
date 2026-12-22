<?php
/** Public player self-registration form. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/player_fields.php';
$key = (string)($_GET['k'] ?? '');
$t = tournament_by_key($key);
if (!$t) { http_response_code(404); exit('Registration link not found.'); }
$sport = sport($t['sport']);
$err = '';
$done = false;
$in = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $t['reg_open']) {
    csrf_check();
    $in = $_POST;
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $ref = trim($_POST['payment_ref'] ?? '');
    $last = $_SESSION['reg_last'] ?? 0;
    if (time() - $last < 20) $err = 'Please wait a few seconds before submitting again.';
    elseif ($name === '' || mb_strlen($name) > 120) $err = 'Please enter your full name.';
    elseif (!preg_match('/^\+?\d{10,13}$/', preg_replace('/[\s-]/', '', $phone))) $err = 'Please enter a valid mobile number.';
    elseif ($t['reg_fee'] > 0 && $ref === '') $err = 'Please enter the UPI transaction ID (UTR) of your fee payment.';
    else {
        $dup = db()->prepare('SELECT COUNT(*) FROM players WHERE tournament_id = ? AND phone = ?');
        $dup->execute([$t['id'], $phone]);
        if ($dup->fetchColumn() > 0) $err = 'This mobile number is already registered for this tournament.';
    }
    if (!$err) {
        try {
            $photo = upload_image('photo', 'players');
            db()->prepare('INSERT INTO players (tournament_id, name, role, extra, age, city, phone, photo, base_price, status, source, payment_ref) VALUES (?,?,?,?,?,?,?,?,?, "pending", "self", ?)')
                ->execute([$t['id'], $name, clean_role($sport, $_POST['role'] ?? ''), json_encode(player_extra_from_post($sport)), clean_age($_POST['age'] ?? ''),
                    mb_substr(trim($_POST['city'] ?? ''), 0, 100) ?: null, $phone, $photo, $t['base_price'], mb_substr($ref, 0, 100) ?: null]);
            $_SESSION['reg_last'] = time();
            $done = true;
        } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register · <?= e($t['name']) ?></title>
<?php head_assets(); ?>
<script>window.APP = {base: <?= json_encode(BASE_URL) ?>};</script>
<script src="<?= e(asset('app.js')) ?>" defer></script>
</head>
<body class="enter">
<main class="wrap" style="max-width:560px">
  <div class="card" style="text-align:center">
    <div><img class="reg-logo" src="<?= e(asset('logo.svg')) ?>" alt=""></div>
    <?php if ($t['logo']): ?><img src="<?= e(url($t['logo'])) ?>" alt="" style="height:70px;border-radius:12px"><?php else: ?><div style="font-size:44px"><?= $sport['icon'] ?></div><?php endif; ?>
    <h1 style="font-size:1.5rem;margin-top:10px"><?= e($t['name']) ?></h1>
    <p class="muted">Player registration<?= $t['auction_date'] ? ' · Auction on ' . e(date('d M Y', strtotime($t['auction_date']))) : '' ?><?= $t['venue'] ? ' · ' . e($t['venue']) : '' ?></p>
  </div>

  <?php if ($done): ?>
    <div class="card" style="text-align:center"><div style="font-size:48px">✅</div><h2>You're registered!</h2>
      <p class="muted">The organiser will review your details and add you to the auction pool.</p></div>
  <?php elseif (!$t['reg_open']): ?>
    <div class="card" style="text-align:center"><h2>Registration is closed</h2><p class="muted">Please contact the organiser.</p></div>
  <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="card">
      <?= csrf_field() ?>
      <?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
      <div class="field"><label>Full name *</label><input type="text" name="name" value="<?= e($in['name'] ?? '') ?>" required maxlength="120"></div>
      <?php render_player_fields($sport, ['role' => $in['role'] ?? '', 'age' => $in['age'] ?? '', 'city' => $in['city'] ?? '', 'phone' => $in['phone'] ?? '',
          'extra' => json_encode(array_combine(array_keys($sport['fields']), array_map(fn($k) => $in['x_' . $k] ?? '', array_keys($sport['fields']))) ?: [])]); ?>
      <div class="field"><label>Your photo</label><input type="file" name="photo" accept="image/*"><div class="hint">A clear face photo. Max 3 MB.</div></div>
      <?php if ($t['reg_fee'] > 0): ?>
        <fieldset><legend>Registration fee: <?= money($t['reg_fee']) ?></legend>
          <?php if ($t['reg_upi']): ?><p>Pay to UPI ID: <b><?= e($t['reg_upi']) ?></b></p><?php endif; ?>
          <div class="field"><label>UPI transaction ID (UTR) *</label><input type="text" name="payment_ref" value="<?= e($in['payment_ref'] ?? '') ?>" maxlength="100"></div>
        </fieldset>
      <?php endif; ?>
      <button class="btn btn-lg" style="width:100%">Submit registration</button>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
