<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$pdo = db();

function load_team(PDO $pdo, int $tid, $teamId): ?array {
    $st = $pdo->prepare('SELECT * FROM teams WHERE id = ? AND tournament_id = ?');
    $st->execute([(int)$teamId, $tid]);
    return $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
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
            $logo = upload_image('logo', 'teams');
            if ($team) {
                if ($logo) delete_upload($team['logo']);
                $pdo->prepare('UPDATE teams SET name=?, short_name=?, owner_name=?, owner_phone=?, color=?, logo=? WHERE id=?')
                    ->execute([$name, $short, trim($_POST['owner_name'] ?? '') ?: null, $phone, $color, $logo ?: $team['logo'], $team['id']]);
                flash('ok', 'Team updated.');
            } else {
                $pdo->prepare('INSERT INTO teams (tournament_id, name, short_name, owner_name, owner_phone, color, logo, pin) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$id, $name, $short, trim($_POST['owner_name'] ?? '') ?: null, $phone, $color, $logo, gen_pin()]);
                flash('ok', "Team \"$name\" added.");
            }
        } elseif ($do === 'pin' && ($team = load_team($pdo, $id, $_POST['id'] ?? 0))) {
            $pdo->prepare('UPDATE teams SET pin = ? WHERE id = ?')->execute([gen_pin(), $team['id']]);
            flash('ok', 'New PIN created for ' . $team['name'] . '. The old PIN no longer works.');
        } elseif ($do === 'delete' && ($team = load_team($pdo, $id, $_POST['id'] ?? 0))) {
            $n = $pdo->prepare('SELECT COUNT(*) FROM players WHERE team_id = ?');
            $n->execute([$team['id']]);
            if ($n->fetchColumn() > 0 || (int)$t['current_team_id'] === (int)$team['id']) throw new RuntimeException('This team has bought players or holds a live bid, so it cannot be deleted.');
            delete_upload($team['logo']);
            $pdo->prepare('DELETE FROM teams WHERE id = ?')->execute([$team['id']]);
            flash('ok', 'Team deleted.');
        }
        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$id]);
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    }
    redirect("teams.php?t=$id");
}

$edit = isset($_GET['edit']) ? load_team($pdo, $id, $_GET['edit']) : null;
$stats = team_stats($pdo, $t);
$st = $pdo->prepare('SELECT * FROM teams WHERE tournament_id = ? ORDER BY id');
$st->execute([$id]);
$teams = $st->fetchAll();
$deskUrl = abs_url('bid/?k=' . $t['public_key']);

page_header('Teams', $t, 'teams');
?>
<div class="grid side">
  <div class="card">
    <div class="row between"><h2>Teams (<?= count($teams) ?>)</h2>
      <?php if ($t['mobile_bidding']): ?><span class="muted small">Bidding desk: <a href="<?= e($deskUrl) ?>" target="_blank"><?= e($deskUrl) ?></a></span><?php endif; ?>
    </div>
    <?php if (!$teams): ?><p class="muted">No teams yet. Add your first team using the form.</p><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>Team</th><th>Owner</th><th>Bidding PIN</th><th>Squad</th><th></th></tr>
      <?php foreach ($teams as $tm): $s = $stats[(int)$tm['id']];
        $wa = 'https://wa.me/' . preg_replace('/^(?=\d{10}$)/', '91', ten_digits($tm['owner_phone'] ?? '')) . '?text=' . rawurlencode("Hi! Bid live for {$tm['name']} in {$t['name']}.\nOpen: $deskUrl\nYour team PIN: {$tm['pin']}\nKeep this PIN private."); ?>
        <tr>
          <td><div class="row" style="flex-wrap:nowrap">
            <?php if ($tm['logo']): ?><img class="avatar avatar-sq" src="<?= e(url($tm['logo'])) ?>" alt=""><?php else: ?><span class="avatar avatar-sq" style="background:<?= e($tm['color']) ?>;color:#000;font-size:.7rem"><?= e($tm['short_name']) ?></span><?php endif; ?>
            <div><b><?= e($tm['name']) ?></b><div class="muted small"><?= e($tm['short_name']) ?></div></div></div></td>
          <td><?= e($tm['owner_name']) ?><div class="muted small"><?= e($tm['owner_phone']) ?></div></td>
          <td><span class="pin"><?= e($tm['pin']) ?></span></td>
          <td><?= $s['cnt'] ?> · <?= money($s['remaining']) ?> left</td>
          <td><div class="actions">
            <a class="btn btn-sm btn-ghost" href="?t=<?= $id ?>&edit=<?= (int)$tm['id'] ?>">Edit</a>
            <a class="btn btn-sm btn-wa" href="<?= e($wa) ?>" target="_blank" rel="noopener" title="Send PIN on WhatsApp">WhatsApp PIN</a>
            <form method="post" class="inline" data-title="Create a new PIN?" data-confirm="The old PIN of this team stops working." data-ok="New PIN"><?= csrf_field() ?><input type="hidden" name="do" value="pin"><input type="hidden" name="id" value="<?= (int)$tm['id'] ?>"><button class="btn btn-sm btn-ghost">New PIN</button></form>
            <form method="post" class="inline" data-title="Delete <?= e($tm['name']) ?>?" data-confirm="The team is removed from this auction." data-ok="Delete team" data-bad><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$tm['id'] ?>"><button class="btn btn-sm btn-ghost">Delete</button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
  </div>

  <form method="post" enctype="multipart/form-data" class="card">
    <?= csrf_field() ?><input type="hidden" name="do" value="save">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <h2><?= $edit ? 'Edit team' : 'Add team' ?></h2>
    <div class="field"><label>Team name *</label><input type="text" name="name" value="<?= e($edit['name'] ?? '') ?>" required maxlength="100"></div>
    <div class="fields">
      <div class="field"><label>Short name</label><input type="text" name="short_name" value="<?= e($edit['short_name'] ?? '') ?>" maxlength="10" placeholder="Auto"></div>
      <div class="field"><label>Colour</label><input type="color" name="color" value="<?= e($edit['color'] ?? sprintf('#%06x', random_int(0x404040, 0xffffff))) ?>"></div>
    </div>
    <div class="field"><label>Owner name</label><input type="text" name="owner_name" value="<?= e($edit['owner_name'] ?? '') ?>" maxlength="100"></div>
    <div class="field"><label>Owner WhatsApp number</label><div class="tel"><span aria-hidden="true">+91</span><input type="tel" name="owner_phone" aria-label="Owner WhatsApp number" inputmode="numeric" data-num="10" data-kind="mobile" value="<?= e(ten_digits($edit['owner_phone'] ?? '')) ?>"></div><div class="hint">10 digits, so you can send the PIN on WhatsApp.</div></div>
    <div class="field"><label>Logo</label><input type="file" name="logo" accept="image/*"></div>
    <div class="row"><button class="btn"><?= $edit ? 'Save team' : 'Add team' ?></button><?php if ($edit): ?><a class="btn btn-ghost" href="?t=<?= $id ?>">Cancel</a><?php endif; ?></div>
  </form>
</div>
<?php page_footer();
