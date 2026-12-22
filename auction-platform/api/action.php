<?php
/** Control room actions (organiser only). POST: t, action, + action params, csrf. */
require __DIR__ . '/../includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST only'], 405);
if (!current_user()) json_out(['ok' => false, 'error' => 'Please log in again.'], 401);
$sent = $_POST['csrf'] ?? '';
if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) json_out(['ok' => false, 'error' => 'Session expired. Refresh the page.'], 419);

$t = own_tournament($_POST['t'] ?? 0);
session_write_close();
$params = [
    'player_id' => (int)($_POST['player_id'] ?? 0),
    'category_id' => (int)($_POST['category_id'] ?? 0),
    'mode' => (string)($_POST['mode'] ?? ''),
    'team_id' => (int)($_POST['team_id'] ?? 0),
    'amount' => parse_amount($_POST['amount'] ?? ''),
    'on' => (int)($_POST['on'] ?? 0),
];
try {
    $msg = auction_action(db(), (int)$t['id'], (string)($_POST['action'] ?? ''), $params, 'admin');
    $fresh = tournament_by_key($t['public_key']);
    json_out(['ok' => true, 'message' => $msg, 'state' => auction_state(db(), $fresh)]);
} catch (AuctionError $ex) {
    json_out(['ok' => false, 'error' => $ex->getMessage()]);
}
