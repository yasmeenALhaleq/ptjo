<?php
/**
 * PTjo — Admin: payments overview (read-only)
 *
 * GET /api/admin/transactions.php?view=ledger|payouts&page=&per=
 *   view=ledger  → wallet_ledger_entries (top-ups etc.) with the wallet owner
 *   view=payouts → completed engagements (what customers paid / hackers earned)
 * Always includes a `summary` block with wallet balances and platform volume.
 *
 * Money is never changed from the dashboard; this is for oversight only.
 */

require_once __DIR__ . '/_lib.php';

only_method('GET');
admin_guard();
$pdo = db();

[$page, $per, $offset] = page_params(20);
$view = (string)($_GET['view'] ?? 'ledger');
if (!in_array($view, ['ledger', 'payouts'], true)) $view = 'ledger';

if ($view === 'ledger') {
    $total = (int)$pdo->query('SELECT COUNT(*) FROM wallet_ledger_entries')->fetchColumn();
    $rows  = $pdo->query(
        "SELECT l.id, l.amount, l.balance_after, l.entry_type, l.description, l.created_at,
                w.type AS wallet_type, u.email,
                COALESCE(hp.display_name, cp.display_name) AS display_name
         FROM wallet_ledger_entries l
         JOIN wallets w ON w.id = l.wallet_id
         JOIN users   u ON u.id = w.user_id
         LEFT JOIN hacker_profiles   hp ON hp.user_id = u.id
         LEFT JOIN customer_profiles cp ON cp.user_id = u.id
         ORDER BY l.created_at DESC, l.id DESC
         LIMIT $per OFFSET $offset"
    )->fetchAll();
} else {
    $total = (int)$pdo->query("SELECT COUNT(*) FROM engagements WHERE status = 'completed'")->fetchColumn();
    $rows  = $pdo->query(
        "SELECT e.id, e.public_id, e.service_type, e.agreed_price_usd, e.updated_at AS completed_at,
                COALESCE(cp.company_name, cp.display_name, e.client_display_name) AS customer_name,
                hp.handle AS hacker_handle
         FROM engagements e
         LEFT JOIN customer_profiles cp ON cp.user_id = e.customer_id
         LEFT JOIN hacker_profiles   hp ON hp.user_id = e.hacker_id
         WHERE e.status = 'completed'
         ORDER BY e.updated_at DESC
         LIMIT $per OFFSET $offset"
    )->fetchAll();
}

json_ok(array_merge(paged($rows, $total, $page, $per), [
    'view'    => $view,
    'summary' => money_summary($pdo),
]));
