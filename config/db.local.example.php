<?php
/**
 * PTjo — database settings for ONE server (e.g. Hostinger).
 *
 * 1. Copy this file to  config/db.local.php   (same folder, new name).
 * 2. Fill in the values from hPanel → Databases → Management.
 * 3. Never commit db.local.php — .gitignore already excludes it, and the root
 *    .htaccess stops the web server from serving anything in config/.
 *
 * Hostinger notes: the database name and user both carry your account prefix
 * (for example u123456789_ptjo), and the host is almost always "localhost".
 */
return [
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'u000000000_ptjo',
    'DB_USER' => 'u000000000_ptjo',
    'DB_PASS' => 'put-the-database-password-here',
];
