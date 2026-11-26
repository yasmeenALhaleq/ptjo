<?php
/**
 * PTjo — Admin: audit log (read-only)
 * GET /api/admin/audit.php?q=&page=&per=
 * q matches the action, the table name or the actor's e-mail.
 */

require_once __DIR__ . '/_lib.php';

only_method('GET');
admin_guard();
$pdo = db();

[$page, $per, $offset] = page_params(25);
$q = trim((string)($_GET['q'] ?? ''));

$where  = '';
$params = [];
if ($q !== '') {
    $like   = like_term($q);
    $where  = 'WHERE (a.action LIKE ? OR a.entity_table LIKE ? OR u.email LIKE ?)';
    $params = [$like, $like, $like];
}

$from = 'FROM audit_log a LEFT JOIN users u ON u.id = a.actor_user_id';

$st = $pdo->prepare("SELECT COUNT(*) $from $where");
$st->execute($params);
$total = (int)$st->fetchColumn();

$st = $pdo->prepare(
    "SELECT a.id, a.action, a.entity_table, a.entity_id, a.old_data, a.new_data,
            a.ip_address, a.created_at, u.email AS actor_email
     $from $where
     ORDER BY a.id DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($params);
$rows = $st->fetchAll();
foreach ($rows as &$r) {
    $r['old_data'] = $r['old_data'] !== null ? json_decode($r['old_data'], true) : null;
    $r['new_data'] = $r['new_data'] !== null ? json_decode($r['new_data'], true) : null;
}
unset($r);

json_ok(paged($rows, $total, $page, $per));
