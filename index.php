<?php
declare(strict_types=1);

/**
 * Redirect to admin login
 */
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer-when-downgrade');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

header('Location: /admin/login.php', true, 302);
exit;
