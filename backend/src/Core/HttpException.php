<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/** خطای HTTP معنادار با پیام عمومی + کد خطا + جزئیات اعتبارسنجی */
class HttpException extends \RuntimeException
{
    public function __construct(
        private readonly int $httpStatus,
        private readonly string $errorCode,
        private readonly string $publicMessage,
        private readonly array $errorDetails = [],
    ) {
        parent::__construct($publicMessage);
    }

    public function status(): int { return $this->httpStatus; }
    public function errorCode(): string { return $this->errorCode; }
    public function publicMessage(): string { return $this->publicMessage; }
    public function details(): array { return $this->errorDetails; }

    public static function badRequest(string $msg = 'درخواست نامعتبر است.', array $details = []): self
    { return new self(400, 'bad_request', $msg, $details); }

    public static function unauthorized(string $msg = 'برای این عملیات باید وارد حساب خود شوید.'): self
    { return new self(401, 'unauthorized', $msg); }

    public static function forbidden(string $msg = 'دسترسی به این بخش مجاز نیست.', array $details = []): self
    { return new self(403, 'forbidden', $msg, $details); }

    public static function notFound(string $msg = 'موردی یافت نشد.'): self
    { return new self(404, 'not_found', $msg); }

    public static function conflict(string $msg, array $details = []): self
    { return new self(409, 'conflict', $msg, $details); }

    public static function unprocessable(string $msg, array $details = []): self
    { return new self(422, 'validation_failed', $msg, $details); }

    public static function tooManyRequests(string $msg, int $retryAfter = 60): self
    { return new self(429, 'rate_limited', $msg, ['retry_after' => $retryAfter]); }
}
