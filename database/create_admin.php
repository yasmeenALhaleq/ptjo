<?php
/**
 * PTjo — Create (or reset the password of) an admin account.
 *
 * Command line only — it answers 404 if requested through the web server.
 * No admin credentials are stored anywhere in the repository: you choose them here.
 *
 *   Interactive (password is typed hidden):
 *     php database/create_admin.php
 *
 *   Non-interactive (CI, Docker, provisioning scripts):
 *     PTJO_ADMIN_EMAIL=you@example.com PTJO_ADMIN_PASSWORD='...' php database/create_admin.php
 *
 *   No terminal on the host (Hostinger shared hosting)? Run it on your own PC with
 *   --sql: it asks for the e-mail and password, connects to nothing, and prints an
 *   INSERT statement to paste into phpMyAdmin:
 *     php database/create_admin.php --sql
 *
 * Uses the same DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS settings as the
 * site (config/db.php), so point those at the database you want the admin in.
 *
 * XAMPP on Windows:
 *   C:\xampp\php\php.exe database\create_admin.php
 * Docker:
 *   docker compose exec web php database/create_admin.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/db.php';   // DB_* constants (db() itself is not used)

function out(string $s): void { fwrite(STDOUT, $s . PHP_EOL); }
function fail(string $s): never { fwrite(STDERR, 'Error: ' . $s . PHP_EOL); exit(1); }

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

/** Read a line without echoing it. Falls back to visible input with a warning. */
function ask_hidden(string $label): string
{
    fwrite(STDOUT, $label);
    $secret = null;

    if (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
        $ps = 'powershell -NoProfile -Command "$s = Read-Host -AsSecureString; '
            . '$b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($s); '
            . '[Runtime.InteropServices.Marshal]::PtrToStringAuto($b)"';
        $res = shell_exec($ps);
        if (is_string($res)) $secret = rtrim($res, "\r\n");
    } else {
        $stty = shell_exec('stty -g 2>/dev/null');
        if ($stty) {
            shell_exec('stty -echo');
            $line = fgets(STDIN);
            shell_exec('stty ' . trim($stty));
            fwrite(STDOUT, PHP_EOL);
            $secret = $line === false ? '' : rtrim($line, "\r\n");
        }
    }

    if ($secret === null) {
        fwrite(STDOUT, '(could not hide input — it will be visible) ');
        $line   = fgets(STDIN);
        $secret = $line === false ? '' : rtrim($line, "\r\n");
    }
    return $secret;
}

function password_problems(string $pw): array
{
    $p = [];
    if (strlen($pw) < 12)                  $p[] = 'at least 12 characters';
    if (!preg_match('/[A-Z]/', $pw))       $p[] = 'an uppercase letter';
    if (!preg_match('/[a-z]/', $pw))       $p[] = 'a lowercase letter';
    if (!preg_match('/[0-9]/', $pw))       $p[] = 'a digit';
    if (!preg_match('/[^A-Za-z0-9]/', $pw)) $p[] = 'a special character';
    return $p;
}

// --sql: don't touch any database. Print an INSERT statement (with the password
// already hashed) to paste into phpMyAdmin on a host where you have no terminal,
// e.g. Hostinger shared hosting. The password never leaves this machine.
$sqlMode = in_array('--sql', $argv ?? [], true);

// ── Connect ──────────────────────────────────────────────────────────────────
$pdo = null;
if (!$sqlMode) {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET),
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    } catch (PDOException $e) {
        fail('could not connect to database "' . DB_NAME . '" at ' . DB_HOST . ':' . DB_PORT . ' as ' . DB_USER
           . ' — ' . $e->getMessage() . PHP_EOL
           . 'Start MySQL, import database/schema.mysql.sql, or set DB_HOST / DB_PORT / DB_NAME / DB_USER / DB_PASS'
           . ' (or config/db.local.php).');
    }
}

// ── Collect input ────────────────────────────────────────────────────────────
$envEmail = getenv('PTJO_ADMIN_EMAIL');
$envPass  = getenv('PTJO_ADMIN_PASSWORD');
$batch    = ($envEmail !== false && $envEmail !== '' && $envPass !== false && $envPass !== '');

$email = $batch ? trim($envEmail) : ask('Admin e-mail: ');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('that is not a valid e-mail address.');

$existing = false;
if ($pdo) {
    $st = $pdo->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $existing = $st->fetch();
}

if ($existing && $existing['role'] !== 'admin') {
    fail($email . ' is already registered as a ' . $existing['role'] . '. Use a different e-mail for the admin.');
}
if ($existing && !$batch) {
    $yn = strtolower(ask('An admin with this e-mail already exists. Reset its password? [y/N] '));
    if ($yn !== 'y' && $yn !== 'yes') { out('Nothing changed.'); exit(0); }
}

if ($batch) {
    $password = $envPass;
} else {
    $password = ask_hidden('Password (12+ chars, upper, lower, digit, symbol): ');
    $confirm  = ask_hidden('Repeat password: ');
    if ($password !== $confirm) fail('the two passwords do not match.');
}

$problems = password_problems($password);
if ($problems) fail('the password needs ' . implode(', ', $problems) . '.');

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

if ($sqlMode) {
    $q = fn(string $s): string => "'" . str_replace(['\\', "'"], ['\\\\', "''"], $s) . "'";
    out('');
    out('-- Paste into phpMyAdmin → your database → SQL tab, then press Go.');
    out('-- Creates the admin account (the password is stored only as a bcrypt hash).');
    out('INSERT INTO users (email, password_hash, role, is_active)');
    out('VALUES (' . $q($email) . ', ' . $q($hash) . ", 'admin', 1);");
    out('');
    out('-- To reset the password of an admin that already exists, use this instead:');
    out('-- UPDATE users SET password_hash = ' . $q($hash) . ', is_active = 1 WHERE email = ' . $q($email) . " AND role = 'admin';");
    exit(0);
}

// ── Write ────────────────────────────────────────────────────────────────────
if ($existing) {
    $pdo->prepare('UPDATE users SET password_hash = ?, is_active = 1 WHERE id = ?')->execute([$hash, $existing['id']]);
    $id = $existing['id'];
    out('Password updated for admin ' . $email . '.');
} else {
    $pdo->prepare("INSERT INTO users (email, password_hash, role, is_active) VALUES (?, ?, 'admin', 1)")
        ->execute([$email, $hash]);
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $id = $st->fetchColumn();
    out('Admin account created for ' . $email . '.');
}

try {
    $pdo->prepare(
        "INSERT INTO audit_log (actor_user_id, action, entity_table, entity_id, new_data)
         VALUES (NULL, ?, 'users', ?, ?)"
    )->execute([$existing ? 'cli_admin_password_reset' : 'cli_admin_created', $id, json_encode(['email' => $email])]);
} catch (Throwable $e) {
    // The audit table is optional for this script.
}

out('Sign in at LogIn/Login.html — you will land on AD_Page/AD.html.');
