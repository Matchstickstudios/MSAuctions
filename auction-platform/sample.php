<?php
/** Makes, resets or deletes the sample auction: made-up teams, players and sign-ups to try every feature. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/league.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('dashboard.php');
csrf_check();
$pdo = db();
$do = $_POST['do'] ?? '';

$ins = function (string $table, array $row) use ($pdo): int {
    $pdo->prepare("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . rtrim(str_repeat('?,', count($row)), ',') . ')')->execute(array_values($row));
    return (int)$pdo->lastInsertId();
};

if (($_POST['kind'] ?? '') === 'league') { // the IPL-style auction
    if ($do === '') {
        $st = $pdo->prepare('SELECT id FROM tournaments WHERE user_id = ? AND name = ? LIMIT 1');
        $st->execute([$u['id'], LEAGUE_NAME]);
        if (!($id = (int)$st->fetchColumn())) { $id = make_league($pdo, (int)$u['id'], $ins); flash('ok', '13 teams and 195 players are ready. Nobody in it is real.'); }
        redirect("tournament.php?t=$id");
    }
    $t = own_tournament($_POST['t'] ?? 0); $id = (int)$t['id'];
    if ($t['name'] !== LEAGUE_NAME) { flash('err', 'This is not the practice auction. Nothing was changed.'); redirect('dashboard.php'); }
    if ($do === 'play') { try { play_rest($pdo, $id); flash('ok', 'Done. Every squad is in Results.'); } catch (AuctionError $ex) { flash('err', $ex->getMessage()); } }
    if ($do === 'reset') { reset_league($pdo, $id); flash('ok', 'All players are back in the pool.'); }
    if ($do !== 'delete') redirect("tournament.php?t=$id");
    $files = $pdo->prepare('SELECT photo FROM players WHERE tournament_id = ? UNION ALL SELECT logo FROM teams WHERE tournament_id = ?'); $files->execute([$id, $id]);
    foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) delete_upload($f);
    delete_upload($t['logo']);
    $pdo->prepare('DELETE FROM tournaments WHERE id = ?')->execute([$id]);
    flash('ok', 'Practice auction deleted.'); redirect('dashboard.php');
}

if ($do === 'reset' || $do === 'delete') { // only ever an auction that still has the sample's name
    $t = own_tournament($_POST['t'] ?? 0);
    if ($t['name'] !== SAMPLE_NAME) { flash('err', 'This is not the sample auction. Nothing was changed.'); redirect('dashboard.php'); }
    $files = $pdo->prepare('SELECT photo AS f FROM players WHERE tournament_id = ? UNION ALL SELECT pay_proof FROM players WHERE tournament_id = ? UNION ALL SELECT logo FROM teams WHERE tournament_id = ?');
    $files->execute([$t['id'], $t['id'], $t['id']]);
    foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) delete_upload($f);
    delete_upload($t['logo']);
    $pdo->prepare('DELETE FROM tournaments WHERE id = ?')->execute([$t['id']]);
    if ($do === 'delete') { flash('ok', 'Sample deleted.'); redirect('dashboard.php'); }
} else {
    $st = $pdo->prepare('SELECT id FROM tournaments WHERE user_id = ? AND name = ? LIMIT 1');
    $st->execute([$u['id'], SAMPLE_NAME]);
    if ($old = $st->fetchColumn()) redirect('tournament.php?t=' . (int)$old);
}

$pdo->beginTransaction();
// Sign-up is open and free, so nobody can pay by mistake. The payments below are only examples to approve or refuse.
$id = $ins('tournaments', ['user_id' => $u['id'], 'public_key' => gen_key(), 'name' => SAMPLE_NAME, 'sport' => 'cricket', 'venue' => 'Practice Ground', 'purse' => 500000, 'base_price' => 10000, 'min_squad' => 5, 'max_squad' => 7,
    'increments' => json_encode([['from' => 0, 'step' => 5000], ['from' => 50000, 'step' => 10000], ['from' => 200000, 'step' => 25000]]), 'mobile_bidding' => 1, 'reg_open' => 1, 'reg_fee' => 0]);
$teams = $cats = $players = [];
foreach ([['Flame Strikers', 'FLS', '#ff8a3d', 'Owner One'], ['Boundary Kings', 'BDK', '#5bb0ff', 'Owner Two'], ['Spin Wizards', 'SPW', '#c89bff', 'Owner Three'], ['Yorker Tigers', 'YKT', '#ffd23f', 'Owner Four']] as [$n, $s, $c, $o])
    $teams[] = $ins('teams', ['tournament_id' => $id, 'name' => $n, 'short_name' => $s, 'color' => $c, 'owner_name' => $o, 'pin' => gen_pin()]);
foreach ([['Star players', 25000], ['Regular', 10000], ['Youngsters', 5000]] as $i => [$n, $b]) $cats[] = [$ins('categories', ['tournament_id' => $id, 'name' => $n, 'base_price' => $b, 'sort_order' => $i + 1]), $b];
$roles = sport('cricket')['roles'];
$face = fn(int $i) => $i % 5 === 4 ? null : 'assets/sample/face' . ($i % 5 + 1) . '.svg';
$style = fn(int $i) => json_encode(['batting_style' => $i % 3 ? 'Right-hand bat' : 'Left-hand bat', 'bowling_style' => in_array($i % 4, [1, 2], true) ? 'Right-arm medium' : 'None']);
foreach (['Arjun Mehta', 'Kabir Nair', 'Rohan Desai', 'Vikram Shetty', 'Aditya Kulkarni', 'Sameer Khan', 'Farhan Ali', 'Nikhil Verma', 'Meera Joshi', 'Suresh Babu', 'Imran Sheikh', 'Joseph Mathew',
    'Pranav Gowda', 'Deepak Yadav', 'Lokesh Naidu', 'Tarun Bhat', 'Harish Menon', 'Ganesh Pillai', 'Aman Chawla', 'Dev Rathod', 'Ishaan Pawar', 'Kiran Hegde', 'Neel Thomas', 'Yash Solanki'] as $i => $n) {
    [$cat, $base] = $cats[$i < 6 ? 0 : ($i < 18 ? 1 : 2)];
    $players[] = $ins('players', ['tournament_id' => $id, 'category_id' => $cat, 'name' => $n, 'role' => $roles[$i % 4], 'extra' => $style($i), 'age' => $i < 18 ? 20 + $i % 14 : 17 + $i % 3,
        'city' => ['Hosur', 'Bengaluru', 'Krishnagiri', 'Salem'][$i % 4], 'photo' => $face($i), 'base_price' => $base, 'order_no' => $i + 1]);
}
foreach ([['Ravi Practice', 'submitted', null], ['Sunita Practice', 'submitted', null], ['Manoj Practice', 'submitted', null], ['Asha Practice', 'rejected', 'We could not find this payment.'], ['Bala Practice', 'unpaid', null]] as $i => [$n, $pay, $note]) {
    $proof = null;
    if ($pay !== 'unpaid') { try { $src = __DIR__ . '/assets/sample/receipt.png'; $proof = save_image_file($src, UPLOAD_ERR_OK, filesize($src), 'payments', false); } catch (RuntimeException $ex) { /* the sample works without the picture */ } }
    $ins('players', ['tournament_id' => $id, 'name' => $n, 'role' => $roles[$i % 4], 'extra' => $style($i), 'age' => 21 + $i, 'city' => 'Hosur', 'photo' => $face($i), 'base_price' => 10000, 'status' => 'pending', 'source' => 'self',
        'payment_ref' => $pay === 'unpaid' ? null : '00000000100' . ($i + 1), 'pay_status' => $pay, 'reg_token' => bin2hex(random_bytes(16)), 'fee_due' => 200, 'pay_proof' => $proof, 'pay_note' => $note]);
}
$pdo->commit();

// Play the first ten players through the real rules.
foreach ([5, 2, 4, 5, 5, 0, 1, 3, 4, 0] as $i => $bids) {
    auction_action($pdo, $id, 'start', ['player_id' => $players[$i]]);
    for ($b = 0; $b < $bids; $b++) auction_action($pdo, $id, 'bid', ['team_id' => $teams[($i + $b) % 4]]);
    auction_action($pdo, $id, $bids ? 'sold' : 'unsold');
}
auction_action($pdo, $id, 'clear');
flash('ok', 'Sample auction ready. Nothing in it is real.');
redirect("tournament.php?t=$id");
