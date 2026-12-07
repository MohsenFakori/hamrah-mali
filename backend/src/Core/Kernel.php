<?php

declare(strict_types=1);

/**
 * همراه مالی — هسته Modular Monolith (ADR-001)
 * PSR-12؛ بدون وابستگی composer؛ PHP >= 8.1 (target 8.3)
 */

namespace HamrahMali\Core;

final class Kernel
{
    private Router $router;
    private Logger $logger;

    public function __construct()
    {
        $this->router = new Router();
        $this->logger = new Logger();
        $this->registerModules();
    }

    private function registerModules(): void
    {
        // ماژول‌های دامنه — PRD فاز ۱ فعالیت ۵
        foreach (glob(__DIR__ . '/../Modules/*/routes.php') ?: [] as $routesFile) {
            $register = require $routesFile;
            if (is_callable($register)) {
                $register($this->router);
            }
        }
    }

    public function handle(Request $request): Response
    {
        $requestId = $request->requestId();
        $this->logger->info('request.start', [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => $request->path(),
        ]);

        try {
            $response = $this->router->dispatch($request);
        } catch (\Throwable $e) {
            $response = $this->renderThrowable($request, $e, $requestId);
        }

        $response = $response->withHeader('X-Request-Id', $requestId);
        $this->logger->info('request.end', [
            'request_id' => $requestId,
            'status' => $response->status(),
        ]);
        return $response;
    }

    private function renderThrowable(Request $request, \Throwable $e, string $requestId): Response
    {
        $this->logger->error('request.exception', [
            'request_id' => $requestId,
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => basename($e->getFile()) . ':' . $e->getLine(),
        ]);

        $isApi = str_starts_with($request->path(), '/api/');
        $debug = ($_ENV['APP_ENV'] ?? 'production') === 'development';

        if ($e instanceof HttpException) {
            $payload = ['message' => $e->publicMessage(), 'code' => $e->errorCode()];
            if ($e->details()) $payload['details'] = $e->details();
            return Response::error($e->errorCode(), $e->publicMessage(), $e->status(), $e->details() ?: null);
        }

        // عدم افشای stack trace در production — PRD 10.1
        $body = $isApi
            ? Response::json(['message' => 'خطای غیرمنتظره سرور رخ داد. لطفاً دوباره تلاش کنید.', 'code' => 'internal_error'], 500)
            : new Response(500, ['Content-Type' => 'text/plain; charset=utf-8'], 'Server error');
        if ($debug) {
            // فقط در development
            $payload = $isApi ? json_decode($body->body(), true) ?? [] : [];
            $payload['_debug'] = ['exception' => get_class($e), 'message' => $e->getMessage()];
            $body = $isApi ? Response::json($payload, 500) : new Response(500, [], get_class($e) . ': ' . $e->getMessage());
        }
        return $body;
    }
}
