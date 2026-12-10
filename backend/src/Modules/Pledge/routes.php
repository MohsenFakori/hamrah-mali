<?php

declare(strict_types=1);

namespace HamrahMali\\Modules\\Pledge;

use HamrahMali\\Core\\AuthContext;
use HamrahMali\\Core\\HttpException;
use HamrahMali\\Core\\Request;
use HamrahMali\\Core\\Response;

/** پیمان رشد مالی مستقل از سامانه آموزش. */
return function (\\HamrahMali\\Core\\Router $router): void {
    $router->group('/api/v1/pledge', function (\\HamrahMali\\Core\\Router $r): void {
        $r->get('', function (Request $req): Response {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            return Response::success(PledgeService::statusForUser($user['id']));
        });
        $r->post('/accept', function (Request $req): Response {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            return Response::success(PledgeService::accept($user['id']));
        });
    });

    $router->group('/api/v1/admin/pledge', function (\\HamrahMali\\Core\\Router $r): void {
        $guard = static function (Request $req): array {
            $user = AuthContext::resolve($req);
            if (!$user) throw HttpException::unauthorized();
            AuthContext::require('admin.learning.manage');
            return $user;
        };
        $r->get('', function (Request $req) use ($guard): Response {
            $guard($req);
            return Response::success(PledgeService::settings());
        });
        $r->put('', function (Request $req) use ($guard): Response {
            $admin = $guard($req);
            return Response::success(PledgeService::updateSettings($req->body(), $admin['id']));
        });
    });
};
