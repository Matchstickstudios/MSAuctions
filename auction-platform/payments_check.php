<?php
/** Compare a bank statement with the players waiting for approval. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/statement.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$st = db()->prepare("SELECT * FROM players WHERE tournament_id = ? AND status = 'pending' AND pay_status = 'submitted' ORDER BY id");
$st->execute([$id]);
$players = $st->fetchAll();
$result = null;
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $f = $_FILES['statement'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Please choose your bank statement.');
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5000000) throw new RuntimeException('This file is too large. Please download fewer days.');
        $rows = statement_rows($f['tmp_name']);
        if (!preg_match('/(?<!\d)\d{12}(?!\d)/', implode("\n", array_map(fn($r) => implode(' ', $r), $rows))))
            throw new RuntimeException('No 12-digit UPI numbers were found in this file, so payments cannot be matched. Try another statement format from your bank.');
        $result = match_statement($rows, $players);
    } catch (RuntimeException $ex) { $err = $ex->getMessage(); }
}
$n = count(array_filter($result ?? [], fn($r) => $r[0] === 'ok'));
$badge = ['ok' => 'sold', 'amount' => 'unsold', 'unsure' => 'unsold', 'missing' => 'finished'];
page_header('Check bank statement', $t, 'players');
?>
<div class="card">
  <div class="row between"><h2 style="margin:0">Check bank statement</h2><a class="btn btn-sm btn-ghost" href="<?= e(url("players.php?t=$id&status=pending")) ?>">Back to waiting approval</a></div>
  <p class="muted">Download your statement as Excel or CSV and add it here. The site looks for each player's Payment ID and the exact fee. The file is not saved.</p>
  <?php if ($err): ?><div class="alert alert-err" role="alert"><?= e($err) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="row"><?= csrf_field() ?>
    <input type="file" name="statement" accept=".csv,.xlsx,.xls,.txt" required style="max-width:340px" aria-label="Bank statement"><button class="btn">Check payments</button></form>
</div>
<?php if ($result !== null): ?>
<div class="card" style="margin-top:18px">
  <h2><?= $n ?> of <?= count($players) ?> payments found</h2>
  <?php if (!$players): ?><p class="muted">No players are waiting for payment approval.</p><?php else: ?>
  <form method="post" action="<?= e(url("players.php?t=$id")) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="approve"><input type="hidden" name="back_status" value="pending">
    <div class="table-wrap"><table><tr><th>Approve</th><th>Player</th><th>Payment ID</th><th>Result</th></tr>
      <?php foreach ($players as $p): [$kind, $msg] = $result[$p['id']]; ?>
        <tr><td><?php if ($kind === 'ok'): ?><input type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>" checked aria-label="Approve <?= e($p['name']) ?>"><?php endif; ?></td>
          <td><b><?= e($p['name']) ?></b></td><td><?= e($p['payment_ref']) ?></td><td><span class="badge badge-<?= $badge[$kind] ?>"><?= e($msg) ?></span></td></tr>
      <?php endforeach; ?></table></div>
    <?php if ($n): ?><button class="btn btn-ok" style="margin-top:14px">Approve ticked players</button><?php endif; ?>
  </form><?php endif; ?>
</div>
<?php endif; page_footer(); ?>
