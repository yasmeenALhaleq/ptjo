<?php
/**
 * PTjo — Admin: users
 *
 * GET  /api/admin/users.php?q=&role=&status=&page=&per=   → paged list
 * GET  /api/admin/users.php?id=<uuid>                      → one user (profile, wallet, stats, activity)
 * POST /api/admin/users.php  { user_id, action: "suspend"|"activate", reason? }
 *
 * Suspending sets users.is_active = 0. CheckLogin.php refuses suspended accounts
 * and config/auth.php drops the session of an already-logged-in suspended user
 * on their next request. Admin accounts can't be suspended here (and nobody can
 * suspend themselves), so the platform can't be locked out from the dashboard.
 */

require_once __DIR__ . '/_lib.php';

$method = only_method('GET', 'POST');
$pdo    = db();

// ── POST: suspend / activate ─────────────────────────────────────────────────
if ($method === 'POST') {
    $me     = admin_guard(true);
    $body   = json_input();
    $userId = body_str($body, 'user_id', 36);
    $action = body_str($body, 'action', 20);
    $reason = body_str($body, 'reason', 500);

    if (!is_uuid($userId))                                   json_error('A valid user_id is required.');
    if (!in_array($action, ['suspend', 'activate'], true))   json_error('action must be suspend or activate.');
    if ($userId === $me['id'])                               json_error('You cannot change your own account status.', 403);

    $st = $pdo->prepare('SELECT id, email, role, is_active FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    $target = $st->fetch();
    if (!$target)                      json_error('User not found.', 404);
    if ($target['role'] === 'admin')   json_error('Admin accounts are managed outside the dashboard.', 403);

    $newActive = $action === 'activate' ? 1 : 0;
    if ((int)$target['is_active'] === $newActive) {
        json_error($newActive ? 'This account is already active.' : 'This account is already suspended.');
    }

    $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newActive, $userId]);

    audit(
        $newActive ? 'admin_activate_user' : 'admin_suspend_user',
        'users', $userId,
        ['is_active' => (int)$target['is_active']],
        ['is_active' => $newActive, 'reason' => $reason, 'email' => $target['email']]
    );

    json_ok(['user_id' => $userId, 'is_active' => (bool)$newActive]);
}

// ── GET ──────────────────────────────────────────────────────────────────────
admin_guard();

