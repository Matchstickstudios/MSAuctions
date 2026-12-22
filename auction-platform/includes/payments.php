<?php
/**
 * Registration fee payments.
 *
 * With Razorpay keys in config.php: each auction gets a fixed-amount QR code, and a player's Payment ID is
 * checked with Razorpay before the player joins the list.
 * Without keys: players see a plain UPI QR for the organiser's UPI ID. No service can check those payments,
 * so players add a screenshot and the organiser approves the payment or marks it not received.
 */

/** Problem with the payment service itself, not with the player's payment. */
class PaymentServiceError extends RuntimeException {}

function gateway_ready(): bool {
    return defined('RAZORPAY_KEY_ID') && defined('RAZORPAY_KEY_SECRET') && RAZORPAY_KEY_ID !== '' && RAZORPAY_KEY_SECRET !== '';
}

function razorpay(string $method, string $path, ?array $body = null): array {
    if (!function_exists('curl_init')) throw new PaymentServiceError('The PHP curl extension is not installed on this server.');
    $ch = curl_init((defined('RAZORPAY_API') ? RAZORPAY_API : 'https://api.razorpay.com/v1') . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_USERPWD => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15]);
    if ($body !== null) curl_setopt_array($ch, [CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $json = is_string($res) ? json_decode($res, true) : null;
    if ($code !== 200 || !is_array($json)) {
        $why = $json['error']['description'] ?? ($res === false ? curl_error($ch) : "HTTP $code");
        error_log("Razorpay $method $path failed: $why");
        throw new PaymentServiceError((string)$why);
    }
    return $json;
}

/** The auction's QR code for its current fee, created at Razorpay the first time it is needed. */
function fee_qr(array $t): array {
    $find = db()->prepare('SELECT * FROM fee_qrs WHERE tournament_id = ? AND amount = ? AND key_id = ? ORDER BY created_at DESC LIMIT 1');
    $args = [$t['id'], $t['reg_fee'], RAZORPAY_KEY_ID];
    $find->execute($args);
    if ($qr = $find->fetch()) return $qr;
    $lock = 'fee_qr_' . DB_NAME . '_' . (int)$t['id']; // two players arriving together must not create two QR codes
    $st = db()->prepare('SELECT GET_LOCK(?, 20)');
    $st->execute([$lock]);
    if ((int)$st->fetchColumn() !== 1) throw new PaymentServiceError('Busy, please try again.');
    try {
        $find->execute($args);
        if ($qr = $find->fetch()) return $qr;
        $r = razorpay('POST', '/payments/qr_codes', ['type' => 'upi_qr', 'name' => mb_substr($t['name'], 0, 60), 'usage' => 'multiple_use', 'fixed_amount' => true,
            'payment_amount' => (int)$t['reg_fee'] * 100, 'description' => 'Player registration fee', 'notes' => ['auction' => (string)$t['id']]]);
        if (empty($r['id']) || empty($r['image_url'])) throw new PaymentServiceError('Razorpay did not return a QR code.');
        $link = strpos((string)($r['image_content'] ?? ''), 'upi://') === 0 ? $r['image_content'] : null;
        db()->prepare('INSERT INTO fee_qrs (id, tournament_id, amount, key_id, image_url, upi_link) VALUES (?,?,?,?,?,?)')
            ->execute([$r['id'], $t['id'], $t['reg_fee'], RAZORPAY_KEY_ID, $r['image_url'], $link]);
        $find->execute($args);
        return $find->fetch();
    } finally {
        db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

/** UPI payment link for the organiser's own UPI ID (used when there is no gateway). */
function upi_link(array $t, array $p): string {
    return 'upi://pay?' . http_build_query(['pa' => $t['reg_upi'], 'pn' => mb_substr($t['name'], 0, 40), 'am' => $p['fee_due'] . '.00', 'cu' => 'INR',
        'tn' => 'Reg ' . $p['id'] . ' ' . mb_substr($p['name'], 0, 20)], '', '&', PHP_QUERY_RFC3986);
}

/** Find a payment on this QR code by Razorpay payment ID (pay_...) or by the 12-digit UPI reference (UTR). */
function find_qr_payment(string $qrId, string $ref): ?array {
    for ($skip = 0; $skip < 2000; $skip += 100) {
        $items = razorpay('GET', '/payments/qr_codes/' . rawurlencode($qrId) . "/payments?count=100&skip=$skip")['items'] ?? [];
        foreach ($items as $pay) {
            if (hash_equals((string)($pay['id'] ?? ''), $ref) || hash_equals((string)($pay['acquirer_data']['rrn'] ?? ''), $ref)) return $pay;
        }
        if (count($items) < 100) break;
    }
    return null;
}

/** Other people in this auction already registered with this mobile number (unfinished sign-ups don't count). */
function phone_taken(int $tid, string $phone, int $exceptId = 0): bool {
    $st = db()->prepare("SELECT COUNT(*) FROM players WHERE tournament_id = ? AND phone = ? AND id <> ? AND pay_status NOT IN ('unpaid','rejected')");
    $st->execute([$tid, $phone, $exceptId]);
    return $st->fetchColumn() > 0;
}

/**
 * Check the Payment ID a player typed. Returns null when accepted, or a message to show the player.
 * Accepted means: verified and added to the pool (gateway), or saved for the organiser to check (no gateway).
 */
function submit_payment(array $t, array $p, string $ref): ?string {
    $ref = preg_replace('/\s+/', '', $ref);
    $auto = $p['fee_qr_id'] !== null;
    // Checked by hand, both answers are optional. The automatic check cannot work without the ID.
    if ($auto && !preg_match('/^(pay_[A-Za-z0-9]{6,30}|\d{12})$/', $ref)) return 'That does not look like a Payment ID. Enter the 12-digit UPI transaction ID (UTR) shown in your payment app, or the ID starting with pay_.';
    if (!$auto && $ref !== '' && !preg_match('/^\d{12}$/', $ref)) return 'A Payment ID has 12 digits. Correct it, or leave it empty.';
    // One check every 5 seconds, 30 in total, so nobody can guess their way in.
    $slot = db()->prepare("UPDATE players SET pay_tries = pay_tries + 1, pay_last_try = NOW() WHERE id = ? AND pay_status IN ('unpaid','rejected') AND pay_tries < 30 AND (pay_last_try IS NULL OR pay_last_try <= NOW() - INTERVAL 5 SECOND)");
    $slot->execute([$p['id']]);
    if (!$slot->rowCount()) return $p['pay_tries'] >= 30 ? 'Too many attempts. Please contact the organiser.' : 'Please wait a few seconds, then try again.';

    $pay = null;
    if ($auto) {
        if (!gateway_ready()) return 'Payment checking is switched off right now. Your details are saved. Please contact the organiser.';
        try { $pay = find_qr_payment($p['fee_qr_id'], $ref); }
        catch (PaymentServiceError $ex) { return 'We could not reach the payment service. Your details are saved. Please try again in a minute.'; }
        if (!$pay) return 'We could not find this payment. Check the ID. If you paid just now, wait a minute and try again.';
        if ((int)($pay['amount_refunded'] ?? 0) > 0 || ($pay['status'] ?? '') === 'refunded') return 'This payment was refunded, so it cannot be used.';
        if (($pay['status'] ?? '') !== 'captured') return 'This payment is not complete yet. If money left your account, wait a minute and try again.';
        if (($pay['currency'] ?? '') !== 'INR' || (int)$pay['amount'] !== (int)$p['fee_due'] * 100) return 'The amount paid does not match the fee of ' . money($p['fee_due']) . '. Please contact the organiser.';
    }

    $proof = null;
    if (!$auto && ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try { $proof = save_proof(); }
        catch (RuntimeException $ex) { return $ex->getMessage(); }
    }

    $pdo = db();
    $fail = function (?string $msg) use ($pdo, $proof): ?string { $pdo->rollBack(); delete_upload($proof); return $msg; };
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM tournaments WHERE id = ? FOR UPDATE')->execute([$t['id']]);
        $cur = $pdo->prepare('SELECT pay_status FROM players WHERE id = ? FOR UPDATE');
        $cur->execute([$p['id']]);
        if (!in_array($cur->fetchColumn(), ['unpaid', 'rejected'], true)) return $fail(null); // already done in another tab
        if (phone_taken((int)$t['id'], $p['phone'], (int)$p['id'])) return $fail('This mobile number is already registered. Please contact the organiser.');
        // The unique ID stops one payment being used twice, even after a player is deleted.
        if ($ref !== '') $pdo->prepare('INSERT INTO payments (provider_id, tournament_id, player_id, utr, amount) VALUES (?,?,?,?,?)')
            ->execute([$auto ? $pay['id'] : 'upi:' . $t['id'] . ':' . $ref, $t['id'], $p['id'], $auto ? ($pay['acquirer_data']['rrn'] ?? null) : $ref, $p['fee_due']]);
        $pdo->prepare('UPDATE players SET payment_ref = ?, pay_status = ?, status = ?, pay_proof = ?, pay_note = NULL WHERE id = ?')
            ->execute([$ref ?: null, $auto ? 'verified' : 'submitted', $auto ? 'available' : 'pending', $proof ?: $p['pay_proof'], $p['id']]);
        $pdo->prepare('UPDATE tournaments SET state_version = state_version + 1 WHERE id = ?')->execute([$t['id']]);
        $pdo->commit();
        if ($proof) delete_upload($p['pay_proof']); // the screenshot from an earlier try
        return null;
    } catch (PDOException $ex) {
        $fail(null);
        if (($ex->errorInfo[1] ?? 0) === 1062) return 'This Payment ID has already been used. If this is your payment, please contact the organiser.';
        throw $ex;
    }
}

/** Save the payment screenshot. The folder is closed to the public: payment_proof.php shows it to the organiser. */
function save_proof(): string {
    $file = upload_image('proof', 'payments');
    $deny = UPLOAD_DIR . '/payments/.htaccess';
    if (!is_file($deny)) file_put_contents($deny, "Require all denied\n");
    return (string)$file;
}

/** Put waiting players in the auction pool. Returns how many were approved. */
function approve_players(int $tid, array $ids): int {
    $pdo = db();
    $n = 0;
    $pdo->beginTransaction();
    try {
        $get = $pdo->prepare("SELECT * FROM players WHERE id = ? AND tournament_id = ? AND status = 'pending' FOR UPDATE");
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $get->execute([$id, $tid]);
            if (!($p = $get->fetch())) continue;
            $pay = ['submitted' => 'verified', 'unpaid' => 'none'][$p['pay_status']] ?? $p['pay_status'];
            if ($p['pay_status'] === 'rejected' && !$p['payment_ref']) $pay = 'none';
            elseif ($p['pay_status'] === 'rejected') { // the organiser changed their mind: the payment counts if nobody else has used it since
                $ins = $pdo->prepare('INSERT IGNORE INTO payments (provider_id, tournament_id, player_id, utr, amount) VALUES (?,?,?,?,?)');
                $ins->execute(["upi:$tid:" . $p['payment_ref'], $tid, $id, $p['payment_ref'], $p['fee_due']]);
                $pay = $ins->rowCount() ? 'verified' : 'none';
            }
            $pdo->prepare("UPDATE players SET status = 'available', pay_status = ?, pay_note = NULL WHERE id = ?")->execute([$pay, $id]);
            $n++;
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    return $n;
}

/** The organiser could not find the money. The player sees the reason and can send the payment details again. */
function reject_payment(int $tid, int $id, string $note): bool {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("UPDATE players SET pay_status = 'rejected', pay_note = ?, pay_tries = 0, pay_last_try = NULL WHERE id = ? AND tournament_id = ? AND status = 'pending' AND pay_status = 'submitted'");
        $st->execute([mb_substr(trim($note), 0, 200) ?: 'We could not find this payment.', $id, $tid]);
        $ok = $st->rowCount() > 0;
        // Free the ID, so the same or the rightful player can enter it.
        if ($ok) $pdo->prepare("DELETE FROM payments WHERE player_id = ? AND provider_id LIKE 'upi:%'")->execute([$id]);
        $pdo->commit();
        return $ok;
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
}

/** WhatsApp link with a ready message about the player's payment, or '' when there is nothing to tell. */
function player_whatsapp(array $t, array $p): string {
    $num = preg_replace('/\D/', '', (string)$p['phone']);
    if (strlen($num) === 11 && $num[0] === '0') $num = substr($num, 1);
    if (strlen($num) === 10) $num = '91' . $num;
    if (strlen($num) < 11 || !$p['reg_token']) return '';
    $page = abs_url('register_player.php?k=' . $t['public_key'] . '&p=' . $p['reg_token']);
    if ($p['pay_status'] === 'rejected') $msg = "Hi {$p['name']}, your " . money($p['fee_due']) . " payment for {$t['name']} is not approved.\nReason: {$p['pay_note']}\n\nPlease check it and send your payment details again here:\n$page";
    elseif ($p['pay_status'] === 'verified' && $p['status'] === 'available') $msg = "Hi {$p['name']}, your " . money($p['fee_due']) . " payment is approved. You are on the player list for {$t['name']}!";
    else return '';
    return "https://wa.me/$num?text=" . rawurlencode($msg);
}
