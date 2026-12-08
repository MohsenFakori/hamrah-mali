<?php

declare(strict_types=1);

/**
 * همراه مالی — front controller واحد (PRD 8.1: REST API نسخه‌بندی‌شده)
 */

require_once __DIR__ . '/../src/bootstrap.php';

use HamrahMali\Core\Database;
use HamrahMali\Core\Kernel;
use HamrahMali\Core\Request;
use HamrahMali\Database\MigrationRunner;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Access-Control-Allow-Origin: ' . ($_ENV['CORS_ORIGIN'] ?? '*'));
header('Access-Control-Allow-Methods: GET,POST,PUT,PATCH,DELETE,OPTIONS');
header('Access-Control-Allow-Headers: Content-Type,Authorization,Idempotency-Key,X-Request-Id');
header('Access-Control-Max-Age: 86400');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// اجرای migrationهای افزایشی نسخه‌بندی‌شده پیش از پذیرش درخواست‌ها.
MigrationRunner::migrate(Database::pdo());

$kernel = new Kernel();
$kernel->handle(Request::fromGlobals())->send();
