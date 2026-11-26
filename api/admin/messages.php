<?php
/**
 * PTjo — Admin: contact-form inbox
 *
 * GET  /api/admin/messages.php?q=&status=&page=&per=
 * POST /api/admin/messages.php  { id, status: "new"|"reviewed"|"resolved" }
 *
 * These are the rows written by api/contact_submit.php (Resources/ContactUs.html).
 * Message bodies are returned as plain text; the dashboard escapes them on render.
 */

require_once __DIR__ . '/_lib.php';

$method = only_method('GET', 'POST');
$pdo    = db();

const MESSAGE_STATUSES = ['new', 'reviewed', 'resolved'];

if ($method === 'POST') {
    admin_guard(true);
    $body   = json_input();
    $id     = body_str($body, 'id', 36);
    $status = body_str($body, 'status', 20);

    if (!is_uuid($id))                             json_error('A valid id is required.');
    if (!in_array($status, MESSAGE_STATUSES, true)) json_error('Invalid status.');

    $st = $pdo->prepare('SELECT id, status FROM contact_requests WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) json_error('Message not found.', 404);

    if ($m['status'] !== $status) {
        $pdo->prepare('UPDATE contact_requests SET status = ? WHERE id = ?')->execute([$status, $id]);
        audit('admin_contact_status', 'contact_requests', $id, ['status' => $m['status']], ['status' => $status]);
    }
    json_ok(['id' => $id, 'status' => $status]);
}

admin_guard();
[$page, $per, $offset] = page_params(20);
$q      = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($q !== '') {
    $like = like_term($q);
    $where[] = '(full_name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, MESSAGE_STATUSES, true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$st = $pdo->prepare("SELECT COUNT(*) FROM contact_requests $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT id, full_name, email, subject, message, source_page, status, created_at
     FROM contact_requests $whereSql
     ORDER BY created_at DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);

$counts = array_fill_keys(MESSAGE_STATUSES, 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM contact_requests GROUP BY status') as $r) {
    $counts[$r['status']] = (int)$r['c'];
}

json_ok(array_merge(paged($st->fetchAll(), $total, $page, $per), ['counts' => $counts]));
