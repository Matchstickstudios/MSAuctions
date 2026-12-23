<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');

$err = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $tries = $_SESSION['login_tries'] ?? 0;
    if ($tries >= 5 && time() - ($_SESSION['login_last'] ?? 0) < 60) {
        $err = 'Too many attempts. Please wait a minute and try again.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password_hash'])) {
            session_regenerate_id(true);
            unset($_SESSION['login_tries']);
            $_SESSION['uid'] = (int)$u['id'];
            $to = (string)($_SESSION['after_login'] ?? ''); unset($_SESSION['after_login']);
            if (preg_match('~^/(?![/\\\\])~', $to) && strpos($to, url()) === 0) { header('Location: ' . $to); exit; } // the page that asked for the login, on this site only
            redirect('dashboard.php');
        }
        $_SESSION['login_tries'] = $tries + 1;
        $_SESSION['login_last'] = time();
        $err = 'Wrong email or password.';
    }
}
page_header('Log in');
?>
<div class="auth-box card">
  <h2>Log in</h2>
  <?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <div class="field"><label>Email</label><input type="email" name="email" value="<?= e($email) ?>" required autofocus></div>
    <div class="field"><label for="pw">Password</label><span class="pw"><input type="password" id="pw" name="password" required autocomplete="current-password"><?= password_eye() ?></span></div>
    <button class="btn" style="width:100%">Log in</button>
  </form>
  <?php if (signup_open()): ?><p class="muted small">New organiser? <a href="<?= e(url('register.php')) ?>">Create a free account</a></p><?php endif; ?>
</div>
<?php page_footer();
