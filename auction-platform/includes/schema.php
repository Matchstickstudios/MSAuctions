<?php
/** Adds anything newer versions need to an existing database. Safe to run again. Called by install.php. */
function upgrade_schema(PDO $pdo): int {
    $done = 0;
    $has = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    foreach ([
        ['pay_status', "ENUM('none','unpaid','submitted','verified','rejected') NOT NULL DEFAULT 'none' AFTER payment_ref"],
        ['reg_token', 'CHAR(32) NULL UNIQUE AFTER pay_status'],
        ['fee_due', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER reg_token'],
        ['fee_qr_id', 'VARCHAR(40) NULL AFTER fee_due'],
        ['pay_tries', 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER fee_qr_id'],
        ['pay_last_try', 'DATETIME NULL AFTER pay_tries'],
        ['pay_proof', 'VARCHAR(255) NULL AFTER pay_last_try'],
        ['pay_note', 'VARCHAR(200) NULL AFTER pay_proof'],
        ['archived_from', 'VARCHAR(12) NULL AFTER status'],
        ['is_icon', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER archived_from'],
    ] as [$col, $def]) {
        $has->execute(['players', $col]);
        if (!$has->fetchColumn()) { $pdo->exec("ALTER TABLE players ADD COLUMN $col $def"); $done++; }
    }
    $type = $pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'players' AND column_name = 'pay_status'")->fetchColumn();
    if (strpos((string)$type, 'rejected') === false) { $pdo->exec("ALTER TABLE players MODIFY pay_status ENUM('none','unpaid','submitted','verified','rejected') NOT NULL DEFAULT 'none'"); $done++; }
    $type = $pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'players' AND column_name = 'status'")->fetchColumn();
    if (strpos((string)$type, 'archived') === false) { $pdo->exec("ALTER TABLE players MODIFY status ENUM('pending','available','sold','unsold','archived') NOT NULL DEFAULT 'available'"); $done++; }
    return $done;
}
