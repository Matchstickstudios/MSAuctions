<?php
/** Icon players: up to 5 players a team already has before the auction. They are in the squad from the start and are never auctioned. */
const MAX_ICONS = 5;

function team_icons(PDO $pdo, int $teamId): array {
    $st = $pdo->prepare('SELECT * FROM players WHERE team_id = ? AND is_icon = 1 ORDER BY id');
    $st->execute([$teamId]);
    return $st->fetchAll();
}

/** The icon rows of the team form that have something in them: [['i' => row, 'id', 'name', 'role', 'price'], ...] */
function icon_rows_from_post(array $sport): array {
    $rows = [];
    foreach ((array)($_POST['ic_name'] ?? []) as $i => $name) {
        $val = fn(string $k): string => is_scalar($_POST[$k][$i] ?? null) ? trim((string)$_POST[$k][$i]) : '';
        $r = ['i' => $i, 'id' => (int)$val('ic_id'), 'name' => is_scalar($name) ? trim((string)$name) : '', 'role' => clean_role($sport, $val('ic_role')), 'price' => parse_amount($val('ic_price'))];
        if ($r['name'] !== '' || $r['id'] || $r['role'] || $r['price'] || ($_FILES['ic_photo']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $rows[] = $r;
    }
    return $rows;
}

/** Checks the rows against the auction rules and finds the player each one means. Throws with a message for the organiser. */
function check_icons(PDO $pdo, array $t, ?int $teamId, array $rows): array {
    if (count($rows) > MAX_ICONS) throw new RuntimeException('A team can have at most ' . MAX_ICONS . ' icon players.');
    if (count($rows) > (int)$t['max_squad']) throw new RuntimeException('The squad size is ' . (int)$t['max_squad'] . ', so there is no place for that many icon players.');
    $mine = $teamId ? array_column(team_icons($pdo, $teamId), null, 'id') : [];
    $find = $pdo->prepare('SELECT p.*, tm.name AS team FROM players p LEFT JOIN teams tm ON tm.id = p.team_id WHERE p.tournament_id = ? AND LOWER(p.name) = LOWER(?) AND (p.status = "available" OR p.is_icon = 1) ORDER BY p.is_icon DESC, p.id');
    $seen = []; $sum = 0;
    foreach ($rows as &$r) {
        if ($r['name'] === '' || mb_strlen($r['name']) > 120) throw new RuntimeException('Please enter the name of every icon player.');
        $key = mb_strtolower($r['name']);
        if (isset($seen[$key])) throw new RuntimeException($r['name'] . ' is in the icon players twice.');
        $seen[$key] = true; $sum += $r['price'];
        $r['player'] = $mine[$r['id']] ?? null;
        if (!$r['player']) {
            $find->execute([$t['id'], $r['name']]);
            foreach ($find->fetchAll() as $p) {
                if ($p['is_icon'] && (int)$p['team_id'] !== $teamId) throw new RuntimeException($p['name'] . ' is already an icon player of ' . $p['team'] . '.');
                $r['player'] = $p; $r['name'] = $p['name']; break; // already in the player list: that player joins the team
            }
        }
    }
    unset($r);
    $keep = max(0, (int)$t['min_squad'] - count($rows)) * (int)$t['base_price'];
    if ($rows && $sum > (int)$t['purse'] - $keep) throw new RuntimeException('The icon players cost too much. The team must keep ' . money($keep) . ' to fill its smallest squad.');
    return $rows;
}

/** Saves checked rows. A player taken off the list goes back to the players to be auctioned. */
function save_icons(PDO $pdo, array $t, int $teamId, array $rows): void {
    $kept = [];
    foreach ($rows as $r) {
        $f = $_FILES['ic_photo'] ?? null; $i = $r['i'];
        $photo = $f && ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? save_image_file($f['tmp_name'][$i], $f['error'][$i], $f['size'][$i], 'players', true) : null;
        if ($p = $r['player']) {
            $pdo->prepare('UPDATE players SET name = ?, role = ?, photo = ?, status = "sold", is_icon = 1, team_id = ?, sold_price = ?, sold_at = NULL WHERE id = ?')
                ->execute([$r['name'], $r['role'] ?: $p['role'], $photo ?: $p['photo'], $teamId, $r['price'], $p['id']]);
            if ($photo) delete_upload($p['photo']);
            $kept[] = (int)$p['id'];
        } else {
            $pdo->prepare('INSERT INTO players (tournament_id, name, role, photo, base_price, status, is_icon, team_id, sold_price) VALUES (?,?,?,?,?,"sold",1,?,?)')
                ->execute([$t['id'], $r['name'], $r['role'], $photo, $t['base_price'], $teamId, $r['price']]);
            $kept[] = (int)$pdo->lastInsertId();
        }
    }
    release_icons($pdo, $teamId, $kept);
}

function release_icons(PDO $pdo, int $teamId, array $keep = []): void {
    $not = $keep ? ' AND id NOT IN (' . implode(',', array_map('intval', $keep)) . ')' : '';
    $pdo->prepare('UPDATE players SET status = "available", is_icon = 0, team_id = NULL, sold_price = NULL, sold_at = NULL WHERE team_id = ? AND is_icon = 1' . $not)->execute([$teamId]);
}

/** One row of the team form. The same as iconRow() in the standalone app. */
function icon_row(array $sport, array $r = []): void { ?>
<div class="ic-row"><input type="hidden" name="ic_id[]" value="<?= (int)($r['id'] ?? 0) ?: '' ?>">
  <label class="pic" title="Choose a photo"><?php if (!empty($r['photo'])): ?><img class="avatar" src="<?= e(url($r['photo'])) ?>" alt=""><?php else: ?><span class="avatar">📷</span><?php endif; ?><input type="file" name="ic_photo[]" aria-label="Photo of the icon player" accept="image/*" data-shrink></label>
  <input type="text" name="ic_name[]" value="<?= e($r['name'] ?? '') ?>" placeholder="Player name" aria-label="Icon player name" maxlength="120" list="icNames" autocomplete="off">
  <select name="ic_role[]" aria-label="Role"><option value="">Role</option><?php foreach ($sport['roles'] as $o): ?><option <?= ($r['role'] ?? '') === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
  <input type="text" name="ic_price[]" value="<?= (int)($r['price'] ?? 0) ?: '' ?>" data-amt placeholder="Price: free" aria-label="Price">
  <button type="button" class="x" data-icdel aria-label="Remove this icon player">✕</button></div>
<?php }

/** The price of a bought player, or what an icon player cost. */
function sold_text(array $p): string {
    if (empty($p['is_icon'])) return money($p['sold_price']);
    return '⭐ Icon' . ((int)$p['sold_price'] ? ' · ' . money($p['sold_price']) : '');
}
