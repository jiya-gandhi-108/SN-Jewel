<?php
// ── Database Configuration ────────────────────────
// Edit these values to match your Hostinger MySQL credentials
define('DB_HOST', 'localhost');
define('DB_NAME', 'u386393507_sn_jewel');       // your Hostinger DB name
define('DB_USER', 'u386393507_snjewel_user');   // your Hostinger DB user
define('DB_PASS', 'J2i0y0a8'); // your Hostinger DB password
define('DB_CHARSET', 'utf8mb4');

// ── Site URL (used for image URLs) ────────────────
// Set this to your actual domain on Hostinger
define('SITE_URL', 'https://snjewel.com');

// ── JWT Secret ────────────────────────────────────
define('JWT_SECRET', 'rqwertyuioplkjhgfdsazxcvbnmuhygfvcdbhgv');
define('JWT_EXPIRES', 7 * 24 * 3600); // 7 days in seconds

// ── Razorpay Keys ─────────────────────────────────
define('RAZORPAY_KEY_ID',     'rzp_live_T0FMstk7vdqm9K');
define('RAZORPAY_KEY_SECRET', 'OR6DAoiPqt6Xv3qbDKOPJslx');

// ── CRM Admin Emails ──────────────────────────────
define('CRM_ADMIN_EMAILS', ['sn1jewel.com@gmail.com']);

// ── DB Connection (singleton) ─────────────────────
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+05:30'",
        ]);
    }
    return $pdo;
}
