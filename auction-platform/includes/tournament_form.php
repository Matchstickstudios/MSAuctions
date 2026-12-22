<?php
/** Shared by tournament_new.php and tournament_edit.php. */

function tournament_defaults(): array {
    return ['name' => '', 'sport' => 'cricket', 'venue' => '', 'auction_date' => '', 'logo' => null,
        'purse' => 100000, 'base_price' => 1000, 'min_squad' => 11, 'max_squad' => 15,
        'increments' => json_encode([['from' => 0, 'step' => 500], ['from' => 5000, 'step' => 1000], ['from' => 20000, 'step' => 2500]]),
        'reg_open' => 0, 'reg_fee' => 0, 'reg_upi' => '', 'mobile_bidding' => 0];
}

/** Validate POST into a data array. Returns [data, error|null]. */
function tournament_from_post(array $old): array {
    $d = [
        'name' => trim($_POST['name'] ?? ''),
        'sport' => $_POST['sport'] ?? 'cricket',
        'venue' => trim($_POST['venue'] ?? ''),
        'auction_date' => $_POST['auction_date'] ?? '',
        'purse' => parse_amount($_POST['purse'] ?? ''),
        'base_price' => parse_amount($_POST['base_price'] ?? ''),
        'min_squad' => (int)($_POST['min_squad'] ?? 0),
        'max_squad' => (int)($_POST['max_squad'] ?? 0),
        'reg_open' => empty($_POST['reg_open']) ? 0 : 1,
        'reg_fee' => parse_amount($_POST['reg_fee'] ?? 0),
        'reg_upi' => trim($_POST['reg_upi'] ?? ''),
        'mobile_bidding' => empty($_POST['mobile_bidding']) ? 0 : 1,
        'logo' => $old['logo'] ?? null,
    ];
    $slabs = [];
    foreach ((array)($_POST['inc_from'] ?? []) as $i => $from) {
        $step = parse_amount($_POST['inc_step'][$i] ?? '');
        if ($step > 0 && trim((string)$from) !== '') $slabs[] = ['from' => parse_amount($from), 'step' => $step];
    }
    usort($slabs, fn($a, $b) => $a['from'] <=> $b['from']);
    $d['increments'] = json_encode($slabs);

    $sp = sports();
    if ($d['name'] === '' || mb_strlen($d['name']) > 150) return [$d, 'Please enter the tournament name.'];
    if (!isset($sp[$d['sport']]) || !$sp[$d['sport']]['enabled']) return [$d, 'Please choose a sport.'];
    if ($d['auction_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['auction_date'])) return [$d, 'Invalid date.'];
    if ($d['purse'] <= 0) return [$d, 'Team purse must be more than zero.'];
    if ($d['base_price'] <= 0) return [$d, 'Base price must be more than zero.'];
    if ($d['min_squad'] < 1 || $d['max_squad'] < $d['min_squad'] || $d['max_squad'] > 100) return [$d, 'Squad size: minimum must be at least 1 and maximum must be at least the minimum (max 100).'];
    if ($d['base_price'] * $d['min_squad'] > $d['purse']) return [$d, 'The purse is too small: ' . $d['min_squad'] . ' players at base price ' . money($d['base_price']) . ' cost more than ' . money($d['purse']) . '.'];
    if ($d['reg_upi'] !== '' && !preg_match('/^[A-Za-z0-9._-]{2,}@[A-Za-z][A-Za-z0-9.]+$/', $d['reg_upi'])) return [$d, 'That UPI ID does not look right. It should be like name@bank.'];
    if ($d['reg_open'] && $d['reg_fee'] > 0 && $d['reg_upi'] === '' && !gateway_ready()) return [$d, 'Enter the UPI ID that should receive the registration fee.'];
    if (!$slabs) return [$d, 'Add at least one bid step (under More options).'];
    try {
        $logo = upload_image('logo', 'logos');
        if ($logo) { delete_upload($d['logo']); $d['logo'] = $logo; }
    } catch (RuntimeException $ex) { return [$d, $ex->getMessage()]; }
    return [$d, null];
}

/** $settings: '' for a new auction, 'edit' on the settings page, 'failed' when the form came back with an error. */
function render_tournament_form(array $t, string $submitLabel, string $settings = ''): void {
    $slabs = json_decode($t['increments'] ?? '', true) ?: [];
    while (count($slabs) < 5) $slabs[] = ['from' => '', 'step' => ''];
    ?>
<form method="post" enctype="multipart/form-data" class="card"<?= $settings ? ' data-settings="' . $settings . '"' : '' ?>>
  <?= csrf_field() ?>
  <fieldset>
    <legend>Tournament</legend>
    <div class="fields">
      <div class="field" style="grid-column:1/-1"><label>Tournament name *</label><input type="text" name="name" value="<?= e($t['name']) ?>" required maxlength="150" placeholder="e.g. Village Premier League 2027"></div>
      <div class="field"><label>Auction date</label><input type="date" name="auction_date" value="<?= e($t['auction_date']) ?>"></div>
      <div class="field"><label>Venue</label><input type="text" name="venue" value="<?= e($t['venue']) ?>" maxlength="150"></div>
    </div>
  </fieldset>

  <fieldset>
    <legend>Money and squad size</legend>
    <div class="fields">
      <div class="field"><label>Money each team can spend *</label><input type="text" name="purse" data-amt value="<?= e($t['purse']) ?>" required><div class="hint">You can type 1000000, 10L or 1Cr.</div></div>
      <div class="field"><label>Starting price of a player *</label><input type="text" name="base_price" data-amt value="<?= e($t['base_price']) ?>" required><div class="hint">You can change it for one category or one player.</div></div>
      <div class="field"><label>Fewest players in a team *</label><input type="text" inputmode="numeric" name="min_squad" value="<?= e($t['min_squad']) ?>" data-num="3" data-min="1" data-max="100" required><div class="hint">Teams must keep enough money to reach this many players.</div></div>
      <div class="field"><label>Most players in a team *</label><input type="text" inputmode="numeric" name="max_squad" value="<?= e($t['max_squad']) ?>" data-num="3" data-min="1" data-max="100" required></div>
    </div>
  </fieldset>

  <details class="more"><summary>More options: bid steps, phone bidding, sign-up fee, logo</summary><div>
  <fieldset>
    <legend>Bid steps</legend>
    <p class="muted small" style="margin-top:0">How much each new bid adds. Example: from ₹0 add ₹5,000; once the bid reaches ₹50,000 add ₹10,000.</p>
    <?php foreach ($slabs as $s): ?>
      <div class="row" style="margin-bottom:8px">
        <span class="muted small" style="width:110px">When bid reaches</span>
        <input type="text" name="inc_from[]" data-amt value="<?= e($s['from']) ?>" style="max-width:160px" placeholder="0">
        <span class="muted small">add</span>
        <input type="text" name="inc_step[]" data-amt value="<?= e($s['step']) ?>" style="max-width:160px" placeholder="5000">
      </div>
    <?php endforeach; ?>
    <div class="hint">Leave a row empty to skip it.</div>
  </fieldset>

  <fieldset>
    <legend>Options</legend>
    <div class="field"><label class="check"><input type="checkbox" name="mobile_bidding" value="1" <?= !empty($t['mobile_bidding']) ? 'checked' : '' ?>> Allow team owners to bid from their phones</label></div>
    <div class="field"><label class="check"><input type="checkbox" name="reg_open" value="1" <?= !empty($t['reg_open']) ? 'checked' : '' ?>> Open player self-registration</label></div>
    <div class="fields">
      <div class="field"><label>Registration fee (0 = free)</label><input type="text" name="reg_fee" inputmode="numeric" data-num="6" value="<?= e($t['reg_fee']) ?>"></div>
      <div class="field"><label>UPI ID for the fee</label><input type="text" name="reg_upi" value="<?= e($t['reg_upi']) ?>" maxlength="100" placeholder="name@upi"><div class="hint"><?= gateway_ready() ? 'Not needed: the fee is collected and checked through Razorpay.' : 'Players get a QR code for this UPI ID. You check each payment in your bank app and approve the player.' ?></div></div>
    </div>
  </fieldset>
  <div class="fields">
      <div class="field"><label>Logo</label><input type="file" name="logo" accept="image/*">
        <?php if (!empty($t['logo'])): ?><div class="hint"><img src="<?= e(url($t['logo'])) ?>" alt="" style="height:32px;vertical-align:middle"> Current logo. Upload a new one to replace it.</div><?php endif; ?></div>
      <div class="field"><label>Sport</label>
        <select name="sport">
          <?php foreach (sports() as $k => $s): ?>
            <option value="<?= e($k) ?>" <?= $t['sport'] === $k ? 'selected' : '' ?> <?= $s['enabled'] ? '' : 'disabled' ?>><?= $s['icon'] . ' ' . e($s['name']) . ($s['enabled'] ? '' : ' (coming soon)') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div></details>
  <?php if ($settings): ?><div class="savebar"><span role="status"></span><button type="button" class="btn btn-lg btn-ghost" data-undo-edit>Undo changes</button><button class="btn btn-lg"><?= e($submitLabel) ?></button></div>
  <?php else: ?><button class="btn btn-lg"><?= e($submitLabel) ?></button><?php endif; ?>
</form>
<?php }
