<?php
/**
 * Auction engine: bid increments, purse rules, and every live-auction action.
 * All state changes run inside a transaction that locks the tournament row,
 * so two bids arriving at the same moment can never both win.
 */

/** Increment slabs, sorted: [['from' => 0, 'step' => 10000], ['from' => 100000, 'step' => 25000], ...] */
function increment_slabs(array $t): array {
    $s = json_decode($t['increments'] ?? '', true);
    if (!is_array($s) || !$s) $s = [['from' => 0, 'step' => max(1, (int)round($t['base_price'] / 10))]];
    $s = array_values(array_filter($s, fn($r) => isset($r['from'], $r['step']) && (int)$r['step'] > 0));
    usort($s, fn($a, $b) => $a['from'] <=> $b['from']);
    return $s ?: [['from' => 0, 'step' => 1000]];
}

function step_for(array $t, int $amount): int {
    $step = 0;
    foreach (increment_slabs($t) as $r) { if ($amount >= (int)$r['from']) $step = (int)$r['step']; }
    return $step ?: (int)increment_slabs($t)[0]['step'];
}

/** The amount the next bid must be: base price if nobody has bid yet, otherwise current + increment. */
function next_bid_amount(array $t): int {
    if (!$t['current_team_id']) return (int)$t['current_bid'];
    return (int)$t['current_bid'] + step_for($t, (int)$t['current_bid']);
}

