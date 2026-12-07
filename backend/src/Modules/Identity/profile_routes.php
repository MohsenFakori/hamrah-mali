<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Identity;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** پروفایل و نشست‌ها — /api/v1/me/* */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/me', function (\HamrahMali\Core\Router $r): void {

        $r->get('', function (Request $req): Response {
            AuthContext::resolve($req);
            return Response::success(AuthService::publicUser(AuthContext::userId()));
        });

        $r->patch('', function (Request $req): Response {
            AuthContext::resolve($req);
            $user = AuthService::updateProfile(
                AuthContext::userId(),
                $req->input('display_name'),
                $req->input('email')
            );
            return Response::success($user);
        });

        $r->put('/password', function (Request $req): Response {
            AuthContext::resolve($req);
            $v = (new \HamrahMali\Core\Validator())
                ->required($req->body(), ['current_password', 'new_password'])
                ->password($req->input('new_password'), 'new_password');
            $v->throwIfInvalid();
            AuthService::changePassword(AuthContext::userId(), (string)$req->input('current_password'), (string)$req->input('new_password'));
            return Response::success(['changed' => true]);
        });

        $r->get('/sessions', function (Request $req): Response {
            AuthContext::resolve($req);
            return Response::success(AuthService::listSessions(AuthContext::userId()));
        });

        $r->get('/permissions', function (Request $req): Response {
            AuthContext::resolve($req);
            return Response::success([
                'permissions' => \HamrahMali\Modules\Access\RbacService::permissionsForUser(AuthContext::userId()),
                'entitlements' => \HamrahMali\Modules\Entitlement\EntitlementService::effectiveForUser(AuthContext::userId()),
            ]);
        });
    });
};
