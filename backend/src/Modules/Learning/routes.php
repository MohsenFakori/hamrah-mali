<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Learning;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای یادگیری و مدیریت آموزش */
return function (\HamrahMali\Core\Router $router): void {
    $admin = static function (Request $req): array {
        $user = AuthContext::resolve($req);
        if (!$user) throw HttpException::unauthorized();
        AuthContext::require('admin.learning.manage');
        return $user;
    };

    $router->group('/api/v1/admin/learning', function (\HamrahMali\Core\Router $r) use ($admin): void {
        $r->get('/paths', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::listPaths());
        });
        $r->get('/tools', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::listTools());
        });
        $r->get('/assets', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(MediaService::listAssets());
        });
        $r->post('/assets/external', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(MediaService::registerExternal($req->body(), $actor['id']));
        });
        $r->post('/assets/upload', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(MediaService::upload($req->file('file'), $actor['id']));
        });
        $r->post('/paths', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(LearningAdminService::savePath($req->body(), $actor['id']));
        });
        $r->post('/modules', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(LearningAdminService::saveModule($req->body(), $actor['id']));
        });
        $r->get('/lessons/{id}', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::getLesson($req->params['id']));
        });
        $r->get('/lessons/{id}/revisions', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::listRevisions($req->params['id']));
        });
        $r->get('/lessons/{id}/revisions/{revisionId}', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::getRevision($req->params['id'], $req->params['revisionId']));
        });
        $r->post('/lessons', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(LearningAdminService::saveLesson($req->body(), $actor['id']));
        });
        $r->post('/lessons/{id}/blocks', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $blocks = $req->input('blocks', []);
            return Response::success(LearningAdminService::saveBlocks($req->params['id'], is_array($blocks) ? $blocks : [], $actor['id']));
        });
        $r->post('/lessons/{id}/exercises', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $exercises = $req->input('exercises', []);
            return Response::success(LearningAdminService::saveExercises($req->params['id'], is_array($exercises) ? $exercises : [], $actor['id']));
        });
        $r->post('/lessons/{id}/checklists', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $checklists = $req->input('checklists', []);
            return Response::success(LearningAdminService::saveChecklists($req->params['id'], is_array($checklists) ? $checklists : [], $actor['id']));
        });
        $r->get('/lessons/{id}/submissions', function (Request $req) use ($admin): Response {
            $admin($req);
            return Response::success(LearningAdminService::listExerciseSubmissions($req->params['id']));
        });
        $r->post('/exercise-submissions/{id}/review', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $result = $req->input('result', []);
            return Response::success(LearningAdminService::reviewExerciseSubmission($req->params['id'], is_array($result) ? $result : [], $actor['id']));
        });
        $r->post('/lessons/{id}/requirements', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $requirements = $req->input('requirements', []);
            return Response::success(LearningAdminService::saveRequirements($req->params['id'], is_array($requirements) ? $requirements : [], $actor['id']));
        });
        $r->post('/lessons/{id}/tools', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $tools = $req->input('tools', []);
            return Response::success(LearningAdminService::saveToolLinks($req->params['id'], is_array($tools) ? $tools : [], $actor['id']));
        });
        $r->post('/lessons/{id}/engagements', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            $forms = $req->input('forms', []);
            return Response::success(LearningAdminService::saveEngagements($req->params['id'], is_array($forms) ? $forms : [], $actor['id']));
        });
        $r->post('/lessons/{id}/publish', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            return Response::success(LearningAdminService::publishLesson($req->params['id'], $actor['id']));
        });
        $r->post('/lessons/{id}/archive', function (Request $req) use ($admin): Response {
            $actor = $admin($req);
            LearningAdminService::archiveLesson($req->params['id'], $actor['id']);
            return Response::success(['archived' => true]);
        });
    });

    $router->group('/api/v1/learning', function (\HamrahMali\Core\Router $r): void {
        $auth = static fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('/media/{id}', function (Request $req): Response {
            return MediaService::deliver($req->params['id'], $req->queryParam('token'), $req->header('range'));
        });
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
                AuthContext::userId(), $req->params['id'],
                $parentId !== null && $parentId !== '' ? (string)$parentId : null, $body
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
            return Response::success(LearningService::submitExercise(AuthContext::userId(), $req->params['id'], (array)$req->input('response', [])));
        });
        $r->post('/checklist-items/{id}/toggle', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(LearningService::toggleChecklistItem(AuthContext::userId(), $req->params['id'], (bool)$req->input('completed')));
        });
    });
};
