<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Search;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای جست‌وجو — فاز ۱۶ */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/search', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('', function (Request $req) use ($auth): Response {
            $auth($req);
            $q = trim((string)($req->queryParam('q') ?? ''));
            if (mb_strlen($q) < 2) {
                return Response::success(['results' => [], 'query' => $q]);
            }
            return Response::success(SearchService::query(AuthContext::userId(), $q));
        });

        $r->post('/rebuild', function (Request $req) use ($auth): Response {
            $auth($req);
            $count = SearchService::rebuildForUser(AuthContext::userId());
            return Response::success(['indexed' => $count]);
        });
    });
};
