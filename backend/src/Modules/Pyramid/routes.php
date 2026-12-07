<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Pyramid;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای هرم — /api/v1/pyramid/* (فاز ۹) */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/pyramid', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('/levels', function (Request $req) use ($auth): Response {
            $svc = new PyramidService();
            return Response::success($svc->levels());
        });

        $r->post('/assess', function (Request $req) use ($auth): Response {
            $auth($req);
            $svc = new PyramidService();
            return Response::success($svc->assess(AuthContext::userId(), 'user_requested'));
        });

        $r->get('/current', function (Request $req) use ($auth): Response {
            $auth($req);
            $userId = AuthContext::userId();
            $pdo = \HamrahMali\Core\Database::pdo();
            $st = $pdo->prepare(
                'SELECT a.*, l.name AS level_name, l.level_order, l.code AS level_code
                 FROM pyramid_assessments a LEFT JOIN pyramid_levels l ON l.id = a.current_level_id
                 WHERE a.user_id = ? ORDER BY a.assessed_at DESC LIMIT 1'
            );
            $st->execute([$userId]);
            $assessment = $st->fetch();
            $svc = new PyramidService();
            return Response::success([
                'assessment' => $assessment ?: null,
                'highest_ever' => $svc->highestEverLevel($userId),
                'history' => $svc->historyForUser($userId),
            ]);
        });
    });
};
