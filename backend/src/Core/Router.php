<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/** Router با پشتیبانی از پارامتر مسیر {id} و گروه‌بندی prefix */
final class Router
{
    /** @var array<string, array<string, array{handler:callable, middleware:array<string>}>> */
    private array $routes = [];
    /** @var array<string, callable> */
    private array $middleware = [];

    public function addMiddleware(string $name, callable $fn): void
    {
        $this->middleware[$name] = $fn;
    }

    public function group(string $prefix, callable $register): void
    {
        $sub = new self();
        $register($sub);
        foreach ($sub->routes as $method => $routes) {
            foreach ($routes as $pattern => $def) {
                $this->routes[$method][$prefix . $pattern] = $def;
            }
        }
    }

    public function get(string $pattern, callable $handler, array $middleware = []): void
    { $this->add('GET', $pattern, $handler, $middleware); }
    public function post(string $pattern, callable $handler, array $middleware = []): void
    { $this->add('POST', $pattern, $handler, $middleware); }
    public function put(string $pattern, callable $handler, array $middleware = []): void
    { $this->add('PUT', $pattern, $handler, $middleware); }
    public function patch(string $pattern, callable $handler, array $middleware = []): void
    { $this->add('PATCH', $pattern, $handler, $middleware); }
    public function delete(string $pattern, callable $handler, array $middleware = []): void
    { $this->add('DELETE', $pattern, $handler, $middleware); }

    private function add(string $method, string $pattern, callable $handler, array $middleware): void
    {
        $this->routes[$method][$pattern] = ['handler' => $handler, 'middleware' => $middleware];
    }

    public function dispatch(Request $request): Response
    {
        $path = rtrim($request->path(), '/') ?: '/';
        $method = $request->method();
        if ($method === 'HEAD') $method = 'GET';

        // OPTIONS preflight
        if ($request->method() === 'OPTIONS') {
            return (new Response(204))->withHeader('Allow', 'GET,POST,PUT,PATCH,DELETE,OPTIONS');
        }

        $methodRoutes = $this->routes[$method] ?? [];
        foreach ($methodRoutes as $pattern => $def) {
            $params = $this->match($pattern, $path);
            if ($params !== null) {
                $request->params = $params; // @phpstan-ignore-line
                return $this->runMiddleware($def['middleware'], $request, fn(Request $r): Response => ($def['handler'])($r));
            }
        }
        if (isset($this->routes[$method]) && $this->hasPatternForOtherMethod($path, $method)) {
            throw HttpException::notFound('مسیر یافت نشد: ' . $path);
        }
        throw HttpException::notFound('مسیر یافت نشد: ' . $path);
    }

    private function hasPatternForOtherMethod(string $path, string $method): bool
    {
        foreach ($this->routes as $m => $routes) {
            if ($m === $method) continue;
            foreach ($routes as $pattern => $_) {
                if ($this->match($pattern, $path) !== null) return true;
            }
        }
        return false;
    }

    /** @return array<string,string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#u';
        if (preg_match($regex, $path, $m)) {
            $params = [];
            foreach ($m as $k => $v) {
                if (is_string($k)) $params[$k] = $v;
            }
            return $params;
        }
        return null;
    }

    private function runMiddleware(array $names, Request $request, callable $core): Response
    {
        $next = $core;
        foreach (array_reverse($names) as $name) {
            $mw = $this->middleware[$name] ?? null;
            if ($mw === null) throw new \LogicException("middleware '$name' not registered");
            $inner = $next;
            $next = fn(Request $r): Response => ($mw)($r, $inner);
        }
        return $next($request);
    }
}
