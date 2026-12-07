<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/** شناسه‌های UUID v4 سمت سرور + ابزار مشترک */
final class Uuid
{
    public static function v4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    public static function isValid(string $u): bool
    {
        return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $u);
    }

    public static function tokenHex(int $bytes = 32): string { return bin2hex(random_bytes($bytes)); }
}
