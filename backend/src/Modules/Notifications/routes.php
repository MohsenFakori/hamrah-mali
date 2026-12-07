<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Notifications;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای اعلان/بازخورد/پشتیبانی — فاز ۱۵ */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('/notifications', function (Request $req) use ($auth): Response {
            $auth($req);
            $unread = ($req->queryParam('unread') ?? '0') === '1';
            return Response::success(NotificationService::listForUser(AuthContext::userId(), $unread));
        });

        $r->post('/notifications/{id}/read', function (Request $req) use ($auth): Response {
            $auth($req);
            NotificationService::markRead(AuthContext::userId(), $req->params['id']);
            return Response::success(['read' => true]);
        });

        // بازخورد ساده — PRD 6.12
        $r->post('/feedback', function (Request $req) use ($auth): Response {
            $user = AuthContext::resolve($req);
            $body = $req->body();
            if (empty($body['message'])) throw HttpException::unprocessable('متن بازخورد الزامی است.');
            \HamrahMali\Core\Database::pdo()->prepare('INSERT INTO feedback_entries (id, user_id, category, message, rating, status, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([
                    \HamrahMali\Core\Uuid::v4(), $user['id'] ?? null, $body['category'] ?? 'general',
                    (string)$body['message'], isset($body['rating']) ? (int)$body['rating'] : null, 'new', gmdate('c'),
                ]);
            return Response::success(['received' => true]);
        });

        // درخواست پشتیبانی ساده — PRD 6.12 (بدون تیکتینگ کامل)
        $r->post('/support', function (Request $req) use ($auth): Response {
            $user = AuthContext::resolve($req);
            $body = $req->body();
            $v = (new \HamrahMali\Core\Validator())->required($body, ['subject', 'message']);
            $v->throwIfInvalid();
            $id = \HamrahMali\Core\Uuid::v4();
            \HamrahMali\Core\Database::pdo()->prepare('INSERT INTO support_requests (id, user_id, subject, category, message, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([
                    $id, $user['id'] ?? null, (string)$body['subject'], $body['category'] ?? 'general',
                    (string)$body['message'], 'new', gmdate('c'), gmdate('c'),
                ]);
            return Response::success(['request_id' => $id, 'status' => 'new']);
        });
    });
};
