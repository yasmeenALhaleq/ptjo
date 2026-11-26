<?php
/**
 * PTjo — Guard for one-off setup / diagnostic scripts (db-init.php, db-test.php).
 *
 * Those scripts can DROP every table or write test rows, and their access keys
 * are in the source code, so on a live server they must be unreachable. They run
 * only when the request comes straight from the machine itself (XAMPP on
 * localhost) with no proxy headers, or when PTJO_ALLOW_SETUP=1 is set on purpose.
 * Anywhere else they answer 404 as if they didn't exist.
 */

function setup_guard(): void
{
    if (getenv('PTJO_ALLOW_SETUP') === '1') {
        return;
    }

    $remote   = $_SERVER['REMOTE_ADDR'] ?? '';
    $loopback = in_array($remote, ['127.0.0.1', '::1'], true);
    $proxied  = isset($_SERVER['HTTP_X_FORWARDED_FOR'])
             || isset($_SERVER['HTTP_X_REAL_IP'])
             || isset($_SERVER['HTTP_FORWARDED']);

    if (!$loopback || $proxied) {
        http_response_code(404);
        echo 'Not found.';
        exit;
    }
}
