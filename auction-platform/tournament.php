<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/league.php';
$t = own_tournament($_GET['t'] ?? 0);
$id = (int)$t['id'];
$state = auction_state(db(), $t);
$c = $state['counts'];
$nTeams = count($state['teams']);
$nPlayers = $c['available'] + $c['sold'] + $c['unsold'];

$on = $t['status'] !== 'setup'; $done = $t['status'] === 'finished';
$s = fn(int $n, string $w) => "$n $w" . ($n === 1 ? '' : 's');
$next = $nTeams < 2 ? ['Add your teams', 'You need at least 2 teams before you can start.', 'teams', 'Add teams']
    : ($c['pending'] && !$on ? ['Players are waiting for you', $s($c['pending'], 'sign-up') . ' to check and approve.', 'pending', 'Check sign-ups']
    : (!$nPlayers ? ['Add your players', 'Type them in, import an Excel list, or share a sign-up link.', 'players', 'Add players']
    : ($done ? ['The auction is finished', 'See every squad, download it or print it.', 'results', 'See results']
    : (!$on ? ['Ready to start', "$nTeams teams and " . $s($nPlayers, 'player') . ' are in.', 'control', 'Start the auction']
    : ($c['available'] ? ['Auction in progress', $s($c['available'], 'player') . ' still to come.' . ($c['pending'] ? ' ' . $s($c['pending'], 'sign-up') . ' to approve in Players.' : ''), 'control', 'Go to live auction']
    : ['Every player has had a turn', $c['unsold'] ? "Bring back the {$c['unsold']} unsold, or finish the auction." : 'You can finish the auction now.', 'control', 'Go to live auction'])))));
$page = fn(string $k) => url(['teams' => 'teams.php', 'players' => 'players.php', 'pending' => 'players.php', 'links' => 'links.php', 'control' => 'control.php', 'results' => 'results.php', 'settings' => 'tournament_edit.php'][$k] . "?t=$id" . ($k === 'pending' ? '&status=pending' : ''));
$steps = [['teams', 'Teams', "$nTeams added", $nTeams >= 2], ['players', 'Players', "$nPlayers added", $nPlayers > 0],
    ['control', 'Live auction', $on ? $c['sold'] . ' sold' : 'Not started', $done || ($on && !$c['available'])], ['results', 'Results', $done ? 'Finished' : 'After the auction', $done]];
$link = fn(string $k, string $l) => '<a href="' . e($page($k)) . '"><b>' . e($l) . '</b></a>';

page_header($t['name'], $t, 'overview');
?>
<div class="card nextup"><div><h2><?= e($next[0]) ?></h2><p class="muted"><?= e($next[1]) ?></p></div><a class="btn btn-lg" href="<?= e($page($next[2])) ?>"><?= e($next[3]) ?> →</a></div>
<nav class="steps" aria-label="Steps">
  <?php foreach ($steps as $i => [$k, $l, $sub, $ok]): ?><a class="<?= $ok ? 'ok' : '' ?> <?= $next[2] === $k || ($next[2] === 'pending' && $k === 'players') ? 'now' : '' ?>" href="<?= e($page($k)) ?>"><b><?= $ok ? '✓' : $i + 1 ?></b><span><?= e($l) ?><small><?= e($sub) ?></small></span></a><?php endforeach; ?>
</nav>

<?php if ($t['name'] === SAMPLE_NAME): ?>
<div class="card" id="guide">
  <h2>Try everything in this sample</h2>
  <p class="muted">The teams, players and payments are made up. Your other auctions are not touched.</p>
  <ol class="try">
    <li>In <?= $link('control', 'Live auction') ?>, press Next player, click teams to bid, then press SOLD. Also try Undo bid and UNSOLD.</li>
    <li>There, press Open big screen and put that window beside this one. It follows every bid.</li>
    <li>Type 50L in Next bid. The team buttons turn grey, because no team has that much.</li>
    <li>Press Bring back unsold to auction the unsold players again.</li>
    <li>In <?= $link('teams', 'Teams') ?>, note a team's PIN. Open the bidding desk from <?= $link('links', 'Links') ?> on a phone, enter the PIN and bid.</li>
    <li>In <?= $link('pending', 'Players') ?>, approve one waiting payment and mark another as not received. Then open the sign-up link in <?= $link('links', 'Links') ?> and register as a player. It asks for no money.</li>
    <li>Finish the auction, then download or print the squads in <?= $link('results', 'Results') ?>.</li>
  </ol>
  <form method="post" action="<?= e(url('sample.php')) ?>" class="row" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="t" value="<?= $id ?>">
    <button class="btn btn-sm btn-ghost" name="do" value="reset" data-title="Start the sample again?" data-confirm="Everything you did in the sample is cleared." data-ok="Start again" data-bad>Start the sample again</button>
    <button class="btn btn-sm btn-ghost" name="do" value="delete" data-title="Delete the sample auction?" data-confirm="Your other auctions stay." data-ok="Delete" data-bad>Delete the sample</button></form>
