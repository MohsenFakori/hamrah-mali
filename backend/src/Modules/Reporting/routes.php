<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Reporting;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;

/** مسیرهای گزارش — /api/v1/reports/* (فاز ۱۰/۱۷) */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/reports', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        $r->get('', function (Request $req) use ($auth): Response {
            $auth($req);
            $from = (string)($req->queryParam('from') ?? gmdate('Y-m', strtotime('-11 months')));
            $to = (string)($req->queryParam('to') ?? gmdate('Y-m'));
            return Response::success(ReportingService::report(AuthContext::userId(), $from, $to));
        });

        $r->post('/forecast', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new \HamrahMali\Core\Validator())
                ->required($req->body(), ['monthly_income', 'monthly_expense', 'months'])
                ->amountString($req->input('monthly_income'), 'monthly_income')
                ->amountString($req->input('monthly_expense'), 'monthly_expense');
            $v->throwIfInvalid();
            $months = (int)$req->input('months');
            if ($months < 1 || $months > 120) throw HttpException::unprocessable('بازه پیش‌بینی ۱ تا ۱۲۰ ماه باشد.');
            return Response::success(ReportingService::forecast(
                AuthContext::userId(),
                (int)$req->input('monthly_income'),
                (int)$req->input('monthly_expense'),
                $months,
                (float)($req->input('annual_growth_rate') ?? 0)
            ));
        });

        $r->get('/export/excel', function (Request $req) use ($auth): void {
            $user = $auth($req);
            $from = (string)($req->queryParam('from') ?? gmdate('Y-m', strtotime('-11 months')));
            $to = (string)($req->queryParam('to') ?? gmdate('Y-m'));
            $bytes = ReportingService::excelReport(AuthContext::userId(), $from, $to);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="hamrah-mali-report.xlsx"');
            header('Content-Length: ' . strlen($bytes));
            echo $bytes;
            exit;
        });

        $r->get('/export/pdf', function (Request $req) use ($auth): void {
            $user = $auth($req);
            $from = (string)($req->queryParam('from') ?? gmdate('Y-m', strtotime('-11 months')));
            $to = (string)($req->queryParam('to') ?? gmdate('Y-m'));
            $html = ReportingService::pdfHtmlReport(AuthContext::userId(), $from, $to);
            // خروجی HTML آماده چاپ (RTL) — قابل تبدیل به PDF با headless chrome در محیط production
            header('Content-Type: text/html; charset=utf-8');
            header('Content-Disposition: inline; filename="hamrah-mali-report.html"');
            echo $html;
            exit;
        });
    });
};
