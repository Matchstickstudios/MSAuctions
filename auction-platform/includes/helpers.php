<?php
function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function url(string $path = ''): string { return BASE_URL . '/' . ltrim($path, '/'); }

/** Absolute URL, used for links shared with teams / players. */
function abs_url(string $path = ''): string {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

/** URL of a file in assets/ that changes when the file does, so browsers never show an old design. */
function asset(string $file): string { return url('assets/' . $file) . '?v=' . (int)@filemtime(__DIR__ . '/../assets/' . $file); }

function redirect(string $path): void { header('Location: ' . url($path)); exit; }

function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $sent = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        stop_page(419, 'Bad light', 'This page was open too long', 'For your safety it has to be loaded again. What you typed last was not saved.', ['Load the page again' => here()]);
    }
}

// ---------- Flash messages ----------
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- Auth ----------
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT id, name, email, phone FROM users WHERE id = ?');
            $st->execute([$_SESSION['uid']]);
            $u = $st->fetch() ?: null;
        }
    }
    return $u;
}
function require_login(): array {
    $u = current_user();
    if (!$u) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') $_SESSION['after_login'] = here(); // back to this page after logging in
        flash('err', 'Please log in to open this page.'); redirect('login.php');
    }
    return $u;
}

/** New organiser accounts: allowed for the first one, then only when config.php says so. */
function signup_open(): bool {
    try { return (defined('OPEN_SIGNUP') && OPEN_SIGNUP) || !db()->query('SELECT 1 FROM users LIMIT 1')->fetchColumn(); }
    catch (PDOException $ex) { return true; } // not installed yet
}

/** Load a tournament owned by the logged-in organiser, or stop with 404. */
function own_tournament($id): array {
    $u = require_login();
    $st = db()->prepare('SELECT * FROM tournaments WHERE id = ? AND user_id = ?');
    $st->execute([(int)$id, $u['id']]);
    $t = $st->fetch();
    if (!$t) stop_page(404, 'Clean bowled', 'This auction is not here', 'It may have been deleted, or it belongs to another login.', ['Go to My Auctions' => url('dashboard.php')]);
    return $t;
}

function tournament_by_key(string $key): ?array {
    $st = db()->prepare('SELECT * FROM tournaments WHERE public_key = ?');
    $st->execute([$key]);
    return $st->fetch() ?: null;
}

// ---------- Formatting ----------
/** Indian-style amount: ₹ 4.25 Cr, ₹ 50 L, ₹ 25,000 */
function money($n): string {
    $n = (int)$n;
    if ($n >= 10000000) return "₹\u{00A0}" . rtrim(rtrim(number_format($n / 10000000, 2), '0'), '.') . ' Cr';
    if ($n >= 100000)   return "₹\u{00A0}" . rtrim(rtrim(number_format($n / 100000, 2), '0'), '.') . ' L';
    return "₹\u{00A0}" . inr_digits($n);
}
function inr_digits(int $n): string {
    $s = (string)$n;
    if (strlen($s) <= 3) return $s;
    $last3 = substr($s, -3);
    $rest = substr($s, 0, -3);
    $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
    return $rest . ',' . $last3;
}

/** The made-up auction from "Try a sample auction" (sample.php). */
const SAMPLE_NAME = 'Sample Cup (practice)';

function gen_pin(): string { return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT); }
function gen_key(): string { return substr(bin2hex(random_bytes(8)), 0, 16); }

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $s = '';
    foreach ($parts as $p) { if ($p !== '') $s .= mb_strtoupper(mb_substr($p, 0, 1)); if (mb_strlen($s) >= 2) break; }
    return $s ?: '?';
}

function img_url(?string $path): ?string { return $path ? url($path) : null; }

/** A team's logo in front of its name. Nothing when the team has no logo. */
function team_logo(?string $path): string { return $path ? '<img class="tl" src="' . e(img_url($path)) . '" alt="">' : ''; }

// ---------- Uploads ----------
/**
 * Save an uploaded image from $_FILES[$field]. Returns the relative path (e.g. uploads/players/ab12.jpg),
 * null if no file was sent. Throws RuntimeException with a user-friendly message on bad files.
 */
function upload_image(string $field, string $subdir): ?string {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    return save_image_file($_FILES[$field]['tmp_name'], $_FILES[$field]['error'], $_FILES[$field]['size'], $subdir, true);
}

function save_image_file(string $tmp, int $err, int $size, string $subdir, bool $isUpload): string {
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed (code ' . $err . ').');
    if ($size > MAX_UPLOAD_BYTES) throw new RuntimeException('Image is too large (max 3 MB).');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime] ?? null;
    if (!$ext) throw new RuntimeException('Only JPG, PNG, WEBP or GIF images are allowed.');
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    $ok = $isUpload ? move_uploaded_file($tmp, "$dir/$name") : copy($tmp, "$dir/$name");
    if (!$ok) throw new RuntimeException('Could not save the image.');
    return 'uploads/' . $subdir . '/' . $name;
}

function delete_upload(?string $rel): void {
    if ($rel && strpos($rel, 'uploads/') === 0 && strpos($rel, '..') === false) {
        $f = __DIR__ . '/../' . $rel;
        if (is_file($f)) @unlink($f);
    }
}

/** Delete a tournament with everything in it, pictures too. Check first that it belongs to the user. */
function delete_tournament(array $t): void {
    $files = db()->prepare('SELECT photo AS f FROM players WHERE tournament_id = ? UNION ALL SELECT pay_proof FROM players WHERE tournament_id = ? UNION ALL SELECT logo FROM teams WHERE tournament_id = ?');
    $files->execute([$t['id'], $t['id'], $t['id']]);
    foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) delete_upload($f);
    delete_upload($t['logo']);
    db()->prepare('DELETE FROM tournaments WHERE id = ?')->execute([$t['id']]);
}

/** Parse "50,00,000" / "50L" / "1.5Cr" / "25000" into an integer rupee amount. */
function parse_amount($v): int {
    $v = strtolower(trim(str_replace([',', '₹', ' '], '', (string)$v)));
    if ($v === '') return 0;
    if (preg_match('/^([\d.]+)(cr|crore)$/', $v, $m)) return (int)round((float)$m[1] * 10000000);
    if (preg_match('/^([\d.]+)(l|lakh|lac|lakhs)$/', $v, $m)) return (int)round((float)$m[1] * 100000);
    if (preg_match('/^([\d.]+)k$/', $v, $m)) return (int)round((float)$m[1] * 1000);
    return (int)round((float)$v);
}

/** A mobile number without +91 or 0 in front. */
function ten_digits($phone): string {
    return preg_replace('/^(?:0091|91|0)(?=\d{10}$)/', '', preg_replace('/\D/', '', (string)$phone));
}

/** A mobile number from a form: 10 digits, or null when it was left empty. */
function phone_from_post(string $name): ?string {
    $p = ten_digits($_POST[$name] ?? '');
    if ($p === '') return null;
    if (!preg_match('/^[6-9]\d{9}$/', $p)) throw new RuntimeException('Please enter a valid 10-digit mobile number.');
    return $p;
}
