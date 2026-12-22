<?php
/** Shows a player's payment screenshot to the organiser only. */
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$st = db()->prepare('SELECT pay_proof FROM players WHERE id = ? AND tournament_id = ?');
$st->execute([(int)($_GET['id'] ?? 0), $t['id']]);
$rel = (string)$st->fetchColumn();
$file = UPLOAD_DIR . '/payments/' . basename($rel);
if ($rel === '' || !is_file($file)) { http_response_code(404); exit('Screenshot not found.'); }
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=600');
readfile($file);
