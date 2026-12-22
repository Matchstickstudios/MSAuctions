<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/player_fields.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$pdo = db();
$sport = sport($t['sport']);

$columns = array_merge(['Name', 'Category', 'Role'], array_map(fn($f) => $f['label'], array_values($sport['fields'])), ['Age', 'City', 'Phone', 'Base Price', 'Order No']);

if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="players-template.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $columns, ',', '"', '');
    $sample = ['Rahul Patil', 'Marquee', $sport['roles'][0]];
    foreach ($sport['fields'] as $f) $sample[] = $f['options'][0];
    fputcsv($out, array_merge($sample, ['24', 'Pune', '9800000000', '', '1']), ',', '"', '');
    exit;
}

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
        flash('err', 'Please choose a CSV file.');
        redirect("players_import.php?t=$id");
    }
    $fh = fopen($f['tmp_name'], 'r');
    $head = fgetcsv($fh, 0, ',', '"', '');
    if (!$head) { flash('err', 'The file is empty.'); redirect("players_import.php?t=$id"); }
    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
    $map = [];
    foreach ($head as $i => $h) $map[strtolower(trim($h))] = $i;
    if (!isset($map['name'])) { flash('err', 'The file needs a "Name" column. Download the template to see the format.'); redirect("players_import.php?t=$id"); }
    $col = fn(array $row, string $name) => isset($map[strtolower($name)]) ? trim((string)($row[$map[strtolower($name)]] ?? '')) : '';

    // categories by lower-case name, created on the fly
    $cats = [];
    $st = $pdo->prepare('SELECT id, name, base_price FROM categories WHERE tournament_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $c) $cats[mb_strtolower($c['name'])] = $c;

    $ins = $pdo->prepare('INSERT INTO players (tournament_id, category_id, name, role, extra, age, city, phone, base_price, order_no) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $added = 0; $skipped = [];
    $line = 1;
    $pdo->beginTransaction();
    while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
        $name = $col($row, 'Name');
        if ($name === '' || mb_strlen($name) > 120) { $skipped[] = "Row $line: missing or too-long name"; continue; }
        $catId = null; $catBase = null;
        $cn = $col($row, 'Category');
        if ($cn !== '') {
            $key = mb_strtolower($cn);
            if (!isset($cats[$key])) {
                $pdo->prepare('INSERT INTO categories (tournament_id, name, sort_order) VALUES (?,?,?)')->execute([$id, mb_substr($cn, 0, 60), count($cats) + 1]);
                $cats[$key] = ['id' => (int)$pdo->lastInsertId(), 'base_price' => null];
            }
            $catId = (int)$cats[$key]['id'];
            $catBase = $cats[$key]['base_price'];
        }
        // match role / sport fields case-insensitively
        $role = null;
        foreach ($sport['roles'] as $r) if (strcasecmp($r, $col($row, 'Role')) === 0) $role = $r;
        $extra = [];
        foreach ($sport['fields'] as $k => $fd) foreach ($fd['options'] as $o) if (strcasecmp($o, $col($row, $fd['label'])) === 0) $extra[$k] = $o;
        $base = parse_amount($col($row, 'Base Price')) ?: (int)($catBase ?: $t['base_price']);
        $ins->execute([$id, $catId, $name, $role, json_encode($extra), clean_age($col($row, 'Age')), mb_substr($col($row, 'City'), 0, 100) ?: null,
            mb_substr($col($row, 'Phone'), 0, 20) ?: null, $base, (int)$col($row, 'Order No')]);
        $added++;
        if ($added > 2000) { $skipped[] = 'Stopped after 2000 players.'; break; }
    }
    $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$id]);
    $pdo->commit();
    fclose($fh);
    $result = [$added, $skipped];
}

page_header('Import players', $t, 'players');
?>
<div class="grid g2" style="align-items:start">
  <div class="card">
    <h2>Import players from Excel</h2>
    <ol class="muted">
      <li><a href="?t=<?= $id ?>&template=1">Download the template</a> and open it in Excel or Google Sheets.</li>
      <li>Fill one player per row. Only <b>Name</b> is required.</li>
      <li>Save it as <b>CSV</b> (File → Save As → CSV UTF-8) and upload it here.</li>
    </ol>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
      <div class="field"><input type="file" name="csv" accept=".csv,text/csv" required></div>
      <button class="btn">Import players</button>
      <a class="btn btn-ghost" href="<?= e(url("players.php?t=$id")) ?>">Back to players</a>
    </form>
    <?php if ($result): ?>
      <div class="alert alert-ok" style="margin-top:16px">Imported <?= (int)$result[0] ?> player(s).</div>
      <?php if ($result[1]): ?><div class="alert alert-err"><b>Skipped:</b><br><?= implode('<br>', array_map('e', array_slice($result[1], 0, 30))) ?></div><?php endif; ?>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Columns</h2>
    <p class="muted small">Unknown categories are created automatically. Roles must match: <?= e(implode(', ', $sport['roles'])) ?>. Base price can be written as 50000, 50k, 5L or 1Cr. Empty base price uses the category's or the tournament's default.</p>
    <?php foreach ($columns as $c): ?><span class="chip"><?= e($c) ?></span><?php endforeach; ?>
    <p class="muted small">Photos can be added afterwards from each player's Edit button.</p>
  </div>
</div>
<?php page_footer();
