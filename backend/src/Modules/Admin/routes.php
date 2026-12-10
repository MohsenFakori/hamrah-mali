<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Admin;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای پنل مدیریت — /api/v1/admin/* (فاز ۱۴) — همه با RBAC */
return function (\HamrahMali\Core\Router $router): void {
    $guard = function (Request $req, string $permission): array {
        $user = AuthContext::resolve($req);
        if (!$user) throw HttpException::unauthorized();
        AuthContext::require($permission);
        return $user;
    };

    // فهرست ابزارهای فعال برای محیط کاربر؛ لینک آموزش در صورت تنظیم نمایش داده می‌شود.
    $router->get('/api/v1/tools', function (Request $req): Response {
        $user = AuthContext::resolve($req);
        if (!$user) throw HttpException::unauthorized();
        $items = Database::pdo()->query("SELECT id,name,slug,description,education_url,tool_type FROM tools WHERE status='active' ORDER BY name")->fetchAll();
        return Response::success($items);
    });

    $router->group('/api/v1/admin', function (\HamrahMali\Core\Router $r) use ($guard): void {

        $r->get('/dashboard', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.dashboard.view');
            return Response::success(AdminService::dashboard());
        });

        $r->get('/users', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.users.manage');
            $page = max(1, (int)($req->queryParam('page') ?? 1));
            $q = $req->queryParam('q');
            return Response::success(AdminService::listUsers($page, 20, $q));
        });

        $r->patch('/users/{id}/status', function (Request $req) use ($guard): Response {
            $admin = $guard($req, 'admin.users.manage');
            AdminService::setUserStatus($admin['id'], $req->params['id'], (string)$req->input('status'));
            return Response::success(['updated' => true]);
        });

        $r->get('/roles', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.roles.manage');
            return Response::success(\HamrahMali\Modules\Access\RbacService::listRoles());
        });

        $r->post('/users/{id}/roles', function (Request $req) use ($guard): Response {
            $admin = $guard($req, 'admin.roles.manage');
            $role = (string)$req->input('role_code');
            $targetPermissions = \HamrahMali\Modules\Access\RbacService::permissionsForRole($role);
            foreach ($targetPermissions as $permission) {
                AuthContext::require($permission);
            }
            \HamrahMali\Modules\Access\RbacService::assignRole($req->params['id'], $role);
            \HamrahMali\Modules\Identity\Audit::log($admin['id'], 'admin.role_assigned', 'user', $req->params['id'], null, ['role' => $role]);
            return Response::success(['assigned' => true]);
        });

        $r->get('/tools', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.learning.manage');
            return Response::success(AdminService::listTools());
        });

        $r->post('/tools', function (Request $req) use ($guard): Response {
            $admin = $guard($req, 'admin.learning.manage');
            return Response::success(AdminService::saveTool($req->body(), $admin['id']));
        });

        $r->get('/plans', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.plans.manage');
            return Response::success(AdminService::listPlans());
        });

        $r->post('/plans', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.plans.manage');
            return Response::success(AdminService::upsertPlan($req->body()));
        });

        $r->post('/plans/{id}/entitlements', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.plans.manage');
            AdminService::setEntitlement($req->params['id'], (string)$req->input('feature_key'), (string)$req->input('access_mode'), $req->input('limit_value') !== null ? (int)$req->input('limit_value') : null);
            return Response::success(['updated' => true]);
        });

        $r->get('/contents', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.content.manage');
            return Response::success(AdminService::listContents($req->queryParam('status')));
        });

        $r->post('/contents', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.content.manage');
            return Response::success(AdminService::upsertContent($req->body()));
        });

        $r->get('/pyramid/rule-sets', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.pyramid.manage');
            return Response::success(AdminService::listRuleSets());
        });

        $r->post('/pyramid/rule-sets', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.pyramid.manage');
            return Response::success(AdminService::createRuleSetVersion((array)$req->input('rules'), (string)$req->input('name')));
        });

        $r->post('/pyramid/rule-sets/{id}/activate', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.pyramid.manage');
            return Response::success(AdminService::activateRuleSet($req->params['id']));
        });

        $r->post('/exchange-rates', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.pyramid.manage');
            return Response::success(AdminService::setExchangeRate((string)$req->input('base_currency'), (float)$req->input('rate')));
        });

        $r->post('/notifications/broadcast', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.notifications.manage');
            return Response::success(AdminService::broadcastNotification($req->body()));
        });

        $r->get('/support', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.support.manage');
            return Response::success(AdminService::listSupport($req->queryParam('status')));
        });

        $r->post('/support/{id}/resolve', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.support.manage');
            AdminService::resolveSupport($req->params['id'], (string)($req->input('note') ?? ''));
            return Response::success(['resolved' => true]);
        });

        $r->get('/feedback', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.support.manage');
            return Response::success(AdminService::listFeedback($req->queryParam('status')));
        });

        $r->get('/feature-flags', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.settings.manage');
            return Response::success(AdminService::listFlags());
        });

        $r->post('/feature-flags', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.settings.manage');
            return Response::success(AdminService::setFlag((string)$req->input('key'), (bool)$req->input('enabled'), $req->input('description')));
        });

        $r->get('/reports', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.reports.view');
            return Response::success(AdminService::managementReport());
        });

        $r->get('/audit', function (Request $req) use ($guard): Response {
            $guard($req, 'admin.audit.view');
            return Response::success(AdminService::listAudit());
        });
    });
};
