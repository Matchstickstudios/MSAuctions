<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
if (!signup_open()) { flash('err', 'New organiser accounts are closed on this site.'); redirect('login.php'); }

$err = '';
$in = ['name' => '', 'email' => '', 'phone' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $in = ['name' => trim($_POST['name'] ?? ''), 'email' => strtolower(trim($_POST['email'] ?? '')), 'phone' => ten_digits($_POST['phone'] ?? '')];
    $pw = (string)($_POST['password'] ?? '');
    if ($in['phone'] !== '' && !preg_match('/^[6-9]\d{9}$/', $in['phone'])) $err = 'Please enter a valid 10-digit mobile number.';
    elseif ($in['name'] === '' || mb_strlen($in['name']) > 100) $err = 'Please enter your name.';
    elseif (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) $err = 'Please enter a valid email address.';
    elseif (strlen($pw) < 8) $err = 'Password must be at least 8 characters.';
    else {
        $st = db()->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([$in['email']]);
        if ($st->fetch()) $err = 'An account with this email already exists. Please log in.';
        else {
            db()->prepare('INSERT INTO users (name, email, phone, password_hash) VALUES (?,?,?,?)')
                ->execute([$in['name'], $in['email'], $in['phone'] ?: null, password_hash($pw, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)db()->lastInsertId();
            flash('ok', 'Welcome! Create your first auction to get started.');
            redirect('dashboard.php');
        }
    }
}
page_header('Create account');
?>
<div class="auth-box card">
  <h2>Create your organiser account</h2>
  <?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="field"><label>Your name</label><input type="text" name="name" value="<?= e($in['name']) ?>" required maxlength="100"></div>
    <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($in['email']) ?>" required></div>
    <div class="field"><label>Mobile (optional)</label><div class="tel"><span aria-hidden="true">+91</span><input type="tel" name="phone" aria-label="Mobile" inputmode="numeric" data-num="10" data-kind="mobile" value="<?= e(ten_digits($in['phone'])) ?>"></div></div>
    <div class="field"><label for="pw">Password</label><span class="pw"><input type="password" id="pw" name="password" required minlength="8" autocomplete="new-password"><?= password_eye() ?></span><div class="hint">At least 8 characters.</div></div>
    <button class="btn" style="width:100%">Create account</button>
  </form>
  <p class="muted small">Already have an account? <a href="<?= e(url('login.php')) ?>">Log in</a></p>
</div>
<?php page_footer();
