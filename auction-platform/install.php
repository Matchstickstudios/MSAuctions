<?php
/**
 * Installer: creates the database tables from install.sql, or updates them after an upgrade.
 * Visit /install.php once after editing config.php, then DELETE this file from the server.
 */
require __DIR__ . '/config.php';
require __DIR__ . '/includes/schema.php';
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"><title>Installer</title><link rel="stylesheet" href="assets/style.css"></head>';
echo '<body><main class="wrap" style="max-width:640px"><div class="card"><img src="assets/logo.svg" alt="" style="height:46px;margin-bottom:14px"><h1>Installer</h1>';
try {
    $server = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    try {
        $pdo = new PDO($server . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opts); // shared hosting: the database already exists
    } catch (PDOException $ex) {
        if ((int)$ex->getCode() !== 1049) throw $ex; // 1049 = no such database: create it if this user may
        $pdo = new PDO($server, DB_USER, DB_PASS, $opts);
        $pdo->exec('CREATE DATABASE `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . str_replace('`', '', DB_NAME) . '`');
    }
    $exists = $pdo->query("SHOW TABLES LIKE 'tournaments'")->fetch();
    $sql = file_get_contents(__DIR__ . '/install.sql'); // only creates tables that are missing
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/--.*$/m', '', $sql)))) as $stmt) $pdo->exec($stmt);
    $added = upgrade_schema($pdo);
    echo $exists ? '<p>✅ Tables already exist. ' . ($added ? 'Updated for this version.' : 'Nothing to do.') . '</p>' : '<p>✅ Database tables created.</p>';
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    echo is_writable(UPLOAD_DIR) ? '<p>✅ uploads/ folder is writable.</p>' : '<p>⚠️ uploads/ folder is not writable. Set its permission to 755.</p>';
    echo '<p><b>Now delete install.php from the server</b>, then <a href="index.php">open the site</a>.</p>';
} catch (PDOException $ex) {
    echo '<p>❌ Could not connect to MySQL: ' . htmlspecialchars($ex->getMessage()) . '</p><p>Check the database settings in config.php.</p>';
}
