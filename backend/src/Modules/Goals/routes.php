<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Goals;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;
use HamrahMali\Core\Validator;

/** مسیرهای اهداف/بودجه — /api/v1/goals/* (فاز ۷) */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/goals', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(GoalsService::list(AuthContext::userId()));
        });

        $r->post('', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new Validator())->required($req->body(), ['title', 'target_amount'])->amountString($req->input('target_amount'), 'target_amount');
            $v->throwIfInvalid();
            return Response::success(GoalsService::create(AuthContext::userId(), $req->body()));
        });

        $r->patch('/{id}', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(GoalsService::update(AuthContext::userId(), $req->params['id'], $req->body()));
        });

        $r->post('/{id}/decision', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new Validator())->required($req->body(), ['decision'])->oneOf($req->input('decision'), ['accept', 'reject', 'defer'], 'decision');
            $v->throwIfInvalid();
            return Response::success(GoalsService::decide(AuthContext::userId(), $req->params['id'], (string)$req->input('decision')));
        });

        $r->post('/{id}/allocations', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new Validator())->required($req->body(), ['source_type', 'source_id', 'allocated_amount'])->amountString($req->input('allocated_amount'), 'allocated_amount');
            $v->throwIfInvalid();
            return Response::success(GoalsService::allocate(AuthContext::userId(), $req->params['id'], $req->body()));
        });

        $r->get('/budget-compare', function (Request $req) use ($auth): Response {
            $auth($req);
            $period = (string)($req->queryParam('period') ?? gmdate('Y-m'));
            return Response::success(GoalsService::budgetCompare(AuthContext::userId(), $period));
        });
    });
};
