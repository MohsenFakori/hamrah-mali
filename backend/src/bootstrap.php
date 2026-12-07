<?php

declare(strict_types=1);

/** bootstrap — بارگذاری همه ماژول‌ها و Core */

spl_autoload_register(function (string $class): void {
    $prefix = 'HamrahMali\\';
    if (str_starts_with($class, $prefix)) {
        $rel = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = __DIR__ . '/' . $rel . '.php';
        if (is_file($file)) require $file;
    }
});

// بارگذاری تنظیمات محلی backend/.env بدون وابستگی خارجی؛ متغیرهای سیستم اولویت دارند.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$name, $value] = array_map('trim', explode('=', $line, 2));
        if ($name === '' || getenv($name) !== false) continue;
        if (strlen($value) >= 2 && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $value = substr($value, 1, -1);
        }
        $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }
}

date_default_timezone_set('UTC');

// محیط — پیش‌فرض production؛ در sandbox development
$_ENV['APP_ENV'] ??= getenv('APP_ENV') ?: 'production';
$_ENV['DB_DRIVER'] ??= getenv('DB_DRIVER') ?: 'sqlite';
