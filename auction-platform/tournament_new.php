<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/tournament_form.php';
$u = require_login();

$t = tournament_defaults();
$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$t, $err] = tournament_from_post($t);
    if (!$err) {
        db()->prepare('INSERT INTO tournaments (user_id, public_key, name, sport, venue, auction_date, logo, purse, base_price, min_squad, max_squad,
                increments, mobile_bidding, reg_open, reg_fee, reg_upi) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], gen_key(), $t['name'], $t['sport'], $t['venue'] ?: null, $t['auction_date'] ?: null, $t['logo'],
                $t['purse'], $t['base_price'], $t['min_squad'], $t['max_squad'], $t['increments'], $t['mobile_bidding'],
                $t['reg_open'], $t['reg_fee'], $t['reg_upi'] ?: null]);
        $id = (int)db()->lastInsertId();
        flash('ok', 'Auction created! Next, add your teams.');
        redirect('teams.php?t=' . $id);
    }
}
page_header('Create new auction');
?>
<h1>Create new auction</h1>
<p class="muted">Only the name is needed. The rest is filled in with common values, and you can change it later in Settings.</p>
<?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
<?php render_tournament_form($t, 'Create auction →'); ?>
<?php page_footer();
