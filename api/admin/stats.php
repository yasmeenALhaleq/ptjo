<?php
/**
 * PTjo — Admin: platform overview
 * GET /api/admin/stats.php
 * Returns headline numbers, the "needs attention" counters, a 14-day sign-up
 * series and the 10 most recent audit entries for the Overview tab.
 */

require_once __DIR__ . '/_lib.php';

only_method('GET');
admin_guard();
$pdo = db();

// ── Users ────────────────────────────────────────────────────────────────────
$users = ['total' => 0, 'customer' => 0, 'hacker' => 0, 'admin' => 0, 'suspended' => 0, 'new_7d' => 0];
foreach ($pdo->query('SELECT role, COUNT(*) AS c, COALESCE(SUM(is_active = 0), 0) AS s FROM users GROUP BY role') as $r) {
    $users[$r['role']]  = (int)$r['c'];
    $users['total']    += (int)$r['c'];
    $users['suspended'] += (int)$r['s'];
}
$users['new_7d'] = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE created_at >= (NOW() - INTERVAL 7 DAY)')->fetchColumn();

// ── Bounties ─────────────────────────────────────────────────────────────────
$bounties = ['open' => 0, 'assigned' => 0, 'cancelled' => 0, 'completed' => 0, 'open_value' => 0.0];
foreach ($pdo->query('SELECT status, COUNT(*) AS c, COALESCE(SUM(price_amount), 0) AS v FROM bounty_requests GROUP BY status') as $r) {
    $bounties[$r['status']] = (int)$r['c'];
    if ($r['status'] === 'open') $bounties['open_value'] = (float)$r['v'];
}

// ── Engagements ──────────────────────────────────────────────────────────────
$engagements = ['pending' => 0, 'accepted' => 0, 'in_progress' => 0, 'completed' => 0, 'declined' => 0, 'cancelled' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM engagements GROUP BY status') as $r) {
    $engagements[$r['status']] = (int)$r['c'];
}

// ── Reports ──────────────────────────────────────────────────────────────────
$reportStatus = ['submitted' => 0, 'under_review' => 0, 'edit_requested' => 0, 'approved' => 0, 'paid' => 0, 'rejected' => 0, 'archived' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM vulnerability_reports GROUP BY status') as $r) {
    $reportStatus[$r['status']] = (int)$r['c'];
}
$severity = [];
foreach ($pdo->query('SELECT severity_label, COUNT(*) AS c FROM vulnerability_reports GROUP BY severity_label') as $r) {
    $severity[$r['severity_label']] = (int)$r['c'];
}

// ── Inbox ────────────────────────────────────────────────────────────────────
$newMessages = (int)$pdo->query("SELECT COUNT(*) FROM contact_requests WHERE status = 'new'")->fetchColumn();

// ── Sign-ups, last 14 days (day boundaries come from the DB clock) ───────────
$today  = (string)$pdo->query('SELECT CURDATE()')->fetchColumn();
$series = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime($today . ' -' . $i . ' day'));
    $series[$d] = ['date' => $d, 'customer' => 0, 'hacker' => 0];
}
$st = $pdo->query(
    "SELECT DATE(created_at) AS d, role, COUNT(*) AS c
     FROM users
     WHERE created_at >= (CURDATE() - INTERVAL 13 DAY) AND role IN ('customer','hacker')
     GROUP BY DATE(created_at), role"
);
foreach ($st as $r) {
    if (isset($series[$r['d']])) $series[$r['d']][$r['role']] = (int)$r['c'];
}

// ── Recent activity ──────────────────────────────────────────────────────────
$recent = $pdo->query(
    'SELECT a.id, a.action, a.entity_table, a.entity_id, a.created_at, u.email AS actor_email
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.actor_user_id
     ORDER BY a.id DESC
     LIMIT 10'
)->fetchAll();

json_ok([
    'users'       => $users,
    'bounties'    => $bounties,
    'engagements' => $engagements,
    'reports'     => [
        'by_status'    => $reportStatus,
        'by_severity'  => $severity,
        'needs_review' => $reportStatus['submitted'] + $reportStatus['under_review'] + $reportStatus['edit_requested'],
    ],
    'money'        => money_summary($pdo),
    'new_messages' => $newMessages,
    'signups'      => array_values($series),
    'recent'       => $recent,
]);