$id = trim((string)($_GET['id'] ?? ''));
if ($id !== '') {
    if (!is_uuid($id)) json_error('Invalid id.');

    $st = $pdo->prepare(
        'SELECT id, email, role, is_active, email_verified_at, last_login_at, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $st->execute([$id]);
    $user = $st->fetch();
    if (!$user) json_error('User not found.', 404);
    $user['is_active'] = (bool)$user['is_active'];

    $profile = null;
    $stats   = [];
    $wallet  = null;

    if ($user['role'] === 'hacker') {
        $st = $pdo->prepare(
            'SELECT handle, display_name, professional_title, bio, location, years_experience,
                    hourly_rate_usd, linkedin_url, github_url, portfolio_url, phone_e164, avatar_url
             FROM hacker_profiles WHERE user_id = ?'
        );
        $st->execute([$id]);
        $profile = $st->fetch() ?: null;
        if ($profile) {
            $profile['skills'] = array_column(
                $pdo->query('SELECT skill_code FROM hacker_skills WHERE hacker_id = ' . $pdo->quote($id))->fetchAll(),
                'skill_code'
            );
        }
        $stats = [
            'applications' => (int)scalar($pdo, 'SELECT COUNT(*) FROM hacker_applications WHERE hacker_id = ?', [$id]),
            'engagements'  => (int)scalar($pdo, 'SELECT COUNT(*) FROM engagements WHERE hacker_id = ?', [$id]),
            'jobs_done'    => (int)scalar($pdo, "SELECT COUNT(*) FROM engagements WHERE hacker_id = ? AND status = 'completed'", [$id]),
            'reports'      => (int)scalar($pdo, 'SELECT COUNT(*) FROM vulnerability_reports WHERE hacker_id = ?', [$id]),
            'earned'       => (float)scalar($pdo, "SELECT COALESCE(SUM(agreed_price_usd), 0) FROM engagements WHERE hacker_id = ? AND status = 'completed'", [$id]),
            'avg_rating'   => scalar($pdo, 'SELECT ROUND(AVG(rating), 2) FROM reviews WHERE hacker_id = ?', [$id]),
            'review_count' => (int)scalar($pdo, 'SELECT COUNT(*) FROM reviews WHERE hacker_id = ?', [$id]),
        ];
        $w = $pdo->prepare("SELECT balance, currency FROM wallets WHERE user_id = ? AND type = 'hacker' LIMIT 1");
        $w->execute([$id]);
        $wallet = $w->fetch() ?: null;
    } elseif ($user['role'] === 'customer') {
        $st = $pdo->prepare(
            'SELECT display_name, company_name, phone_e164, avatar_url FROM customer_profiles WHERE user_id = ?'
        );
        $st->execute([$id]);
        $profile = $st->fetch() ?: null;
        $stats = [
            'bounties'    => (int)scalar($pdo, 'SELECT COUNT(*) FROM bounty_requests WHERE customer_id = ?', [$id]),
            'open'        => (int)scalar($pdo, "SELECT COUNT(*) FROM bounty_requests WHERE customer_id = ? AND status = 'open'", [$id]),
            'engagements' => (int)scalar($pdo, 'SELECT COUNT(*) FROM engagements WHERE customer_id = ?', [$id]),
            'reports'     => (int)scalar($pdo, 'SELECT COUNT(*) FROM vulnerability_reports WHERE customer_id = ?', [$id]),
            'spent'       => (float)scalar($pdo, "SELECT COALESCE(SUM(agreed_price_usd), 0) FROM engagements WHERE customer_id = ? AND status = 'completed'", [$id]),
        ];
        $w = $pdo->prepare("SELECT balance, currency FROM wallets WHERE user_id = ? AND type = 'customer' LIMIT 1");
        $w->execute([$id]);
        $wallet = $w->fetch() ?: null;
    }

    $st = $pdo->prepare(
        'SELECT action, entity_table, created_at FROM audit_log
         WHERE actor_user_id = ? ORDER BY id DESC LIMIT 8'
    );
    $st->execute([$id]);

    json_ok([
        'user'     => $user,
        'profile'  => $profile,
        'stats'    => $stats,
        'wallet'   => $wallet,
        'activity' => $st->fetchAll(),
    ]);
}

// List
[$page, $per, $offset] = page_params(20);
$q      = trim((string)($_GET['q'] ?? ''));
$role   = (string)($_GET['role'] ?? '');
$status = (string)($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($q !== '') {
    $like = like_term($q);
    $where[] = '(u.email LIKE ? OR hp.display_name LIKE ? OR hp.handle LIKE ? OR cp.display_name LIKE ? OR cp.company_name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($role, ['customer', 'hacker', 'admin'], true)) {
    $where[] = 'u.role = ?';
    $params[] = $role;
}
if ($status === 'active')         $where[] = 'u.is_active = 1';
elseif ($status === 'suspended')  $where[] = 'u.is_active = 0';
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$from = "FROM users u
         LEFT JOIN hacker_profiles   hp ON hp.user_id = u.id
         LEFT JOIN customer_profiles cp ON cp.user_id = u.id
         LEFT JOIN wallets w ON w.user_id = u.id AND w.type = IF(u.role = 'hacker', 'hacker', 'customer')";

$st = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT u.id, u.email, u.role, u.is_active, u.created_at, u.last_login_at,
            COALESCE(hp.display_name, cp.display_name) AS display_name,
            hp.handle, cp.company_name, w.balance AS wallet_balance
     $from $whereSql
     ORDER BY u.created_at DESC, u.email ASC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);
$rows = $st->fetchAll();
foreach ($rows as &$r) {
    $r['is_active'] = (bool)$r['is_active'];
}
unset($r);

json_ok(paged($rows, $total, $page, $per));
