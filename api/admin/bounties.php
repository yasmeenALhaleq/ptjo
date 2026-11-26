<?php
/**
 * PTjo — Admin: bounty requests
 *
 * GET  /api/admin/bounties.php?q=&status=&page=&per=
 * POST /api/admin/bounties.php  { bounty_id, action: "cancel", reason? }
 *
 * Only OPEN bounties can be cancelled here. A bounty that is already assigned
 * has a live engagement attached — cancel that from the Engagements tab so the
 * pentester is told and both sides stay consistent.
 */

require_once __DIR__ . '/_lib.php';

$method = only_method('GET', 'POST');
$pdo    = db();

if ($method === 'POST') {
    admin_guard(true);
    $body     = json_input();
    $bountyId = body_str($body, 'bounty_id', 36);
    $action   = body_str($body, 'action', 20);
    $reason   = body_str($body, 'reason', 500);

    if (!is_uuid($bountyId))     json_error('A valid bounty_id is required.');
    if ($action !== 'cancel')    json_error('action must be cancel.');

    $st = $pdo->prepare('SELECT id, public_id, customer_id, service_label, status FROM bounty_requests WHERE id = ? LIMIT 1');
    $st->execute([$bountyId]);
    $b = $st->fetch();
    if (!$b) json_error('Bounty not found.', 404);
    if ($b['status'] !== 'open') {
        json_error($b['status'] === 'assigned'
            ? 'This bounty is already assigned. Cancel its engagement instead.'
            : 'Only open bounties can be cancelled.');
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE bounty_requests SET status = 'cancelled' WHERE id = ? AND status = 'open'")->execute([$bountyId]);
        // Applicants still waiting on this bounty are closed out.
        $pdo->prepare("UPDATE hacker_applications SET status = 'rejected', resolved_at = NOW()
                       WHERE request_id = ? AND status IN ('pending','shortlisted')")->execute([$bountyId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin cancel bounty: ' . $e->getMessage());
        json_error('Could not cancel the bounty. Please try again.', 500);
    }

    $msg = 'An administrator cancelled your bounty "' . $b['service_label'] . '" (' . $b['public_id'] . ').'
         . ($reason !== '' ? ' Reason: ' . $reason : '');
    notify($b['customer_id'], 'bounty_cancelled_by_admin', 'Bounty cancelled', $msg, ['bounty_id' => $bountyId]);

    audit('admin_cancel_bounty', 'bounty_requests', $bountyId,
        ['status' => 'open'], ['status' => 'cancelled', 'reason' => $reason, 'public_id' => $b['public_id']]);

    json_ok(['bounty_id' => $bountyId, 'status' => 'cancelled']);
}

admin_guard();
[$page, $per, $offset] = page_params(20);
$q      = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($q !== '') {
    $like = like_term($q);
    $where[] = '(b.public_id LIKE ? OR b.service_label LIKE ? OR b.scope_details LIKE ? OR cp.display_name LIKE ? OR cp.company_name LIKE ? OR cu.email LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if (in_array($status, ['open', 'assigned', 'cancelled', 'completed'], true)) {
    $where[] = 'b.status = ?';
    $params[] = $status;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$from = 'FROM bounty_requests b
         JOIN users cu ON cu.id = b.customer_id
         LEFT JOIN customer_profiles cp ON cp.user_id = b.customer_id
         LEFT JOIN hacker_profiles   hp ON hp.user_id = b.assigned_hacker_id';

$st = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT b.id, b.public_id, b.service_key, b.service_label, b.price_amount, b.priority_text,
            b.deadline, b.scope_details, b.status, b.created_at,
            b.customer_id, cu.email AS customer_email,
            COALESCE(cp.company_name, cp.display_name) AS customer_name,
            hp.handle AS hacker_handle,
            (SELECT COUNT(*) FROM hacker_applications ha WHERE ha.request_id = b.id) AS applicant_count
     $from $whereSql
     ORDER BY b.created_at DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);

json_ok(paged($st->fetchAll(), $total, $page, $per));
