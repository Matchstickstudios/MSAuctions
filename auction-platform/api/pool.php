<?php
/** Player pool for the control room (organiser only): available + unsold players. */
require __DIR__ . '/../includes/bootstrap.php';
if (!current_user()) json_out(['error' => 'login'], 401);
$t = own_tournament($_GET['t'] ?? 0);
session_write_close();
$st = db()->prepare('SELECT p.id, p.name, p.role, p.photo, p.base_price, p.status, p.order_no, p.category_id, c.name AS category
    FROM players p LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.tournament_id = ? AND p.status IN ("available","unsold") ORDER BY (p.order_no = 0), p.order_no, p.id');
$st->execute([$t['id']]);
$rows = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'role' => $r['role'], 'photo' => img_url($r['photo']), 'base_price' => (int)$r['base_price'],
    'status' => $r['status'], 'category_id' => $r['category_id'] ? (int)$r['category_id'] : null, 'category' => $r['category'], 'order_no' => (int)$r['order_no']], $st->fetchAll());
json_out(['players' => $rows]);
