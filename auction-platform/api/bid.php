<?php
/** Team-owner bid from the mobile desk. POST: k, expect (amount the owner saw), csrf. */
require __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
$sent = $_POST['csrf'] ?? '';
if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) json_out(['ok' => false, 'error' => 'Session expired. Refresh the page.'], 419);

$t = tournament_by_key((string)($_POST['k'] ?? ''));
if (!$t) json_out(['ok' => false, 'error' => 'Auction not found.'], 404);
$teamId = (int)($_SESSION['desk'][$t['id']] ?? 0);
if (!$teamId) json_out(['ok' => false, 'error' => 'Please enter your team PIN again.'], 401);
session_write_close();

try {
    $msg = auction_action(db(), (int)$t['id'], 'bid', ['expect' => (int)($_POST['expect'] ?? 0)], 'mobile', $teamId);
    json_out(['ok' => true, 'message' => $msg]);
} catch (AuctionError $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()]);
}
