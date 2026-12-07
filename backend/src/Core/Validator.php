<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/** اعتبارسنجی سمت سرور — PRD 10.1: validation برای همه ورودی‌ها */
final class Validator
{
    private array $errors = [];

    public function required(array $data, array $fields): self
    {
        foreach ($fields as $f) {
            if (!isset($data[$f]) || $data[$f] === '' || $data[$f] === null) {
                $this->errors[$f] = 'این فیلد الزامی است.';
            }
        }
        return $this;
    }

    public function mobile(?string $value, string $field = 'mobile'): self
    {
        if ($value !== null && $value !== '' && !preg_match('/^09\d{9}$/', $value)) {
            $this->errors[$field] = 'شماره موبایل باید با ۰۹ شروع شود و ۱۱ رقم باشد.';
        }
        return $this;
    }

    public function email(?string $value, string $field = 'email'): self
    {
        if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = 'قالب ایمیل معتبر نیست.';
        }
        return $this;
    }

    public function password(?string $value, string $field = 'password'): self
    {
        if ($value !== null && strlen($value) < 8) {
            $this->errors[$field] = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
        }
        return $this;
    }

    public function intMin(?int $value, int $min, string $field): self
    {
        if ($value !== null && $value < $min) {
            $this->errors[$field] = "مقدار باید حداقل {$min} باشد.";
        }
        return $this;
    }

    public function amountString(mixed $value, string $field): self
    {
        if ($value === null) return $this;
        if (is_int($value)) return $this;
        if (is_string($value) && preg_match('/^-?\d{1,16}$/', $value)) return $this;
        $this->errors[$field] = 'مبلغ باید عدد صحیح باشد.';
        return $this;
    }

    public function oneOf(mixed $value, array $allowed, string $field): self
    {
        if ($value !== null && !in_array($value, $allowed, true)) {
            $this->errors[$field] = 'مقدار مجاز نیست.';
        }
        return $this;
    }

    public function date(mixed $value, string $field): self
    {
        if ($value !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$value)) {
            $this->errors[$field] = 'قالب تاریخ باید YYYY-MM-DD باشد.';
        }
        return $this;
    }

    public function periodKey(mixed $value, string $field = 'period_key'): self
    {
        if ($value !== null && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$value)) {
            $this->errors[$field] = 'قالب ماه باید YYYY-MM باشد.';
        }
        return $this;
    }

    public function fails(): bool { return $this->errors !== []; }
    public function errors(): array { return $this->errors; }

    public function throwIfInvalid(): void
    {
        if ($this->errors) {
            throw HttpException::unprocessable('داده‌های ارسالی معتبر نیستند.', $this->errors);
        }
    }
}
