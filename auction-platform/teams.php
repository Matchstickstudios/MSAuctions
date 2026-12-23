<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/player_fields.php';
require __DIR__ . '/includes/icons.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$pdo = db();
$sport = sport($t['sport']);

function load_team(PDO $pdo, int $tid, $teamId): ?array {
    $st = $pdo->prepare('SELECT * FROM teams WHERE id = ? AND tournament_id = ?');
    $st->execute([(int)$teamId, $tid]);
    return $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    $back = "teams.php?t=$id";
    try {
        if ($do === 'save') {
            $team = !empty($_POST['id']) ? load_team($pdo, $id, $_POST['id']) : null;
            $name = trim($_POST['name'] ?? '');
            $short = strtoupper(trim($_POST['short_name'] ?? ''));
            if ($short === '') $short = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', implode('', array_map(fn($w) => $w[0] ?? '', preg_split('/\s+/', $name)))), 0, 4));
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#f5b301';
            if ($name === '' || mb_strlen($name) > 100) throw new RuntimeException('Please enter the team name.');
            $short = mb_substr($short ?: 'TM', 0, 10);
            $phone = phone_from_post('owner_phone');
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT * FROM tournaments WHERE id = ? FOR UPDATE'); // bids wait until the icon players are saved
            $lock->execute([$id]);
            $t = $lock->fetch();
            $icons = $t['status'] !== 'finished' && isset($_POST['icons']) ? check_icons($pdo, $t, $team ? (int)$team['id'] : null, icon_rows_from_post($sport)) : null;
            $logo = upload_image('logo', 'teams');
            if ($team) {
                $pdo->prepare('UPDATE teams SET name=?, short_name=?, owner_name=?, owner_phone=?, color=?, logo=? WHERE id=?')
                    ->execute([$name, $short, trim($_POST['owner_name'] ?? '') ?: null, $phone, $color, $logo ?: $team['logo'], $team['id']]);
                if ($icons !== null) save_icons($pdo, $t, (int)$team['id'], $icons);
                $pdo->commit();
                if ($logo) delete_upload($team['logo']);
                flash('ok', 'Team updated.');
            } else {
                $pdo->prepare('INSERT INTO teams (tournament_id, name, short_name, owner_name, owner_phone, color, logo, pin) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$id, $name, $short, trim($_POST['owner_name'] ?? '') ?: null, $phone, $color, $logo, gen_pin()]);
                if ($icons !== null) save_icons($pdo, $t, (int)$pdo->lastInsertId(), $icons);
                $pdo->commit();
                flash('ok', "Team \"$name\" added.");
                if (!empty($_POST['more'])) $back .= '&add=1';
            }
        } elseif ($do === 'pin' && ($team = load_team($pdo, $id, $_POST['id'] ?? 0))) {
            $pdo->prepare('UPDATE teams SET pin = ? WHERE id = ?')->execute([gen_pin(), $team['id']]);
            flash('ok', 'New PIN created for ' . $team['name'] . '. The old PIN no longer works.');
        } elseif ($do === 'delete' && ($team = load_team($pdo, $id, $_POST['id'] ?? 0))) {
            $n = $pdo->prepare('SELECT COUNT(*) FROM players WHERE team_id = ? AND is_icon = 0');
            $n->execute([$team['id']]);
            if ($n->fetchColumn() > 0 || (int)$t['current_team_id'] === (int)$team['id']) throw new RuntimeException('This team has bought players or holds a live bid, so it cannot be deleted.');
            release_icons($pdo, (int)$team['id']);
            delete_upload($team['logo']);
            $pdo->prepare('DELETE FROM teams WHERE id = ?')->execute([$team['id']]);
            flash('ok', 'Team deleted.');
        }
        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$id]);
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($do === 'save') { // open the popup again with what was typed
            $_SESSION['kept']['team'] = ['error' => $ex->getMessage()] + array_map('strval', array_filter(array_intersect_key($_POST, array_flip(['name', 'short_name', 'color', 'owner_name', 'owner_phone'])), 'is_scalar'));
            if (isset($_POST['icons'])) $_SESSION['kept']['team']['icons'] = icon_rows_from_post($sport);
            $back .= !empty($_POST['id']) ? '&edit=' . (int)$_POST['id'] : '&add=1';
        } else flash('err', $ex->getMessage());
    }
    redirect($back);
}