/** Per-team purse and squad numbers, keyed by team id. */
function team_stats(PDO $pdo, array $t): array {
    $st = $pdo->prepare('SELECT tm.id, tm.name, tm.short_name, tm.color, tm.logo, tm.owner_name,
            COUNT(p.id) AS cnt, COALESCE(SUM(p.sold_price), 0) AS spent
        FROM teams tm LEFT JOIN players p ON p.team_id = tm.id AND p.status = "sold"
        WHERE tm.tournament_id = ? GROUP BY tm.id ORDER BY tm.id');
    $st->execute([$t['id']]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $cnt = (int)$r['cnt'];
        $remaining = (int)$t['purse'] - (int)$r['spent'];
        $r['cnt'] = $cnt;
        $r['spent'] = (int)$r['spent'];
        $r['remaining'] = $remaining;
        $r['max_bid'] = max_bid_for($t, $cnt, $remaining);
        $r['slots_left'] = max(0, (int)$t['max_squad'] - $cnt);
        $out[(int)$r['id']] = $r;
    }
    return $out;
}

/**
 * Highest bid a team may place: it must keep enough money to buy the
 * remaining minimum squad at base price, and it cannot exceed the max squad.
 */
function max_bid_for(array $t, int $count, int $remaining): int {
    if ($count >= (int)$t['max_squad']) return 0;
    $reserve = max(0, (int)$t['min_squad'] - $count - 1) * (int)$t['base_price'];
    return max(0, $remaining - $reserve);
}

class AuctionError extends RuntimeException {}

/**
 * Run one live-auction action. $source is 'admin' (control room) or 'mobile' (team desk).
 * Returns a short message on success; throws AuctionError with a user-facing message otherwise.
 */
function auction_action(PDO $pdo, int $tid, string $action, array $p = [], string $source = 'admin', ?int $actingTeam = null): string {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM tournaments WHERE id = ? FOR UPDATE');
        $st->execute([$tid]);
        $t = $st->fetch();
        if (!$t) throw new AuctionError('Tournament not found.');
        if ($t['status'] === 'finished' && !in_array($action, ['reopen'], true)) throw new AuctionError('This auction is finished. Reopen it to make changes.');

        $msg = auction_do($pdo, $t, $action, $p, $source, $actingTeam);

        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$tid]);
        $pdo->commit();
        return $msg;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function auction_do(PDO $pdo, array $t, string $action, array $p, string $source, ?int $actingTeam): string {
    $tid = (int)$t['id'];
    $hasLeader = !empty($t['current_team_id']);
    $q = function (string $sql, array $args = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($args); return $s; };

    switch ($action) {
        case 'start': // put a player on the block: player_id | mode=next|random, optional category_id
            if ($t['bid_status'] === 'bidding' && $hasLeader) throw new AuctionError('A bid is active. Mark the current player SOLD or UNSOLD first.');
            $where = 'tournament_id = ? AND status = "available"';
            $args = [$tid];
            if (!empty($p['player_id'])) { $where .= ' AND id = ?'; $args[] = (int)$p['player_id']; }
            if (!empty($p['category_id'])) { $where .= ' AND category_id = ?'; $args[] = (int)$p['category_id']; }
            $order = (($p['mode'] ?? '') === 'random') ? 'RAND()' : '(order_no = 0), order_no, id';
            $player = $q("SELECT * FROM players WHERE $where ORDER BY $order LIMIT 1", $args)->fetch();
            if (!$player) throw new AuctionError('No available players left' . (!empty($p['category_id']) ? ' in this category.' : '.'));
            $q('UPDATE tournaments SET current_player_id = ?, current_bid = ?, current_team_id = NULL, bid_status = "bidding",
                status = IF(status = "setup", "live", status) WHERE id = ?', [$player['id'], $player['base_price'], $tid]);
            return $player['name'] . ' is on the block.';

        case 'bid':
            if ($t['bid_status'] !== 'bidding' || !$t['current_player_id']) throw new AuctionError('No player is up for bidding right now.');
            if ($source === 'mobile' && !$t['mobile_bidding']) throw new AuctionError('Mobile bidding is paused by the auctioneer.');
            $teamId = $source === 'mobile' ? (int)$actingTeam : (int)($p['team_id'] ?? 0);
            $teams = team_stats($pdo, $t);
            if (!isset($teams[$teamId])) throw new AuctionError('Unknown team.');
            if ($hasLeader && (int)$t['current_team_id'] === $teamId) throw new AuctionError($teams[$teamId]['name'] . ' is already the highest bidder.');

            $amount = next_bid_amount($t);
            if (!empty($p['amount']) && $source === 'admin') {
                $custom = (int)$p['amount'];
                $min = $hasLeader ? (int)$t['current_bid'] + 1 : (int)$t['current_bid'];
                if ($custom < $min) throw new AuctionError('Custom bid must be at least ' . money($min) . '.');
                $amount = $custom;
            }
            // Mobile desks send the amount they saw; reject if someone else bid in between.
            if ($source === 'mobile' && isset($p['expect']) && (int)$p['expect'] !== $amount) throw new AuctionError('The price just changed to ' . money($t['current_bid']) . '. Check and bid again.');
            if ($amount > $teams[$teamId]['max_bid']) {
                throw new AuctionError($teams[$teamId]['slots_left'] <= 0
                    ? $teams[$teamId]['name'] . ' squad is full.'
                    : $teams[$teamId]['name'] . ' can bid at most ' . money($teams[$teamId]['max_bid']) . ' (money is kept aside to complete the minimum squad).');
            }
            $q('UPDATE tournaments SET current_bid = ?, current_team_id = ? WHERE id = ?', [$amount, $teamId, $tid]);
            $q('INSERT INTO bids (tournament_id, player_id, team_id, amount, source) VALUES (?,?,?,?,?)', [$tid, $t['current_player_id'], $teamId, $amount, $source]);
            return $teams[$teamId]['name'] . ' bids ' . money($amount);

        case 'undo_bid':
            if ($t['bid_status'] !== 'bidding' || !$hasLeader) throw new AuctionError('There is no bid to undo.');
            $last = $q('SELECT id FROM bids WHERE tournament_id = ? AND player_id = ? ORDER BY id DESC LIMIT 1', [$tid, $t['current_player_id']])->fetch();
            if ($last) $q('DELETE FROM bids WHERE id = ?', [$last['id']]);
            $prev = $q('SELECT team_id, amount FROM bids WHERE tournament_id = ? AND player_id = ? ORDER BY id DESC LIMIT 1', [$tid, $t['current_player_id']])->fetch();
            if ($prev) {
                $q('UPDATE tournaments SET current_bid = ?, current_team_id = ? WHERE id = ?', [$prev['amount'], $prev['team_id'], $tid]);
            } else {
                $base = $q('SELECT base_price FROM players WHERE id = ?', [$t['current_player_id']])->fetchColumn();
                $q('UPDATE tournaments SET current_bid = ?, current_team_id = NULL WHERE id = ?', [(int)$base, $tid]);
            }
            return 'Last bid removed.';

        case 'sold':
            if ($t['bid_status'] !== 'bidding' || !$hasLeader) throw new AuctionError('Nobody has bid yet. Use UNSOLD instead.');
            $q('UPDATE players SET status = "sold", team_id = ?, sold_price = ?, sold_at = NOW() WHERE id = ?', [$t['current_team_id'], $t['current_bid'], $t['current_player_id']]);
            $q('UPDATE tournaments SET bid_status = "sold" WHERE id = ?', [$tid]);
            return 'SOLD for ' . money($t['current_bid']) . '!';

        case 'unsold':
            if ($t['bid_status'] !== 'bidding') throw new AuctionError('No player is up for bidding right now.');
            if ($hasLeader) throw new AuctionError('There is a live bid. Undo the bids first or mark the player SOLD.');
            $q('UPDATE players SET status = "unsold" WHERE id = ?', [$t['current_player_id']]);
            $q('UPDATE tournaments SET bid_status = "unsold" WHERE id = ?', [$tid]);
            return 'Player marked unsold.';

        case 'clear': // take the player off the block without a result
            if ($t['bid_status'] === 'bidding' && $hasLeader) throw new AuctionError('There is a live bid. Undo the bids first.');
            $q('UPDATE tournaments SET current_player_id = NULL, current_team_id = NULL, current_bid = 0, bid_status = "idle" WHERE id = ?', [$tid]);
            return 'Stage cleared.';

        case 'undo_sale': // return a sold/unsold player to the pool
            $pid = (int)($p['player_id'] ?? 0);
            $pl = $q('SELECT * FROM players WHERE id = ? AND tournament_id = ?', [$pid, $tid])->fetch();
            if (!$pl || !in_array($pl['status'], ['sold', 'unsold'], true)) throw new AuctionError('That player is not sold or unsold.');
            if ($pl['is_icon']) throw new AuctionError($pl['name'] . ' is an icon player and was not auctioned.');
            $q('UPDATE players SET status = "available", team_id = NULL, sold_price = NULL, sold_at = NULL WHERE id = ?', [$pid]);
            $q('DELETE FROM bids WHERE player_id = ?', [$pid]);
            if ((int)$t['current_player_id'] === $pid) {
                $q('UPDATE tournaments SET current_player_id = NULL, current_team_id = NULL, current_bid = 0, bid_status = "idle" WHERE id = ?', [$tid]);
            }
            return $pl['name'] . ' is back in the pool.';

        case 'requeue_unsold':
            $n = $q('UPDATE players SET status = "available" WHERE tournament_id = ? AND status = "unsold"', [$tid])->rowCount();
            if ($t['bid_status'] === 'unsold') $q('UPDATE tournaments SET bid_status = "idle", current_player_id = NULL WHERE id = ?', [$tid]);
            return "$n unsold player(s) are back in the pool.";

        case 'mobile':
            $q('UPDATE tournaments SET mobile_bidding = ? WHERE id = ?', [empty($p['on']) ? 0 : 1, $tid]);
            return empty($p['on']) ? 'Mobile bidding paused.' : 'Mobile bidding is on.';

        case 'finish':
            if ($t['bid_status'] === 'bidding' && $hasLeader) throw new AuctionError('Finish the current player first.');
            $q('UPDATE tournaments SET status = "finished", bid_status = "idle", current_player_id = NULL, current_team_id = NULL, mobile_bidding = 0 WHERE id = ?', [$tid]);
            return 'Auction finished.';

        case 'reopen':
            $q('UPDATE tournaments SET status = "live" WHERE id = ?', [$tid]);
            return 'Auction reopened.';
    }
    throw new AuctionError('Unknown action.');
}

/** Read-only live state shared by the control room, projector, overlay and team desks. Never includes PINs. */
function auction_state(PDO $pdo, array $t): array {
    $teams = team_stats($pdo, $t);
    $player = null;
    if ($t['current_player_id']) {
        $st = $pdo->prepare('SELECT p.*, c.name AS category FROM players p LEFT JOIN categories c ON c.id = p.category_id WHERE p.id = ?');
        $st->execute([$t['current_player_id']]);
        if ($r = $st->fetch()) $player = public_player($r);
    }
    $leader = $t['current_team_id'] && isset($teams[(int)$t['current_team_id']]) ? public_team($teams[(int)$t['current_team_id']]) : null;

    $bids = [];
    if ($t['current_player_id']) {
        $st = $pdo->prepare('SELECT b.amount, b.team_id, b.source FROM bids b WHERE b.player_id = ? ORDER BY b.id DESC LIMIT 6');
        $st->execute([$t['current_player_id']]);
        foreach ($st->fetchAll() as $b) $bids[] = ['team_id' => (int)$b['team_id'], 'team' => $teams[(int)$b['team_id']]['name'] ?? '', 'logo' => img_url($teams[(int)$b['team_id']]['logo'] ?? null), 'amount' => (int)$b['amount'], 'source' => $b['source']];
    }

    $st = $pdo->prepare('SELECT status, COUNT(*) n FROM players WHERE tournament_id = ? AND NOT (status = "pending" AND pay_status IN ("unpaid", "rejected")) AND is_icon = 0 GROUP BY status');
    $st->execute([$t['id']]);
    $counts = ['available' => 0, 'sold' => 0, 'unsold' => 0, 'pending' => 0];
    foreach ($st->fetchAll() as $r) $counts[$r['status']] = (int)$r['n'];

    $st = $pdo->prepare('SELECT p.id, p.name, p.role, p.photo, p.sold_price, p.team_id FROM players p WHERE p.tournament_id = ? AND p.status = "sold" AND p.is_icon = 0 ORDER BY p.sold_at DESC, p.id DESC LIMIT 8');
    $st->execute([$t['id']]);
    $recent = [];
    foreach ($st->fetchAll() as $r) $recent[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'role' => $r['role'], 'photo' => img_url($r['photo']), 'price' => (int)$r['sold_price'], 'team' => $teams[(int)$r['team_id']]['short_name'] ?? '', 'logo' => img_url($teams[(int)$r['team_id']]['logo'] ?? null)];

    return [
        'v' => (int)$t['state_version'],
        'tournament' => [
            'name' => $t['name'], 'sport' => $t['sport'], 'icon' => sport($t['sport'])['icon'], 'status' => $t['status'],
            'logo' => img_url($t['logo']), 'purse' => (int)$t['purse'], 'mobile_bidding' => (bool)$t['mobile_bidding'],
            'max_squad' => (int)$t['max_squad'], 'min_squad' => (int)$t['min_squad'],
        ],
        'bid_status' => $t['bid_status'],
        'current_bid' => (int)$t['current_bid'],
        'next_bid' => $t['bid_status'] === 'bidding' ? next_bid_amount($t) : 0,
        'player' => $player,
        'leader' => $leader,
        'bids' => $bids,
        'teams' => array_values(array_map('public_team', $teams)),
        'counts' => $counts,
        'recent' => $recent,
    ];
}

function public_team(array $r): array {
    return ['id' => (int)$r['id'], 'name' => $r['name'], 'short_name' => $r['short_name'], 'color' => $r['color'], 'logo' => img_url($r['logo']),
        'count' => (int)$r['cnt'], 'spent' => (int)$r['spent'], 'remaining' => (int)$r['remaining'], 'max_bid' => (int)$r['max_bid'], 'slots_left' => (int)$r['slots_left']];
}

function public_player(array $r): array {
    $extra = json_decode($r['extra'] ?? '', true) ?: [];
    return ['id' => (int)$r['id'], 'name' => $r['name'], 'role' => $r['role'], 'category' => $r['category'] ?? null, 'age' => $r['age'] ? (int)$r['age'] : null,
        'city' => $r['city'], 'photo' => img_url($r['photo']), 'base_price' => (int)$r['base_price'], 'extra' => array_values(array_filter($extra, fn($v) => is_string($v) && $v !== '' && $v !== 'None')),
        'status' => $r['status'], 'sold_price' => $r['sold_price'] !== null ? (int)$r['sold_price'] : null, 'team_id' => $r['team_id'] ? (int)$r['team_id'] : null];
}
