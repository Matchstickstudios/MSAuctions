<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/player_fields.php';
require __DIR__ . '/includes/icons.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$pdo = db();
$sport = sport($t['sport']);

function load_player(PDO $pdo, int $tid, $pid): ?array {
    $st = $pdo->prepare('SELECT * FROM players WHERE id = ? AND tournament_id = ?');
    $st->execute([(int)$pid, $tid]);
    return $st->fetch() ?: null;
}
function load_categories(PDO $pdo, int $tid): array {
    $st = $pdo->prepare('SELECT * FROM categories WHERE tournament_id = ? ORDER BY sort_order, id');
    $st->execute([$tid]);
    $out = [];
    foreach ($st->fetchAll() as $c) $out[(int)$c['id']] = $c;
    return $out;
}
$cats = load_categories($pdo, $id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if ($do === 'photo') { // from the photo editor
        $p = load_player($pdo, $id, $_POST['id'] ?? 0);
        if (!$p) json_out(['ok' => false, 'error' => 'This player was deleted in another window.']);
        try { $photo = upload_image('photo', 'players'); } catch (RuntimeException $ex) { json_out(['ok' => false, 'error' => $ex->getMessage()]); }
        if (!$photo) json_out(['ok' => false, 'error' => 'No photo was sent.']);
        $pdo->prepare('UPDATE players SET photo = ? WHERE id = ?')->execute([$photo, $p['id']]);
        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$id]);
        delete_upload($p['photo']);
        json_out(['ok' => true]);
    }
    $back = "players.php?t=$id" . (!empty($_POST['back_status']) ? '&status=' . urlencode($_POST['back_status']) : '');
    try {
        if ($do === 'save') {
            $p = !empty($_POST['id']) ? load_player($pdo, $id, $_POST['id']) : null;
            $name = trim($_POST['name'] ?? '');
            if ($name === '' || mb_strlen($name) > 120) throw new RuntimeException('Please enter the player name.');
            $catId = isset($cats[(int)($_POST['category_id'] ?? 0)]) ? (int)$_POST['category_id'] : null;
            $base = parse_amount($_POST['base_price'] ?? '');
            if ($base <= 0) $base = (int)($catId && $cats[$catId]['base_price'] ? $cats[$catId]['base_price'] : $t['base_price']);
            $phone = phone_from_post('phone');
            $photo = upload_image('photo', 'players');
            $vals = [$catId, $name, clean_role($sport, $_POST['role'] ?? ''), json_encode(player_extra_from_post($sport)), clean_age($_POST['age'] ?? ''),
                trim($_POST['city'] ?? '') ?: null, $phone, $base, (int)($_POST['order_no'] ?? 0)];
            if ($p) {
                if ($photo) delete_upload($p['photo']);
                $pdo->prepare('UPDATE players SET category_id=?, name=?, role=?, extra=?, age=?, city=?, phone=?, base_price=?, order_no=?, photo=? WHERE id=?')
                    ->execute(array_merge($vals, [$photo ?: $p['photo'], $p['id']]));
                flash('ok', 'Player updated.');
                $back .= '#p' . (int)$p['id'];
            } else {
                $pdo->prepare('INSERT INTO players (category_id, name, role, extra, age, city, phone, base_price, order_no, photo, tournament_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute(array_merge($vals, [$photo, $id]));
                flash('ok', "$name added to the pool.");
                if (!empty($_POST['more'])) $back .= '&add=1';
            }
        } elseif ($do === 'approve') {
            $ids = array_map('intval', (array)($_POST['ids'] ?? []));
            if ($ids) flash('ok', approve_players($id, $ids) . ' player(s) approved into the auction pool.');
        } elseif ($do === 'pay_reject' && ($p = load_player($pdo, $id, $_POST['id'] ?? 0))) {
            if (!reject_payment($id, (int)$p['id'], (string)($_POST['note'] ?? ''))) throw new RuntimeException('This payment is no longer waiting for approval.');
            flash('ok', 'Payment marked as not received. ' . $p['name'] . ' can see this on their page. Use the WhatsApp button below to tell them now.');
            $back = "players.php?t=$id&status=unpaid";
        } elseif ($do === 'delete' && ($p = load_player($pdo, $id, $_POST['id'] ?? 0))) {
            $pdo->beginTransaction();
            try { // lock the auction, so no bid or sale can happen in between
                $st = $pdo->prepare('SELECT * FROM tournaments WHERE id = ? FOR UPDATE'); $st->execute([$id]); $now = $st->fetch();
                $p = load_player($pdo, $id, $p['id']);
                if (!$p) throw new RuntimeException('This player was deleted in another window.');
                $onStage = (int)$now['current_player_id'] === (int)$p['id'];
                if ($onStage && $now['bid_status'] === 'bidding') throw new RuntimeException($p['name'] . ' is up for bidding right now. Finish that player first.');
                // The organiser must have seen that this player is in a team, and which one.
                if ($p['status'] === 'sold' && ($_POST['seen'] ?? '') !== $p['team_id'] . ':' . $p['sold_price']) throw new RuntimeException($p['name'] . ' has just changed in another window. Check and try again.');
                if ($onStage) $pdo->prepare('UPDATE tournaments SET bid_status = "idle", current_player_id = NULL, current_team_id = NULL, current_bid = 0 WHERE id = ?')->execute([$id]);
                // A UTR nobody checked can be entered again. A verified payment stays used.
                if ($p['pay_status'] !== 'verified') $pdo->prepare("DELETE FROM payments WHERE player_id = ? AND provider_id LIKE 'upi:%'")->execute([$p['id']]);
                $pdo->prepare('DELETE FROM players WHERE id = ?')->execute([$p['id']]);
                $pdo->commit();
            } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
            delete_upload($p['photo']);
            delete_upload($p['pay_proof']);
            flash('ok', $p['name'] . ' is deleted for good.');
        } elseif ($do === 'archive' && ($p = load_player($pdo, $id, $_POST['id'] ?? 0))) {
            if ($p['status'] === 'sold' || (int)$t['current_player_id'] === (int)$p['id']) throw new RuntimeException('Sold players or the player on stage cannot be archived. Undo the sale or clear the stage in Live auction first.');
            $pdo->prepare("UPDATE players SET archived_from = status, status = 'archived' WHERE id = ? AND status NOT IN ('sold', 'archived')")->execute([$p['id']]);
            flash('ok', $p['name'] . ' is archived. Bring them back from the Archived tab.');
        } elseif ($do === 'unarchive' && ($p = load_player($pdo, $id, $_POST['id'] ?? 0))) {
            $pdo->prepare("UPDATE players SET status = COALESCE(archived_from, 'available'), archived_from = NULL WHERE id = ? AND status = 'archived'")->execute([$p['id']]);
            flash('ok', $p['name'] . ' is back in the list.');
        } elseif ($do === 'cat_save') {
            $name = trim($_POST['cat_name'] ?? '');
            if ($name === '' || mb_strlen($name) > 60) throw new RuntimeException('Please enter a category name.');
            $base = parse_amount($_POST['cat_base'] ?? '') ?: null;
            $pdo->prepare('INSERT INTO categories (tournament_id, name, base_price, sort_order) VALUES (?,?,?,?)')->execute([$id, $name, $base, count($cats) + 1]);
            flash('ok', "Category \"$name\" added.");
        } elseif ($do === 'cat_delete' && isset($cats[(int)($_POST['cat_id'] ?? 0)])) {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([(int)$_POST['cat_id']]);
            flash('ok', 'Category removed. Its players are now uncategorised.');
        }
        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$id]);
    } catch (RuntimeException $ex) {
        if ($do === 'save') { // open the popup again with what was typed
            $_SESSION['kept']['player'] = ['error' => $ex->getMessage(), 'extra' => json_encode(player_extra_from_post($sport))]
                + array_map('strval', array_filter(array_intersect_key($_POST, array_flip(['name', 'category_id', 'role', 'age', 'city', 'phone', 'base_price', 'order_no'])), 'is_scalar'));
            $back .= !empty($_POST['id']) ? '&edit=' . (int)$_POST['id'] : '&add=1';
        } else flash('err', $ex->getMessage());
    }
    redirect($back);
}