$here = "teams.php?t=$id";
$edit = isset($_GET['edit']) ? load_team($pdo, $id, $_GET['edit']) : null;
$pop = $edit || isset($_GET['add']);
$kept = $pop ? form_kept('team') : null;
$stats = team_stats($pdo, $t);
$st = $pdo->prepare('SELECT * FROM teams WHERE tournament_id = ? ORDER BY id');
$st->execute([$id]);
$teams = $st->fetchAll();
$deskUrl = abs_url('bid/?k=' . $t['public_key']);

page_header('Teams', $t, 'teams');
?>
  <div class="card">
    <div class="row between"><h2 style="margin:0">Teams (<?= count($teams) ?>)</h2><a class="btn btn-sm not-sm" data-pop href="<?= e(url("$here&add=1")) ?>">+ Add team</a>
    </div>
    <?php if ($t['mobile_bidding']): ?><p class="muted small" style="overflow-wrap:anywhere">Bidding desk: <a href="<?= e($deskUrl) ?>" target="_blank"><?= e($deskUrl) ?></a></p><?php endif; ?>
    <?php if (!$teams): ?><p class="muted">No teams yet. Add your first team.</p><?php else: ?>
    <div class="table-wrap"><table class="rows">
      <tr><th>Team</th><th>Owner</th><th>Bidding PIN</th><th>Squad</th><th></th></tr>
      <?php foreach ($teams as $tm): $s = $stats[(int)$tm['id']];
        $wa = 'https://wa.me/' . preg_replace('/^(?=\d{10}$)/', '91', ten_digits($tm['owner_phone'] ?? '')) . '?text=' . rawurlencode("Hi! Bid live for {$tm['name']} in {$t['name']}.\nOpen: $deskUrl\nYour team PIN: {$tm['pin']}\nKeep this PIN private."); ?>
        <tr>
          <td><div class="row" style="flex-wrap:nowrap">
            <?php if ($tm['logo']): ?><img class="avatar avatar-sq" src="<?= e(url($tm['logo'])) ?>" alt=""><?php else: ?><span class="avatar avatar-sq" style="background:<?= e($tm['color']) ?>;color:#000;font-size:.7rem"><?= e($tm['short_name']) ?></span><?php endif; ?>
            <div><b><?= e($tm['name']) ?></b><div class="muted small"><?= e($tm['short_name']) ?></div></div></div></td>
          <td><?= e($tm['owner_name']) ?><div class="muted small"><?= e($tm['owner_phone']) ?></div></td>
          <td data-l="PIN"><span class="pin"><?= e($tm['pin']) ?></span></td>
          <td data-l="Players"><?= $s['cnt'] ?> · <?= money($s['remaining']) ?> left<?php if ($ic = team_icons($pdo, (int)$tm['id'])): ?><div class="small">⭐ <?= e(implode(', ', array_column($ic, 'name'))) ?></div><?php endif; ?></td>
          <td><div class="actions">
            <a class="btn btn-sm btn-ghost" data-pop href="<?= e(url("$here&edit=" . (int)$tm['id'])) ?>">Edit</a>
            <a class="btn btn-sm btn-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener" title="Send PIN on WhatsApp">WhatsApp PIN</a>
            <form method="post" class="inline" data-title="Create a new PIN?" data-confirm="The old PIN of this team stops working." data-ok="New PIN"><?= csrf_field() ?><input type="hidden" name="do" value="pin"><input type="hidden" name="id" value="<?= (int)$tm['id'] ?>"><button class="btn btn-sm btn-ghost">New PIN</button></form>
            <form method="post" class="inline" data-title="Delete <?= e($tm['name']) ?>?" data-confirm="The team is removed from this auction. Any icon players go back to the player list." data-ok="Delete team" data-bad><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$tm['id'] ?>"><button class="btn btn-sm btn-ghost">Delete</button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>
