<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/tournament_form.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];

$err = null;
$form = $t;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['do'] ?? '') === 'delete') {
        if (($_POST['confirm_name'] ?? '') !== $t['name']) {
            flash('err', 'Type the tournament name exactly to delete it.');
            redirect("tournament_edit.php?t=$id");
        }
        $files = db()->prepare('SELECT photo AS f FROM players WHERE tournament_id = ? UNION ALL SELECT pay_proof FROM players WHERE tournament_id = ? UNION ALL SELECT logo FROM teams WHERE tournament_id = ?');
        $files->execute([$id, $id, $id]);
        foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) delete_upload($f);
        delete_upload($t['logo']);
        db()->prepare('DELETE FROM tournaments WHERE id = ?')->execute([$id]);
        flash('ok', 'Tournament deleted.');
        redirect('dashboard.php');
    }
    [$form, $err] = tournament_from_post($t);
    if (!$err) {
        db()->prepare('UPDATE tournaments SET name=?, sport=?, venue=?, auction_date=?, logo=?, purse=?, base_price=?, min_squad=?, max_squad=?,
                increments=?, mobile_bidding=?, reg_open=?, reg_fee=?, reg_upi=?, state_version = state_version + 1 WHERE id=?')
            ->execute([$form['name'], $form['sport'], $form['venue'] ?: null, $form['auction_date'] ?: null, $form['logo'], $form['purse'],
                $form['base_price'], $form['min_squad'], $form['max_squad'], $form['increments'], $form['mobile_bidding'],
                $form['reg_open'], $form['reg_fee'], $form['reg_upi'] ?: null, $id]);
        flash('ok', 'Settings saved.');
        redirect("tournament_edit.php?t=$id");
    }
}
page_header('Settings', $t, 'settings');
?>
<?php if ($err): ?><div class="alert alert-err"><?= e($err) ?></div><?php endif; ?>
<?php if ($t['status'] !== 'setup'): ?><div class="alert alert-info">The auction has started. Changing the purse or squad rules now affects every team's remaining budget immediately.</div><?php endif; ?>
<?php render_tournament_form($form, 'Save changes', $err ? 'failed' : 'edit'); ?>

<form method="post" class="card" style="border-color:rgba(239,83,80,.5)">
  <?= csrf_field() ?><input type="hidden" name="do" value="delete">
  <h2>Delete tournament</h2>
  <p class="muted">This permanently deletes the tournament with all its teams, players, photos and bids. It cannot be undone.</p>
  <div class="row"><input type="text" name="confirm_name" placeholder="Type the tournament name to confirm" style="max-width:360px"><button class="btn btn-bad">Delete forever</button></div>
</form>
<?php page_footer();
