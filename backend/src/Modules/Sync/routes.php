<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Sync;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای sync — /api/v1/sync/* (فاز ۴) */
return function (\HamrahMali\Core\Router $router): void {
    (require __DIR__ . '/health_routes.php')($router);
    $router->group('/api/v1/sync', function (\HamrahMali\Core\Router $r): void {

        $r->post('/push', function (Request $req): Response {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            $body = $req->body();
            $changes = $body['changes'] ?? [];
            if (!is_array($changes) || count($changes) > 500) {
                throw HttpException::badRequest('دسته تغییرات نامعتبر است (حداکثر ۵۰۰ تغییر در هر batch).');
            }
            $deviceId = $body['device_id'] ?? '';
            $idem = $req->header('idempotency-key') ?: ($body['idempotency_key'] ?? null);
            $svc = new SyncService();
            $out = $svc->push(AuthContext::userId(), (string)$deviceId, $changes, $idem ? (string)$idem : null);
            return Response::success($out);
        });

        $r->get('/pull', function (Request $req): Response {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            $cursor = (int)($req->queryParam('cursor') ?? 0);
            $deviceId = (string)($req->queryParam('device_id') ?? '');
            if ($deviceId === '') throw HttpException::badRequest('device_id الزامی است.');
            $svc = new SyncService();
            return Response::success($svc->pull(AuthContext::userId(), $deviceId, $cursor));
        });

        $r->post('/resolve', function (Request $req): Response {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            // حل تعارض با انتخاب کاربر: یک change جدید با base_version = نسخه سرور ارسال می‌شود
            $body = $req->body();
            $svc = new SyncService();
            $out = $svc->push(AuthContext::userId(), (string)($body['device_id'] ?? ''), [$body['change'] ?? []], $body['idempotency_key'] ?? null);
            return Response::success($out);
        });
    });
};
