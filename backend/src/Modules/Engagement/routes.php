<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Engagement;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** API موتور مستقل فرم‌ها و ارزیابی‌ها */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1', function (\HamrahMali\Core\Router $r): void {
        $admin = static function (Request $request): array {
            $user = AuthContext::resolve($request);
            if (!$user) throw HttpException::unauthorized();
            AuthContext::require('admin.learning.manage');
            return $user;
        };

        $r->get('/admin/engagement/forms', function (Request $request) use ($admin): Response {
            $admin($request);
            return Response::success(EngagementService::listForms($request->queryParam('status')));
        });

        $r->get('/admin/engagement/forms/{id}', function (Request $request) use ($admin): Response {
            $admin($request);
            return Response::success(EngagementService::getForm($request->params['id'], true));
        });

        $r->post('/admin/engagement/forms', function (Request $request) use ($admin): Response {
            $actor = $admin($request);
            return Response::success(EngagementService::saveForm($request->body(), $actor['id']));
        });

        $r->post('/admin/engagement/forms/{id}/publish', function (Request $request) use ($admin): Response {
            $actor = $admin($request);
            return Response::success(EngagementService::publishForm($request->params['id'], $actor['id']));
        });

        $r->get('/admin/engagement/forms/{id}/report', function (Request $request) use ($admin): Response {
            $admin($request);
            return Response::success(EngagementService::report($request->params['id']));
        });
        $r->get('/admin/engagement/forms/{id}/export', function (Request $request) use ($admin): Response {
            $admin($request);
            $csv = EngagementService::exportCsv($request->params['id']);
            return Response::success(['filename' => 'engagement-' . $request->params['id'] . '.csv', 'csv_base64' => base64_encode($csv)]);
        });

        // فرم منتشرشده فقط تعریف عمومی سؤال‌ها را برمی‌گرداند؛ کلید پاسخ صحیح حذف می‌شود.
        $r->get('/engagement/forms/{id}', function (Request $request): Response {
            return Response::success(EngagementService::publicForm($request->params['id']));
        });

        $r->post('/engagement/forms/{id}/submissions', function (Request $request): Response {
            $user = AuthContext::resolve($request);
            $answers = $request->input('answers', []);
            return Response::success(EngagementService::submit(
                $request->params['id'],
                $user['id'] ?? null,
                is_array($answers) ? $answers : []
            ));
        });
    });
};
