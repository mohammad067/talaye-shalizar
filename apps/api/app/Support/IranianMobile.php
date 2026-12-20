<?php

namespace App\Support;

final class IranianMobile
{
    public static function digits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    public static function local(string $value): string
    {
        $cleaned = preg_replace('/[\s().\-\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', self::digits($value)) ?? $value;

        return preg_match('/^(?:(?:\+98|0098|98)0?|0)?(9[0-9]{9})$/D', $cleaned, $match)
            ? '0'.$match[1]
            : $cleaned;
    }

    public static function international(string $value): string
    {
        $local = self::local($value);

        return preg_match('/^09[0-9]{9}$/D', $local) ? '+98'.substr($local, 1) : $local;
    }
}
