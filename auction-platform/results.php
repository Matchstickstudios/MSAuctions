<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$pdo = db();
$teams = team_stats($pdo, $t);

$st = $pdo->prepare('SELECT p.*, c.name AS category FROM players p LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.tournament_id = ? AND p.status NOT IN ("pending", "archived") ORDER BY p.team_id IS NULL, p.team_id, p.is_icon DESC, p.sold_price DESC, p.name');
$st->execute([$id]);
$players = $st->fetchAll();

$export = $_GET['export'] ?? '';
if ($export === 'squads' || $export === 'players') {
    $fname = preg_replace('/[^A-Za-z0-9]+/', '-', $t['name']) . '-' . $export . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and Indian names correctly
    $put = fn(array $row) => fputcsv($out, $row, ',', '"', ''); // '' = no escape character, the format Excel uses
    // Prevent spreadsheet formula injection from player-entered text.
    $safe = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false ? "'" . $v : $v;
    if ($export === 'squads') {
        $put(['Team', 'Player', 'Category', 'Role', 'City', 'Phone', 'Sold Price', 'Icon Player']);
        foreach ($players as $p) if ($p['status'] === 'sold')
            $put(array_map($safe, [$teams[(int)$p['team_id']]['name'] ?? '', $p['name'], $p['category'], $p['role'], $p['city'], $p['phone'], (int)$p['sold_price'], $p['is_icon'] ? 'Yes' : '']));
        $put([]);
        $put(['Team', 'Players', 'Spent', 'Remaining purse']);
        foreach ($teams as $tm) $put(array_map($safe, [$tm['name'], $tm['cnt'], $tm['spent'], $tm['remaining']]));
    } else {
        $put(['Player', 'Category', 'Role', 'Age', 'City', 'Phone', 'Base Price', 'Status', 'Team', 'Sold Price']);
        foreach ($players as $p)
            $put(array_map($safe, [$p['name'], $p['category'], $p['role'], $p['age'], $p['city'], $p['phone'], (int)$p['base_price'], $p['status'],
                $teams[(int)$p['team_id']]['name'] ?? '', $p['sold_price']]));
    }
    exit;
}

$byTeam = [];
$unsold = [];
foreach ($players as $p) {
    if ($p['status'] === 'sold') $byTeam[(int)$p['team_id']][] = $p;
    elseif ($p['status'] === 'unsold') $unsold[] = $p;
}
page_header('Results', $t, 'results');
if (!$teams) { ?>
<div class="card nextup"><div><h2>No results yet</h2><p class="muted">Each team's squad appears here once players are sold.</p></div><a class="btn btn-lg" href="<?= e(url("teams.php?t=$id")) ?>">Add teams →</a></div>
<?php page_footer(); exit; }
?>
<div class="row between noprint" style="margin-bottom:16px">
  <h2 style="margin:0">Squads</h2>
  <div class="row">
    <button class="btn btn-sm" type="button" id="exF">⬇ Final result with photos</button>
    <a class="btn btn-sm btn-ghost" href="?t=<?= $id ?>&export=squads">⬇ Download squads (Excel)</a>
    <a class="btn btn-sm btn-ghost" href="?t=<?= $id ?>&export=players">⬇ All players (Excel)</a>
    <button class="btn btn-sm btn-ghost" onclick="print()">🖨 Print</button>
  </div>
</div>
<div class="grid g3">
<?php foreach ($teams as $tm): ?>
  <div class="card" style="border-top:4px solid <?= e($tm['color']) ?>">
    <div class="row between" style="flex-wrap:nowrap"><div class="row" style="flex-wrap:nowrap;min-width:0"><?php if ($tm['logo']): ?><img class="avatar avatar-sq" src="<?= e(url($tm['logo'])) ?>" alt=""><?php else: ?><span class="avatar avatar-sq" style="background:<?= e($tm['color']) ?>;color:#000;font-size:.7rem"><?= e($tm['short_name']) ?></span><?php endif; ?><h3 style="margin:0"><?= e($tm['name']) ?></h3></div><span class="chip"><?= $tm['cnt'] ?> players</span></div>
    <p class="muted small">Spent <?= money($tm['spent']) ?> · Left <?= money($tm['remaining']) ?></p>
    <?php foreach ($byTeam[(int)$tm['id']] ?? [] as $p): ?>
      <div class="pool-item">
        <?php if ($p['photo']): ?><img class="avatar" src="<?= e(url($p['photo'])) ?>" alt=""><?php else: ?><span class="avatar"><?= e(initials($p['name'])) ?></span><?php endif; ?>
        <div class="grow"><b><?= e($p['name']) ?></b><div class="muted small"><?= e($p['role']) ?></div></div><b><?= sold_text($p) ?></b></div>
    <?php endforeach; ?>
    <?php if (empty($byTeam[(int)$tm['id']])): ?><p class="muted small">No players yet.</p><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php if ($unsold): ?>
<div class="card" style="margin-top:16px"><h2>Unsold (<?= count($unsold) ?>)</h2>
  <?php foreach ($unsold as $p): ?><span class="chip"><?= e($p['name']) ?></span><?php endforeach; ?></div>
<?php endif;
$final = [];
foreach ($teams as $tm) foreach ($byTeam[(int)$tm['id']] ?? [] as $p)
    $final[] = [$p['photo'] ? url($p['photo']) : '', $p['name'] . ($p['is_icon'] ? ' (Icon player)' : ''), $tm['logo'] ? url($tm['logo']) : '', $tm['name'], $p['sold_price'] === null ? '' : (int)$p['sold_price'], (int)$p['base_price']];
foreach ($unsold as $p) $final[] = [$p['photo'] ? url($p['photo']) : '', $p['name'], '', 'Unsold', '', (int)$p['base_price']];
?>
<script>
document.getElementById('exF').onclick = e => resultFile(<?= json_encode(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $t['name']), '-') . '-final-result') ?>, <?= json_encode($final, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, e.currentTarget);
</script>
<?php
page_footer();
