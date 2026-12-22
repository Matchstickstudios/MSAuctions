<?php
require __DIR__ . '/includes/bootstrap.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$state = auction_state(db(), $t);
$c = $state['counts'];
$nTeams = count($state['teams']);
$nPlayers = $c['available'] + $c['sold'] + $c['unsold'];

page_header($t['name'], $t, 'overview');
?>
<div class="grid g4" style="margin-bottom:16px">
  <div class="stat"><b><?= $nTeams ?></b><span>Teams</span></div>
  <div class="stat"><b><?= $nPlayers ?></b><span>Players in pool</span></div>
  <div class="stat"><b><?= $c['sold'] ?></b><span>Sold</span></div>
  <div class="stat"><b><?= $c['pending'] ?></b><span>Waiting for approval</span></div>
</div>

<div class="grid g2">
  <div class="card">
    <h2>Setup checklist</h2>
    <?php
    $steps = [
        [true, 'Create the auction', 'tournament_edit.php', 'Settings'],
        [$nTeams >= 2, 'Add at least 2 teams', 'teams.php', 'Teams'],
        [$nPlayers > 0, 'Add players (or import from Excel)', 'players.php', 'Players'],
        [$c['pending'] === 0, 'Approve self-registered players', 'players.php?status=pending', 'Review'],
        [$t['status'] !== 'setup', 'Start the live auction', 'control.php', 'Control Room'],
    ];
    foreach ($steps as [$done, $label, $file, $btn]): ?>
      <div class="pool-item">
        <span style="font-size:20px"><?= $done ? '✅' : '⬜' ?></span>
        <span class="grow"><?= e($label) ?></span>
        <a class="btn btn-sm <?= $done ? 'btn-ghost' : '' ?>" href="<?= e(url($file . (strpos($file, '?') ? '&' : '?') . "t=$id")) ?>"><?= e($btn) ?></a>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <h2>Rules</h2>
    <table>
      <tr><td class="muted">Sport</td><td><?= sport($t['sport'])['icon'] . ' ' . e(sport($t['sport'])['name']) ?></td></tr>
      <tr><td class="muted">Purse per team</td><td><?= money($t['purse']) ?></td></tr>
      <tr><td class="muted">Default base price</td><td><?= money($t['base_price']) ?></td></tr>
      <tr><td class="muted">Squad size</td><td><?= (int)$t['min_squad'] ?> to <?= (int)$t['max_squad'] ?> players</td></tr>
      <tr><td class="muted">Bid increments</td><td><?php foreach (increment_slabs($t) as $s) echo '<span class="chip">from ' . e(money($s['from'])) . ': +' . e(money($s['step'])) . '</span>'; ?></td></tr>
      <tr><td class="muted">Mobile bidding</td><td><?= $t['mobile_bidding'] ? 'On' : 'Off' ?></td></tr>
      <tr><td class="muted">Self-registration</td><td><?= $t['reg_open'] ? 'Open' : 'Closed' ?></td></tr>
    </table>
  </div>
</div>

<?php if ($state['teams']): ?>
<div class="card">
  <h2>Team purses</h2>
  <div class="table-wrap"><table>
    <tr><th>Team</th><th>Players</th><th>Spent</th><th>Remaining</th><th>Max bid now</th></tr>
    <?php foreach ($state['teams'] as $tm): ?>
      <tr><td><span class="chip" style="background:<?= e($tm['color']) ?>;color:#000"><?= e($tm['short_name']) ?></span> <?= e($tm['name']) ?></td>
        <td><?= $tm['count'] ?> / <?= (int)$t['max_squad'] ?></td><td><?= money($tm['spent']) ?></td><td><?= money($tm['remaining']) ?></td><td><?= money($tm['max_bid']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php endif;
page_footer();
