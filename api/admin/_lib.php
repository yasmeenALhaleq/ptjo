<?php
/**
 * PTjo — Admin API shared helpers.
 * Included by every api/admin/*.php endpoint. Not an endpoint itself.
 *
 * Every admin endpoint:
 *   - requires a logged-in user whose role is 'admin' (re-checked against the DB
 *     on every request by current_user(), so a demoted/suspended admin loses access
 *     immediately),
 *   - requires a valid CSRF token on every state-changing (POST) request,
 *   - uses prepared statements only,
 *   - writes an audit_log row for every change it makes.
 */

require_once __DIR__ . '/../../config/auth.php';

/** Authenticate the caller as admin. Pass $write = true for state-changing requests. */
function admin_guard(bool $write = false): array
{
    $user = require_role('admin');
    if ($write) {
        csrf_verify();
    }
    return $user;
}

/** Only allow the listed HTTP method(s); otherwise answer 405. */
function only_method(string ...$allowed): string
{
    $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($m, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        json_error('Method not allowed.', 405);
    }
    return $m;
}

/** [page, per, offset] from ?page= and ?per= (per is clamped to 1..100). */
function page_params(int $defaultPer = 20): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = (int)($_GET['per'] ?? $defaultPer);
    $per  = max(1, min(100, $per));
    return [$page, $per, ($page - 1) * $per];
}

/** Wrap a page of rows with paging metadata. */
function paged(array $rows, int $total, int $page, int $per): array
{
    return [
        'rows'  => $rows,
        'total' => $total,
        'page'  => $page,
        'per'   => $per,
        'pages' => max(1, (int)ceil($total / $per)),
    ];
}

/** '%term%' with LIKE wildcards in the term escaped. */
function like_term(string $q): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
}

function is_uuid(string $v): bool
{
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v);
}

/** Trimmed, length-capped string from a decoded JSON body. */
function body_str(array $body, string $key, int $max = 500): string
{
    $v = $body[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** First column of the first row, or null. */
function scalar(PDO $pdo, string $sql, array $params = [])
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/** Money / wallet overview shared by the Overview and Payments tabs. */
function money_summary(PDO $pdo): array
{
    $wallets = ['customer' => 0.0, 'hacker' => 0.0];
    foreach ($pdo->query('SELECT type, COALESCE(SUM(balance), 0) AS v FROM wallets GROUP BY type') as $r) {
        $wallets[$r['type']] = (float)$r['v'];
    }

    $done = $pdo->query(
        "SELECT COUNT(*) AS c, COALESCE(SUM(agreed_price_usd), 0) AS v
         FROM engagements WHERE status = 'completed'"
    )->fetch();
    $active = $pdo->query(
        "SELECT COUNT(*) AS c, COALESCE(SUM(agreed_price_usd), 0) AS v
         FROM engagements WHERE status IN ('pending','accepted','in_progress')"
    )->fetch();
    $topups = (float)$pdo->query(
        "SELECT COALESCE(SUM(amount), 0) FROM wallet_ledger_entries WHERE entry_type = 'topup'"
    )->fetchColumn();

    return [
        'customer_wallets'   => $wallets['customer'],
        'hacker_wallets'     => $wallets['hacker'],
        'completed_count'    => (int)$done['c'],
        'completed_volume'   => (float)$done['v'],
        'active_count'       => (int)$active['c'],
        'active_value'       => (float)$active['v'],
        'topups_total'       => $topups,
    ];
}