// ---- list ----
$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$catFilter = (int)($_GET['cat'] ?? 0);
$where = 'p.tournament_id = ?';
$args = [$id];
if ($status === 'unpaid') $where .= " AND p.status = 'pending' AND p.pay_status IN ('unpaid','rejected')";
elseif ($status === 'pending') $where .= " AND p.status = 'pending' AND p.pay_status NOT IN ('unpaid','rejected')";
elseif (in_array($status, ['available', 'sold', 'unsold', 'archived'], true)) { $where .= ' AND p.status = ?'; $args[] = $status; }
else $where .= " AND p.status NOT IN ('pending', 'archived')";
if ($catFilter) { $where .= ' AND p.category_id = ?'; $args[] = $catFilter; }
if ($q !== '') { $where .= ' AND (p.name LIKE ? OR p.city LIKE ? OR p.phone LIKE ?)'; $like = '%' . $q . '%'; array_push($args, $like, $like, $like); }
$st = $pdo->prepare("SELECT p.*, tm.short_name AS team, tm.name AS team_name, tm.logo AS team_logo FROM players p LEFT JOIN teams tm ON tm.id = p.team_id WHERE $where ORDER BY (p.pay_status <> 'rejected'), (p.order_no = 0), p.order_no, p.id");
$st->execute($args);
$players = $st->fetchAll();

