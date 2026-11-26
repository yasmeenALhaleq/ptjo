<?php
/**
 * PTjo — Admin: vulnerability reports (moderation)
 *
 * GET  /api/admin/reports.php?q=&status=&severity=&page=&per=   → paged list
 * GET  /api/admin/reports.php?id=<uuid>                          → full report + attachments
 * POST /api/admin/reports.php  { report_id, action, note? }
 *        action = "under_review" | "reject" | "archive"
 *
 * Admins moderate; they don't replace the customer's approve / pay flow, so
 * approved and paid reports are read-only here.
 */

require_once __DIR__ . '/_lib.php';

$method = only_method('GET', 'POST');
$pdo    = db();

const REPORT_ACTIONS = [
    // action        => [allowed current statuses, new status, note required?]
    'under_review' => [['submitted', 'edit_requested'],                          'under_review', false],
    'reject'       => [['submitted', 'under_review', 'edit_requested'],           'rejected',     true],
    'archive'      => [['submitted', 'under_review', 'edit_requested', 'rejected'], 'archived',   false],
];

if ($method === 'POST') {
    admin_guard(true);
    $body     = json_input();
    $reportId = body_str($body, 'report_id', 36);
    $action   = body_str($body, 'action', 20);
    $note     = body_str($body, 'note', 1000);

    if (!is_uuid($reportId))                  json_error('A valid report_id is required.');
    if (!isset(REPORT_ACTIONS[$action]))      json_error('Unknown action.');
    [$from, $newStatus, $noteRequired] = REPORT_ACTIONS[$action];
    if ($noteRequired && $note === '')        json_error('A note is required for this action.');

    $st = $pdo->prepare('SELECT id, public_id, title, status, hacker_id, customer_id FROM vulnerability_reports WHERE id = ? LIMIT 1');
    $st->execute([$reportId]);
    $r = $st->fetch();
    if (!$r) json_error('Report not found.', 404);
    if (!in_array($r['status'], $from, true)) {
        json_error('A report that is "' . $r['status'] . '" can\'t be moved to "' . $newStatus . '".');
    }

    $pdo->prepare('UPDATE vulnerability_reports SET status = ? WHERE id = ? AND status = ?')
        ->execute([$newStatus, $reportId, $r['status']]);

    $label = $action === 'under_review' ? 'marked as under review'
           : ($action === 'reject' ? 'rejected by an administrator' : 'archived by an administrator');
    $msg   = 'Report "' . $r['title'] . '" (' . $r['public_id'] . ') was ' . $label . '.'
           . ($note !== '' ? ' Note: ' . $note : '');
    notify($r['hacker_id'], 'report_' . $newStatus . '_by_admin', 'Report ' . str_replace('_', ' ', $newStatus), $msg, ['report_id' => $reportId]);
    if ($action !== 'under_review') {
        notify($r['customer_id'], 'report_' . $newStatus . '_by_admin', 'Report ' . str_replace('_', ' ', $newStatus), $msg, ['report_id' => $reportId]);
    }

    audit('admin_report_' . $action, 'vulnerability_reports', $reportId,
        ['status' => $r['status']], ['status' => $newStatus, 'note' => $note, 'public_id' => $r['public_id']]);

    json_ok(['report_id' => $reportId, 'status' => $newStatus]);
}

admin_guard();

// ── Detail ───────────────────────────────────────────────────────────────────
$id = trim((string)($_GET['id'] ?? ''));
if ($id !== '') {
    if (!is_uuid($id)) json_error('Invalid id.');
    $st = $pdo->prepare(
        "SELECT r.*, e.public_id AS engagement_public_id,
                hp.handle AS hacker_handle, hu.email AS hacker_email,
                COALESCE(cp.company_name, cp.display_name) AS customer_name, cu.email AS customer_email
         FROM vulnerability_reports r
         JOIN engagements e ON e.id = r.engagement_id
         JOIN users hu ON hu.id = r.hacker_id
         JOIN users cu ON cu.id = r.customer_id
         LEFT JOIN hacker_profiles   hp ON hp.user_id = r.hacker_id
         LEFT JOIN customer_profiles cp ON cp.user_id = r.customer_id
         WHERE r.id = ? LIMIT 1"
    );
    $st->execute([$id]);
    $report = $st->fetch();
    if (!$report) json_error('Report not found.', 404);
    unset($report['hacker_avatar_url']);   // not needed in the admin view

    $st = $pdo->prepare(
        'SELECT id, file_name, mime_type, size_bytes, created_at
         FROM report_attachments WHERE report_id = ? ORDER BY created_at'
    );
    $st->execute([$id]);

    json_ok(['report' => $report, 'attachments' => $st->fetchAll()]);
}

// ── List ─────────────────────────────────────────────────────────────────────
[$page, $per, $offset] = page_params(20);
$q        = trim((string)($_GET['q'] ?? ''));
$status   = (string)($_GET['status'] ?? '');
$severity = (string)($_GET['severity'] ?? '');

$where  = [];
$params = [];
if ($q !== '') {
    $like = like_term($q);
    $where[] = '(r.public_id LIKE ? OR r.title LIKE ? OR hp.handle LIKE ? OR cp.display_name LIKE ? OR cp.company_name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($status, ['submitted', 'under_review', 'edit_requested', 'approved', 'paid', 'rejected', 'archived'], true)) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if (in_array($severity, ['Critical', 'High', 'Medium', 'Low', 'Info'], true)) {
    $where[] = 'r.severity_label = ?';
    $params[] = $severity;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$from = 'FROM vulnerability_reports r
         LEFT JOIN hacker_profiles   hp ON hp.user_id = r.hacker_id
         LEFT JOIN customer_profiles cp ON cp.user_id = r.customer_id';

$st = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT r.id, r.public_id, r.title, r.severity_label, r.priority, r.service_type, r.status,
            r.agreed_amount_usd, r.submitted_at, r.approved_at, r.paid_at,
            hp.handle AS hacker_handle,
            COALESCE(cp.company_name, cp.display_name) AS customer_name
     $from $whereSql
     ORDER BY r.submitted_at DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);

json_ok(paged($st->fetchAll(), $total, $page, $per));
