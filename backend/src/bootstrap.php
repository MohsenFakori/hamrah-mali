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

date_default_timezone_set('UTC');

// محیط — پیش‌فرض production؛ در sandbox development
$_ENV['APP_ENV'] ??= getenv('APP_ENV') ?: 'production';
$_ENV['DB_DRIVER'] ??= getenv('DB_DRIVER') ?: 'sqlite';