<a class="btn fab" data-pop href="<?= e(url("$here&add=1")) ?>">+ Add team</a>
<?php if ($pop): $v = ($kept ?? []) + ($edit ?? []); form_pop($edit ? 'Edit team' : 'Add team', url($here), $kept['error'] ?? ''); ?>
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <div class="field wide"><label>Team name *</label><input type="text" name="name" value="<?= e($v['name'] ?? '') ?>" required maxlength="100" autocomplete="off"></div>
    <div class="field"><label>Short name</label><input type="text" name="short_name" value="<?= e($v['short_name'] ?? '') ?>" maxlength="10" placeholder="Auto"></div>
    <div class="field"><label>Colour</label><input type="color" name="color" value="<?= e($v['color'] ?? sprintf('#%06x', random_int(0x404040, 0xffffff))) ?>"></div>
    <div class="field"><label>Owner name</label><input type="text" name="owner_name" value="<?= e($v['owner_name'] ?? '') ?>" maxlength="100" autocomplete="off"></div>
    <div class="field"><label>Owner WhatsApp number</label><div class="tel"><span aria-hidden="true">+91</span><input type="tel" name="owner_phone" aria-label="Owner WhatsApp number" inputmode="numeric" autocomplete="off" data-num="10" data-kind="mobile" value="<?= e(ten_digits($v['owner_phone'] ?? '')) ?>"></div><div class="hint">10 digits, so you can send the PIN on WhatsApp.</div></div>
    <div class="field wide"><label>Logo</label><div class="pic"><?php if (!empty($edit['logo'])): ?><img class="avatar avatar-sq" src="<?= e(url($edit['logo'])) ?>" alt=""><?php else: ?><span class="avatar avatar-sq">🛡</span><?php endif; ?><input type="file" name="logo" aria-label="Logo" accept="image/*"></div></div>
    <?php $have = $edit ? array_map(fn($p) => $p + ['price' => $p['sold_price']], team_icons($pdo, (int)$edit['id'])) : []; ?>
    <div class="field wide icons"><b>⭐ Icon players</b>
    <?php if ($t['status'] === 'finished'): ?><div class="hint">The auction is finished. Reopen it to change these.</div><?php foreach ($have as $p): ?><span class="chip"><?= e($p['name']) ?></span><?php endforeach; if (!$have): ?><span class="muted small">None</span><?php endif; ?>
    <?php else:
        if (isset($kept['icons'])) { $pics = array_column($have, 'photo', 'id'); $have = array_map(fn($r) => $r + ['photo' => $pics[$r['id']] ?? null], $kept['icons']); }
        $st = $pdo->prepare('SELECT DISTINCT name FROM players WHERE tournament_id = ? AND status IN ("available", "unsold") AND id <> ? ORDER BY name'); $st->execute([$id, $t['bid_status'] === 'bidding' ? (int)$t['current_player_id'] : 0]); ?>
      <input type="hidden" name="icons" value="1"><div class="hint">Players this team has without bidding, up to <?= MAX_ICONS ?>. They are not auctioned. A price is taken from the team's money. If the player is already in your player list, type the same name.</div>
      <datalist id="icNames"><?php foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n): ?><option value="<?= e($n) ?>"><?php endforeach; ?></datalist>
      <div class="ic-list"><?php foreach ($have as $p) icon_row($sport, $p); ?></div><template><?php icon_row($sport); ?></template>
      <button type="button" class="btn btn-sm btn-ghost" data-icadd <?= count($have) >= MAX_ICONS ? 'hidden' : '' ?>>+ Add icon player</button>
    <?php endif; ?></div>
<?php form_pop_end($edit ? 'Save team' : 'Add team', !$edit); endif; ?>
<?php page_footer();
