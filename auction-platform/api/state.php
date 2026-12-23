<?php
/**
 * Live auction state, polled every second by the control room, projector, overlay and team desks.
 * GET ?k=<public key>&v=<last version seen>. Returns {same:true} when nothing changed.
 */
require __DIR__ . '/../includes/bootstrap.php';
$pdo = db();
$key = (string)($_GET['k'] ?? '');
$v = (int)($_GET['v'] ?? 0);

$st = $pdo->prepare('SELECT id, state_version FROM tournaments WHERE public_key = ?');
$st->execute([$key]);
$row = $st->fetch();
if (!$row) json_out(['error' => 'not found'], 404);

$teamId = (int)($_SESSION['desk'][$row['id']] ?? 0);
// The team desk also shows "my squad", which changes with the same version counter.
if ($v && $v === (int)$row['state_version']) json_out(['v' => $v, 'same' => true]);

$t = tournament_by_key($key);
session_write_close();
$state = auction_state($pdo, $t);

if ($teamId) {
    $st = $pdo->prepare('SELECT p.id, p.name, p.role, p.photo, p.sold_price, p.is_icon FROM players p WHERE p.team_id = ? AND p.status = "sold" ORDER BY p.sold_at');
    $st->execute([$teamId]);
    $state['me'] = [
        'team_id' => $teamId,
        'squad' => array_map(fn($r) => ['name' => $r['name'], 'role' => $r['role'], 'photo' => img_url($r['photo']), 'price' => (int)$r['sold_price'], 'icon' => (bool)$r['is_icon']], $st->fetchAll()),
    ];
}
json_out($state);
