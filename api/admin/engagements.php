<?php
/**
 * PTjo — Admin: engagements
 *
 * GET  /api/admin/engagements.php?q=&status=&page=&per=
 * POST /api/admin/engagements.php  { engagement_id, action: "cancel", reason? }
 *
 * "cancel" closes an unfinished engagement with NO payment (same effect as the
 * customer's own "close as failed": engagement + linked bounty become cancelled)
 * and tells both parties. Admins deliberately cannot mark an engagement
 * completed/paid from here — that moves money and stays with the customer flow.
 */

require_once __DIR__ . '/_lib.php';

$method = only_method('GET', 'POST');
$pdo    = db();

if ($method === 'POST') {
    admin_guard(true);
    $body   = json_input();
    $engId  = body_str($body, 'engagement_id', 36);
    $action = body_str($body, 'action', 20);
    $reason = body_str($body, 'reason', 500);

    if (!is_uuid($engId))      json_error('A valid engagement_id is required.');
    if ($action !== 'cancel')  json_error('action must be cancel.');

    $st = $pdo->prepare(
        'SELECT id, public_id, customer_id, hacker_id, bounty_request_id, status
         FROM engagements WHERE id = ? LIMIT 1'
    );
    $st->execute([$engId]);
    $e = $st->fetch();
    if (!$e) json_error('Engagement not found.', 404);
    if (in_array($e['status'], ['completed', 'cancelled', 'declined'], true)) {
        json_error('This engagement is already closed (' . $e['status'] . ').');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE engagements SET status = 'cancelled', status_note = ? WHERE id = ?")
            ->execute([$reason !== '' ? 'Cancelled by admin: ' . $reason : 'Cancelled by admin.', $engId]);
        if ($e['bounty_request_id']) {
            $pdo->prepare("UPDATE bounty_requests SET status = 'cancelled' WHERE id = ?")->execute([$e['bounty_request_id']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin cancel engagement: ' . $ex->getMessage());
        json_error('Could not cancel the engagement. Please try again.', 500);
    }

    $msg = 'An administrator closed engagement ' . $e['public_id'] . ' without payment.'
         . ($reason !== '' ? ' Reason: ' . $reason : '');
    notify($e['customer_id'], 'engagement_cancelled_by_admin', 'Engagement closed by an administrator', $msg, ['engagement_id' => $engId]);
    notify($e['hacker_id'],   'engagement_cancelled_by_admin', 'Engagement closed by an administrator', $msg, ['engagement_id' => $engId]);

    audit('admin_cancel_engagement', 'engagements', $engId,
        ['status' => $e['status']], ['status' => 'cancelled', 'reason' => $reason, 'public_id' => $e['public_id']]);

    json_ok(['engagement_id' => $engId, 'status' => 'cancelled']);
}

admin_guard();
[$page, $per, $offset] = page_params(20);
$q      = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($q !== '') {
    $like = like_term($q);
    $where[] = '(e.public_id LIKE ? OR cp.display_name LIKE ? OR cp.company_name LIKE ? OR hp.display_name LIKE ? OR hp.handle LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($status, ['pending', 'accepted', 'in_progress', 'completed', 'declined', 'cancelled'], true)) {
    $where[] = 'e.status = ?';
    $params[] = $status;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$from = 'FROM engagements e
         LEFT JOIN customer_profiles cp ON cp.user_id = e.customer_id
         LEFT JOIN hacker_profiles   hp ON hp.user_id = e.hacker_id';

$st = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT e.id, e.public_id, e.service_type, e.agreed_price_usd, e.deadline, e.status,
            e.status_note, e.created_at, e.updated_at,
            COALESCE(cp.company_name, cp.display_name, e.client_display_name) AS customer_name,
            hp.handle AS hacker_handle,
            (SELECT COUNT(*) FROM vulnerability_reports r WHERE r.engagement_id = e.id) AS report_count
     $from $whereSql
     ORDER BY e.created_at DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);

json_ok(paged($st->fetchAll(), $total, $page, $per));
