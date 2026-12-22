<?php
/** Player form fields shared by the organiser's player form and the public registration form. */

function player_extra_from_post(array $sport): array {
    $extra = [];
    foreach ($sport['fields'] as $key => $f) {
        $v = trim((string)($_POST['x_' . $key] ?? ''));
        if ($v !== '' && in_array($v, $f['options'], true)) $extra[$key] = $v;
    }
    return $extra;
}

function render_player_fields(array $sport, array $p, bool $required = false): void {
    $star = $required ? ' *' : '';
    $req = $required ? 'required' : '';
    $extra = json_decode($p['extra'] ?? '', true) ?: [];
    ?>
    <div class="field"><label>Role<?= $star ?></label>
      <select name="role" <?= $req ?>><option value="">Select role</option>
        <?php foreach ($sport['roles'] as $r): ?><option <?= ($p['role'] ?? '') === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?>
      </select></div>
    <?php foreach ($sport['fields'] as $key => $f): ?>
      <div class="field"><label><?= e($f['label']) ?></label>
        <select name="x_<?= e($key) ?>"><option value="">-</option>
          <?php foreach ($f['options'] as $o): ?><option <?= ($extra[$key] ?? '') === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
        </select></div>
    <?php endforeach; ?>
    <div class="field"><label>Age</label><input type="text" inputmode="numeric" name="age" value="<?= e($p['age'] ?? '') ?>" data-num="2" data-min="5" data-max="99"></div>
    <div class="field"><label>City / Village</label><input type="text" name="city" maxlength="100" value="<?= e($p['city'] ?? '') ?>"></div>
    <div class="field"><label>Mobile<?= $star ?></label><div class="tel"><span aria-hidden="true">+91</span><input type="tel" name="phone" aria-label="Mobile number" inputmode="numeric" data-num="10" data-kind="mobile" <?= $req ?> value="<?= e(ten_digits($p['phone'] ?? '')) ?>"></div></div>
<?php }

/** Role must be one of the sport's roles (or empty). */
function clean_role(array $sport, $role): ?string {
    $role = trim((string)$role);
    return in_array($role, $sport['roles'], true) ? $role : null;
}

function clean_age($age): ?int {
    $a = (int)$age;
    return ($a >= 5 && $a <= 99) ? $a : null;
}
