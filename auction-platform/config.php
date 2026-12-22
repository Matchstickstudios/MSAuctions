<?php
// ---- Edit these for your server ----
define('APP_NAME', 'Matchstick Auctions'); // Your brand name, shown everywhere
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'matchstick_auctions');
define('DB_USER', 'root');
define('DB_PASS', '');

// Leave '' if the site is at the domain root, or e.g. '/auction' if it lives in a subfolder.
define('BASE_URL', '');

// The first person to sign up becomes the organiser. After that, new organiser accounts are closed unless this is true.
define('OPEN_SIGNUP', false);

define('UPLOAD_DIR', __DIR__ . '/uploads');
define('MAX_UPLOAD_BYTES', 3 * 1024 * 1024);
// Razorpay keys (Dashboard > Account & Settings > API Keys). With keys, registration payments are checked
// automatically. Leave empty to approve payments yourself. Keep the secret private: never commit it to GitHub.
define('RAZORPAY_KEY_ID', '');
define('RAZORPAY_KEY_SECRET', '');

date_default_timezone_set('Asia/Kolkata');
