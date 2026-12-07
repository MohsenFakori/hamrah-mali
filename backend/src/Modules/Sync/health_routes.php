<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Sync;

use HamrahMali\Core\Database;
use HamrahMali\Core\Uuid;

/** health + meta — فاز ۱: health check برای API و DB */
return function (\HamrahMali\Core\Router $router): void {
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
