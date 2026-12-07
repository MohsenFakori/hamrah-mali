<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Learning;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای یادگیری — /api/v1/learning/* (فاز ۱۱/۱۲) */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/learning', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('/paths', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(LearningService::publishedPaths(AuthContext::userId()));
        });

        $r->get('/lessons/{id}', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(LearningService::lessonDetail($req->params['id'], AuthContext::userId()));
        });

        $r->get('/lessons/{id}/discussion', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(LearningService::lessonDiscussion($req->params['id']));
        });

        $r->post('/lessons/{id}/discussion', function (Request $req) use ($auth): Response {
            $auth($req);
            $body = trim((string)($req->input('body') ?? ''));
            $parentId = $req->input('parent_id');
            return Response::success(LearningService::addDiscussionPost(
                AuthContext::userId(),
                $req->params['id'],
                $parentId !== null && $parentId !== '' ? (string)$parentId : null,
                $body
            ));
        });

        $r->post('/lessons/{id}/progress', function (Request $req) use ($auth): Response {
            $auth($req);
            $status = (string)($req->input('status') ?? 'in_progress');
            if (!in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
                throw HttpException::unprocessable('وضعیت پیشرفت معتبر نیست.');
            }
            return Response::success(LearningService::markLessonProgress(AuthContext::userId(), $req->params['id'], $status, $req->input('last_position')));
        });

        $r->post('/exercises/{id}/submit', function (Request $req) use ($auth): Response {
            $auth($req);
            $response = (array)($req->input('response') ?? []);
            return Response::success(LearningService::submitExercise(AuthContext::userId(), $req->params['id'], $response));
        });

        $r->post('/checklist-items/{id}/toggle', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(LearningService::toggleChecklistItem(AuthContext::userId(), $req->params['id'], (bool)$req->input('completed')));
        });
    });
};
