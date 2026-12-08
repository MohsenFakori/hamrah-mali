<?php

declare(strict_types=1);

namespace HamrahMali\Core;

final class Request
{
    private array $query;
    private array $body;
    private array $server;
    private array $headers;
    private array $files;
    private string $requestId;
    public array $params = [];

    public function __construct(
        private readonly string $method,
        private readonly string $path,
        array $query = [],
        array $body = [],
        array $server = [],
        array $headers = [],
        array $files = [],
    ) {
        $this->query = $query;
        $this->body = $body;
        $this->server = $server;
        $this->headers = $headers;
        $this->files = $files;
        $this->requestId = $server['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
    }

    public static function fromGlobals(): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $raw = file_get_contents('php://input') ?: '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
        $body = [];
        if ($raw !== '' && stripos($contentType, 'application/json') !== false) {
            $decoded = json_decode($raw, true);
            $body = is_array($decoded) ? $decoded : [];
        } elseif (stripos($contentType, 'application/x-www-form-urlencoded') !== false || stripos($contentType, 'multipart/form-data') !== false) {
            $body = $_POST;
        }
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($k, 5)));
                $headers[$name] = $v;
            }
        }
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $path,
            $_GET,
            $body,
            $_SERVER,
            $headers,
            $_FILES ?? []
        );
    }

    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function requestId(): string { return $this->requestId; }
    public function query(): array { return $this->query; }
    public function queryParam(string $key, ?string $default = null): ?string
    {
        $v = $this->query[$key] ?? $default;
        return $v === null ? null : (string)$v;
    }
    public function body(): array { return $this->body; }
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }
    public function input(string $key, mixed $default = null): mixed { return $this->body[$key] ?? $default; }
    public function header(string $name): ?string { return $this->headers[strtolower($name)] ?? null; }
    public function server(string $key): ?string { return isset($this->server[$key]) ? (string)$this->server[$key] : null; }
    public function ip(): string { return $this->server('REMOTE_ADDR') ?? '0.0.0.0'; }
    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization') ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return trim($m[1]);
        }
        return null;
    }
}
