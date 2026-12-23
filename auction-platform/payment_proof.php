<?php
/** Shows a player's payment screenshot to the organiser only. */
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$st = db()->prepare('SELECT pay_proof FROM players WHERE id = ? AND tournament_id = ?');
$st->execute([(int)($_GET['id'] ?? 0), $t['id']]);
$rel = (string)$st->fetchColumn();
$file = UPLOAD_DIR . '/payments/' . basename($rel);
if ($rel === '' || !is_file($file)) stop_page(404, 'Clean bowled', 'Screenshot not found', 'This player has no payment screenshot, or it was removed.', ['Back to Players' => url('players.php?t=' . (int)$t['id'])]);
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=600');
readfile($file);
