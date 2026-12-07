<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Identity;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;
use HamrahMali\Core\Validator;

/** مسیرهای احراز هویت — /api/v1/auth/* */
return function (\HamrahMali\Core\Router $router): void {
    (require __DIR__ . '/profile_routes.php')($router);
    $router->group('/api/v1/auth', function (\HamrahMali\Core\Router $r): void {

        // ورود و عضویت مستقل مدیران — ثبت‌نام فقط با دعوت‌نامه سروری
        $r->post('/admin/register', function (Request $req): Response {
            $v = (new Validator())
                ->required($req->body(), ['mobile', 'password', 'invite_code'])
                ->mobile($req->input('mobile'))
                ->password($req->input('password'));
            $v->throwIfInvalid();
            $inviteLimiter = new \\HamrahMali\\Core\\RateLimiter(5, 60, 900);
            $inviteLimiter->check('admin-register:' . $req->ip());
            return Response::success(AuthService::registerAdmin(
                $req->input('mobile'),
                $req->input('password'),
                $req->input('display_name'),
                (string)$req->input('invite_code')
            ));
        });

        $r->post('/admin/login', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['mobile', 'password'])->mobile($req->input('mobile'));
            $v->throwIfInvalid();
            $limiter = new \\HamrahMali\\Core\\RateLimiter(5, 60, 900);
            $key = 'admin-login:' . $req->input('mobile') . ':' . $req->ip();
            $limiter->check($key);
            $result = AuthService::loginWithPassword($req->input('mobile'), $req->input('password'), 'admin');
            $limiter->reset($key);
            return Response::success($result);
        });

        $r->post('/register', function (Request $req): Response {
            $v = (new Validator())
                ->required($req->body(), ['mobile', 'password'])
                ->mobile($req->input('mobile'))
                ->password($req->input('password'));
            $v->throwIfInvalid();
            $result = AuthService::register(
                $req->input('mobile'),
                $req->input('password'),
                $req->input('display_name')
            );
            return Response::success($result);
        });

        $r->post('/login', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['mobile', 'password']);
            $v->throwIfInvalid();
            $limiter = new \HamrahMali\Core\RateLimiter(5, 60, 900);
            $limiter->check('login:' . $req->input('mobile') . ':' . $req->ip());
            $result = AuthService::loginWithPassword($req->input('mobile'), $req->input('password'), 'user');
            $limiter->reset('login:' . $req->input('mobile') . ':' . $req->ip());
            return Response::success($result);
        });

        $r->post('/otp/request', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['mobile', 'purpose'])->mobile($req->input('mobile'));
            $v->throwIfInvalid();
            $purpose = $req->input('purpose');
            if (!in_array($purpose, ['login', 'recovery', 'verify_mobile'], true)) {
                throw HttpException::unprocessable('نوع درخواست کد معتبر نیست.');
            }
            return Response::success(AuthService::requestOtp($req->input('mobile'), $purpose));
        });

        $r->post('/otp/login', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['challenge_id', 'code']);
            $v->throwIfInvalid();
            return Response::success(AuthService::loginWithOtp($req->input('challenge_id'), $req->input('code')));
        });

        $r->post('/otp/verify', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['challenge_id', 'code']);
            $v->throwIfInvalid();
            $res = AuthService::verifyOtp($req->input('challenge_id'), $req->input('code'), 'verify_mobile');
            $pdo = \HamrahMali\Core\Database::pdo();
            $pdo->prepare('UPDATE users SET mobile_verified_at = COALESCE(mobile_verified_at, ?), status = ?, updated_at = ? WHERE id = ?')
                ->execute([gmdate('c'), 'active', gmdate('c'), $res['user_id']]);
            return Response::success(['verified' => true]);
        });

        $r->post('/recover', function (Request $req): Response {
            $v = (new Validator())->required($req->body(), ['mobile', 'code', 'new_password'])->mobile($req->input('mobile'));
            $v->throwIfInvalid();
            $res = AuthService::verifyOtp($req->input('code') === null ? '' : $req->input('challenge_id') ?? '', (string)$req->input('code'), 'recovery');
            $pdo = \HamrahMali\Core\Database::pdo();
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
                ->execute([password_hash((string)$req->input('new_password'), PASSWORD_BCRYPT, ['cost' => 12]), gmdate('c'), $res['user_id']]);
            \HamrahMali\Core\Logger::instance()->info('auth.recovery_done', ['user_id' => $res['user_id']]);
            return Response::success(['recovered' => true]);
        });

        $r->post('/logout', function (Request $req): Response {
            AuthContext::resolve($req);
            AuthContext::logoutCurrentToken();
            return Response::success(['logged_out' => true]);
        });
    });
};
