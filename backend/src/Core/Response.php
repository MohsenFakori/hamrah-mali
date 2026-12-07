<?php

declare(strict_types=1);

namespace HamrahMali\Core;

final class Response
{
    public function __construct(
        private readonly int $status = 200,
        private array $headers = [],
        private readonly string $body = '',
    ) {}

    public static function json(array $payload, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'], json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
    }

    /** envelope یکسان موفق — PRD 10.1 */
    public static function success(mixed $data = null, array $meta = []): self
    {
        return self::json(['success' => true, 'data' => $data, 'meta' => $meta ?: null], 200);
    }

    /** envelope یکسان خطا — PRD 10.1 */
    public static function error(string $code, string $message, int $status = 400, ?array $details = null): self
    {
        $p = ['success' => false, 'error' => ['code' => $code, 'message' => $message]];
        if ($details !== null) $p['error']['details'] = $details;
        return self::json($p, $status);
    }

    public static function noContent(): self { return new self(204); }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($this->body !== '') {
            echo $this->body;
        }
    }

    public function status(): int { return $this->status; }
    public function body(): string { return $this->body; }
    public function headers(): array { return $this->headers; }
}