$cnt = $pdo->prepare('SELECT IF(status = "pending" AND pay_status IN ("unpaid", "rejected"), "unpaid", status) AS st, COUNT(*) n FROM players WHERE tournament_id = ? GROUP BY st');
$cnt->execute([$id]);
$counts = array_column($cnt->fetchAll(), 'n', 'st');

$canApprove = in_array($status, ['pending', 'unpaid'], true);
$here = "players.php?t=$id" . ($status !== '' ? '&status=' . urlencode($status) : '');
$edit = isset($_GET['edit']) ? load_player($pdo, $id, $_GET['edit']) : null;
$pop = $edit || isset($_GET['add']);
$kept = $pop ? form_kept('player') : null;

page_header('Players', $t, 'players');
?>
<div class="grid <?= $canApprove ? '' : 'side' ?>">
<div>
  <div class="card">
    <div class="row between">
      <div class="tabs" style="margin:0;flex-wrap:wrap">
        <?php foreach (['' => 'All', 'available' => 'Available', 'sold' => 'Sold', 'unsold' => 'Unsold', 'pending' => 'Waiting approval', 'unpaid' => 'Not paid yet', 'archived' => 'Archived'] as $k => $label):
          $n = $k === '' ? array_sum($counts) - ($counts['pending'] ?? 0) - ($counts['unpaid'] ?? 0) - ($counts['archived'] ?? 0) : ($counts[$k] ?? 0); ?>
          <a class="<?= $status === $k ? 'active' : '' ?>" href="?t=<?= $id ?>&status=<?= e($k) ?>"><?= e($label) ?> (<?= (int)$n ?>)</a>
        <?php endforeach; ?>
      </div>
      <div class="row"><a class="btn btn-sm not-sm" data-pop href="<?= e(url("$here&add=1")) ?>">+ Add player</a>
        <a class="btn btn-sm btn-ghost" href="<?= e(url("players_import.php?t=$id")) ?>">📥 Import from Excel</a></div>
    </div>
    <form class="row" style="margin:14px 0" method="get">
      <input type="hidden" name="t" value="<?= $id ?>"><input type="hidden" name="status" value="<?= e($status) ?>">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, city, phone" style="max-width:260px">
      <select name="cat" style="max-width:200px"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $catFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-ghost">Filter</button>
    </form>

    <?php if ($status === 'archived'): ?><p class="muted small">Archived players keep all their details, but take no part in the auction.</p><?php endif; ?>
    <?php if ($status === 'unpaid'): ?><p class="muted small">These players filled in the form but have not paid, or you marked their payment as not received. If someone paid you in cash, you can approve them here.</p><?php endif; ?>
    <?php if ($status === 'pending' && $t['reg_fee'] > 0 && !gateway_ready()): ?><p class="small"><a href="<?= e(url("payments_check.php?t=$id")) ?>">Check payments with your bank statement</a> to approve many players at once.</p><?php endif; ?>
    <?php if (!$players): ?><p class="muted">No players here yet.</p><?php else: ?>
    <form method="post" id="bulk"><?= csrf_field() ?><input type="hidden" name="do" value="approve"><input type="hidden" name="back_status" value="<?= e($status) ?>"></form>
    <?php if ($canApprove): ?><div class="row" style="margin-bottom:10px"><button form="bulk" class="btn btn-sm btn-ok">Approve selected</button><label class="check small"><input type="checkbox" onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=this.checked)"> Select all</label></div><?php endif; ?>
    <?php if (!$canApprove): ?><div class="row pkbar"><label class="check small"><input type="checkbox" id="pkAll" data-file="<?= e(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $t['name']), '-') ?: 'auction') ?>-players"> Select all</label><b class="small" id="pkN" role="status"></b><button type="button" class="btn btn-sm" id="pkDown">⬇ Download with photos</button><button type="button" class="btn btn-sm btn-ghost" id="pkSheet">📊 Open in Google Sheets</button></div><?php endif; ?>
    <div class="table-wrap"><table class="<?= $canApprove ? 'stack' : 'rows' ?>">
      <tr><?php if ($canApprove): ?><th></th><?php endif; ?><th>#</th><th>Player</th><th>Category</th><th>Base</th><th>Status</th><th></th></tr>
      <?php foreach ($players as $p): $extra = array_diff(json_decode($p['extra'] ?? '', true) ?: [], ['None']); $waiting = $p['pay_status'] === 'submitted' && $p['status'] === 'pending'; $wa = $p['source'] === 'self' && $p['status'] !== 'archived' ? player_whatsapp($t, $p) : ''; ?>
        <tr id="p<?= (int)$p['id'] ?>">
          <?php if ($canApprove): ?><td><input class="pick" type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>" form="bulk"></td><?php endif; ?>
          <td class="muted no-sm"><?= $p['order_no'] ?: '' ?></td>
          <td><div class="row" style="flex-wrap:nowrap">
            <?php if (!$canApprove): $sold = $p['status'] === 'sold'; ?><input type="checkbox" class="pk" aria-label="Select <?= e($p['name']) ?>" data-row="<?= e(json_encode([$p['name'], (int)$p['base_price'], $sold && $p['sold_price'] !== null ? (int)$p['sold_price'] : '', $sold ? (string)$p['team_name'] : ''], JSON_UNESCAPED_UNICODE)) ?>"><?php endif; ?>
            <?php if ($p['photo']): ?><img class="avatar" src="<?= e(url($p['photo'])) ?>" alt=""><?php else: ?><span class="avatar"><?= e(initials($p['name'])) ?></span><?php endif; ?>
            <div><b><?= e($p['name']) ?></b><div class="muted small"><?= e(implode(' · ', array_filter([$p['role'], ...array_values($extra), $p['city'], $p['age'] ? $p['age'] . ' yrs' : null]))) ?></div>
              <?php if ($p['payment_ref']): ?><div class="small">Payment ID: <b><?= e($p['payment_ref']) ?></b><?php if ($p['pay_status'] === 'verified'): ?> <span class="badge badge-sold">Paid <?= money($p['fee_due']) ?></span><?php elseif ($waiting): ?> <span class="badge badge-pending">Check <?= money($p['fee_due']) ?> in your bank</span><?php endif; ?></div><?php elseif ($waiting): ?><div class="small"><span class="badge badge-pending">No Payment ID<?= $p['pay_proof'] ? '' : ' or screenshot' ?>: check your bank for <?= money($p['fee_due']) ?> from this player</span></div><?php endif; ?>
              <?php if ($p['pay_status'] === 'rejected' && $p['status'] === 'pending'): ?><div class="small"><span class="badge badge-unsold">Payment not approved</span> <?= e($p['pay_note']) ?></div><?php endif; ?></div>
            <?php if ($p['pay_proof']): $src = url("payment_proof.php?t=$id&id=" . (int)$p['id']); ?><a class="proof" href="<?= e($src) ?>" target="_blank"><img src="<?= e($src) ?>" alt="Payment screenshot of <?= e($p['name']) ?>" loading="lazy"></a><?php endif; ?></div></td>
          <td<?= isset($cats[(int)$p['category_id']]) ? '' : ' class="no-sm"' ?>><?= e($cats[(int)$p['category_id']]['name'] ?? '-') ?></td>
          <td data-l="Base"><?= money($p['base_price']) ?></td>
          <td><span class="badge badge-<?= e($p['status']) ?>"><?= $p['is_icon'] ? 'icon' : e($p['status']) ?></span><?php if ($p['status'] === 'sold'): ?><div class="small"><?= team_logo($p['team_logo']) . e($p['team']) ?> · <?= sold_text($p) ?></div><?php endif; ?></td>
          <td><div class="actions">
            <?php if ($waiting): ?><button form="bulk" name="ids[]" value="<?= (int)$p['id'] ?>" class="btn btn-sm btn-ok" <?php if (!$p['payment_ref'] && !$p['pay_proof']): ?>data-title="Approve <?= e($p['name']) ?>?" data-confirm="This player sent no Payment ID and no screenshot. Approve only if <?= money($p['fee_due']) ?> is in your bank." data-ok="Approve" <?php endif; ?>onclick="document.querySelectorAll('.pick').forEach(c=>c.checked=false)">Approve</button>
              <details class="reject"><summary class="btn btn-sm btn-ghost">Not received</summary>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="pay_reject"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="back_status" value="<?= e($status) ?>">
                  <label class="small" for="n<?= (int)$p['id'] ?>">Reason the player will see</label><input type="text" id="n<?= (int)$p['id'] ?>" name="note" maxlength="200" required value="We could not find this payment."><div class="whys"><?php foreach (['We could not find this payment.', 'The amount is not correct.', 'The Payment ID and screenshot do not match.', 'The screenshot is not clear.'] as $why): ?><button type="button" class="chip" onclick="this.form.note.value=this.textContent"><?= $why ?></button><?php endforeach; ?></div><button class="btn btn-sm">Mark as not received</button></form></details><?php endif; ?>
            <?php if ($wa): ?><a class="btn btn-sm <?= $p['pay_status'] === 'rejected' ? 'btn-wa' : 'btn-ghost' ?>" target="_blank" rel="noopener" href="<?= e($wa) ?>">Tell on WhatsApp</a><?php endif; ?>
            <?php if ($p['photo']): ?><button type="button" class="btn btn-sm btn-ghost" data-edit-photo="<?= (int)$p['id'] ?>" data-t="<?= $id ?>" data-name="<?= e($p['name']) ?>">✂ Edit photo</button><button type="button" class="btn btn-sm btn-ghost" data-save-photo="<?= e($p['name']) ?>">⬇ Download photo</button><?php endif; ?>
            <?php if ($p['status'] === 'archived'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="unarchive"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="back_status" value="<?= e($status) ?>"><button class="btn btn-sm">Bring back</button></form>
            <?php else: ?>
            <a class="btn btn-sm btn-ghost" data-pop href="<?= e(url("$here&edit=" . (int)$p['id'])) ?>">Edit</a>
            <?php if ($p['status'] !== 'sold'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="archive"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="back_status" value="<?= e($status) ?>"><button class="btn btn-sm btn-ghost">Archive</button></form><?php endif; endif; ?>
            <form method="post" class="inline" data-title="Delete <?= e($p['name']) ?> for good?" data-confirm="<?= $p['status'] === 'sold' ? e($p['name'] . ' leaves the squad of ' . $p['team_name'] . ($p['sold_price'] ? ', and ' . money($p['sold_price']) . ' goes back to the team' : '') . '. ') : '' ?>All details and pictures are removed. This cannot be undone." data-ok="Delete for good" data-bad><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="seen" value="<?= e($p['team_id'] . ':' . $p['sold_price']) ?>"><input type="hidden" name="back_status" value="<?= e($status) ?>"><button class="btn btn-sm btn-ghost"><?= $p['status'] === 'archived' ? 'Delete for good' : '🗑 Delete' ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<?php if (!$canApprove): ?>
<div>
  <div class="card">
    <h2>Categories</h2>
    <p class="muted small" style="margin-top:0">Group players into sets like Marquee, Set A, Set B. Each can have its own base price.</p>
    <?php foreach ($cats as $c): ?>
      <div class="pool-item"><span class="grow"><b><?= e($c['name']) ?></b> <span class="muted small"><?= $c['base_price'] ? money($c['base_price']) : 'default base' ?></span></span>
        <form method="post" class="inline" data-title="Remove this category?" data-confirm="Its players stay in the auction, without a category." data-ok="Remove" data-bad><?= csrf_field() ?><input type="hidden" name="do" value="cat_delete"><input type="hidden" name="cat_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-ghost">✕</button></form></div>
    <?php endforeach; ?>
    <form method="post" class="row" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="do" value="cat_save">
      <input type="text" name="cat_name" placeholder="Name, e.g. Marquee" style="flex:2" maxlength="60" required>
      <input type="text" name="cat_base" data-amt placeholder="Base price" style="flex:1">
      <button class="btn btn-sm">Add</button></form>
  </div>
</div>
<?php endif; ?>
</div>
<a class="btn fab" data-pop href="<?= e(url("$here&add=1")) ?>">+ Add player</a>
<?php if ($pop): $v = ($kept ?? []) + ($edit ?? []); form_pop($edit ? 'Edit player' : 'Add player', url($here), $kept['error'] ?? ''); ?>
    <input type="hidden" name="back_status" value="<?= e($status) ?>"><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="field wide"><label>Name *</label><input type="text" name="name" value="<?= e($v['name'] ?? '') ?>" required maxlength="120" autocomplete="off"></div>
    <div class="field"><label>Category</label><select name="category_id"><option value="">None</option>
      <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($v['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
    <?php render_player_fields($sport, $v); ?>
    <div class="field"><label>Base price</label><input type="text" name="base_price" data-amt value="<?= e($v['base_price'] ?? '') ?>" placeholder="Default"></div>
    <div class="field"><label>Auction order</label><input type="text" inputmode="numeric" name="order_no" value="<?= e(($v['order_no'] ?? 0) ?: '') ?>" data-num="6" placeholder="Any"></div>
    <div class="field"><label>Photo</label><div class="pic"><?php if (!empty($edit['photo'])): ?><img class="avatar" src="<?= e(url($edit['photo'])) ?>" alt=""><?php else: ?><span class="avatar"><?= e($edit ? initials($edit['name']) : '+') ?></span><?php endif; ?><input type="file" name="photo" aria-label="Photo" accept="image/*"></div><div class="hint">A transparent PNG cut-out looks best on the big screen.</div></div>
<?php form_pop_end($edit ? 'Save player' : 'Add player', !$edit); endif; ?>
<?php page_footer();
