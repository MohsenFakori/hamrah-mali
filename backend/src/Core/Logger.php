<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/** log ساخت‌یافته با request id — PRD 8.7؛ بدون داده حساس */
final class Logger
{
    private static ?Logger $instance = null;
    private string $logFile;

    public function __construct(?string $logFile = null)
    {
        $this->logFile = $logFile ?? ($_ENV['LOG_FILE'] ?? dirname(__DIR__, 2) . '/storage/logs/app.log');
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function info(string $event, array $ctx = []): void { $this->log('INFO', $event, $ctx); }
    public function error(string $event, array $ctx = []): void { $this->log('ERROR', $event, $ctx); }
    public function warning(string $event, array $ctx = []): void { $this->log('WARN', $event, $ctx); }

    private function log(string $level, string $event, array $ctx): void
    {
        $line = json_encode([
            'ts' => gmdate('c'),
            'level' => $level,
            'event' => $event,
            'ctx' => $ctx,
        ], JSON_UNESCAPED_UNICODE) ?: '{}';
        @file_put_contents($this->logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