</div>
<?php endif; ?>

<?php if ($t['name'] === LEAGUE_NAME): ?>
<div class="card" id="guide">
  <h2>Your IPL-style auction</h2>
  <p class="muted"><?= $nTeams ?> teams, <?= (int)$t['max_squad'] ?> players each, <?= e(money($t['purse'])) ?> per team. All players are made up, and your other auctions are not touched.</p>
  <ol class="try">
    <li>In <?= $link('teams', 'Teams') ?>, ten teams are ready. Press Edit on Team 11, 12 and 13 to give them your own names and logos.</li>
    <li>In <?= $link('control', 'Live auction') ?>, press Next player. Players come up set by set: marquee first, then capped, then uncapped.</li>
    <li>Click teams to bid, or let owners bid from their phones with the PINs in Teams. Each bid goes up by ₹5 L, then ₹10 L from ₹1 Cr, ₹20 L from ₹2 Cr and ₹25 L from ₹5 Cr. Then press SOLD or UNSOLD.</li>
    <li>Press Bring back unsold for the last round.</li>
    <li>In a hurry? Auction the rest automatically, then see all the squads in <?= $link('results', 'Results') ?>.</li>
  </ol>
  <form method="post" action="<?= e(url('sample.php')) ?>" class="row" style="margin-top:14px"><?= csrf_field() ?><input type="hidden" name="kind" value="league"><input type="hidden" name="t" value="<?= $id ?>">
    <?php if ($c['available'] + $c['unsold'] && !$done): ?><button class="btn btn-sm" name="do" value="play" data-title="Auction everyone who is left?" data-confirm="Every player who is left is sold with made-up bids. Players already sold stay with their teams." data-ok="Auction the rest">⚡ Auction the rest automatically</button><?php endif; ?>
    <button class="btn btn-sm btn-ghost" name="do" value="reset" data-title="Start this auction again?" data-confirm="All bids are cleared. Your teams and players stay." data-ok="Start again" data-bad>Start the auction again</button>
    <button class="btn btn-sm btn-ghost" name="do" value="delete" data-title="Delete this practice auction?" data-confirm="Your other auctions stay." data-ok="Delete" data-bad>Delete this auction</button></form>
</div>
<?php endif; ?>

<?php if ($state['teams']): ?>
<div class="card">
  <h2>Money left</h2>
  <div class="table-wrap"><table>
    <tr><th>Team</th><th>Players</th><th>Spent</th><th>Left</th><th>Highest bid allowed</th></tr>
    <?php foreach ($state['teams'] as $tm): ?>
      <tr><td><div class="row" style="flex-wrap:nowrap"><?php if ($tm['logo']): ?><img class="avatar avatar-sq" src="<?= e($tm['logo']) ?>" alt=""><?php else: ?><span class="avatar avatar-sq" style="background:<?= e($tm['color']) ?>;color:#000;font-size:.7rem"><?= e($tm['short_name']) ?></span><?php endif; ?><b><?= e($tm['name']) ?></b></div></td>
        <td><?= $tm['count'] ?> / <?= (int)$t['max_squad'] ?></td><td><?= money($tm['spent']) ?></td><td><?= money($tm['remaining']) ?></td><td><?= money($tm['max_bid']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>
<?php endif; ?>

<details class="card more"><summary>Auction rules</summary><div>
  <table>
    <tr><td class="muted">Money per team</td><td><?= money($t['purse']) ?></td></tr>
    <tr><td class="muted">Starting price</td><td><?= money($t['base_price']) ?></td></tr>
    <tr><td class="muted">Squad size</td><td><?= (int)$t['min_squad'] ?> to <?= (int)$t['max_squad'] ?> players</td></tr>
    <tr><td class="muted">Bid steps</td><td><?php foreach (increment_slabs($t) as $r) echo '<span class="chip">from ' . e(money($r['from'])) . ': +' . e(money($r['step'])) . '</span>'; ?></td></tr>
    <tr><td class="muted">Teams bid from phones</td><td><?= $t['mobile_bidding'] ? 'On' : 'Off' ?></td></tr>
    <tr><td class="muted">Player sign-up</td><td><?= $t['reg_open'] ? 'Open' : 'Closed' ?></td></tr>
  </table>
  <p style="margin-bottom:0"><a href="<?= e($page('settings')) ?>">Change in Settings</a></p></div></details>
<?php page_footer();
