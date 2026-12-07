<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Sync;

use HamrahMali\Core\Database;

/** health + meta — فاز ۱: health check برای API و DB */
return function (\HamrahMali\Core\Router $router): void {
    // پاسخ دوستانه برای ریشه سرور؛ این مسیر صفحه وب نیست و فقط وضعیت سرویس را معرفی می‌کند.
    $router->get('/', function (): \HamrahMali\Core\Response {
        return \HamrahMali\Core\Response::json([
            'name' => 'Hamrah Mali API',
            'status' => 'running',
            'api_base' => '/api/v1',
            'health_check' => '/api/v1/health',
        ]);
    });

    $router->get('/api/v1/health', function (\HamrahMali\Core\Request $req): \HamrahMali\Core\Response {
        $db = 'up';
        try {
            Database::pdo()->query('SELECT 1');
        } catch (\Throwable) {
            $db = 'down';
        }
        $payload = [
            'status' => $db === 'up' ? 'ok' : 'degraded',
            'api' => 'up',
            'db' => $db,
            'time' => gmdate('c'),
            'version' => '1.0.0',
        ];
        return \HamrahMali\Core\Response::json($payload, $db === 'up' ? 200 : 503);
    });

    $router->get('/api/v1/meta/sync-entities', function (): \HamrahMali\Core\Response {
        return \HamrahMali\Core\Response::success(['entities' => array_keys(SyncService::ENTITIES)]);
    });
};
