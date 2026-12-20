<?php

namespace App\Support;

final class BlogAuthors
{
    public const DEFAULT_NAME = 'محمد مهدی رضائی';

    // Only attach a biography to a known byline. Free-text contributors keep their own name.
    private const PROFILES = [
        'mohammad-mehdi-rezaei' => [
            'name' => self::DEFAULT_NAME,
            'bio' => 'محمد مهدی رضائی ۱۰ سال در زمینهٔ برنج فعالیت کرده است. در وبلاگ طلای شالیزار از تفاوت برنج‌های شمال، نکات خرید و روش‌های پخت برنج ایرانی می‌نویسد.',
        ],
    ];

    public static function names(): array
    {
        return array_column(self::PROFILES, 'name');
    }

    public static function bySlug(string $slug): ?array
    {
        return isset(self::PROFILES[$slug]) ? ['slug' => $slug, ...self::PROFILES[$slug]] : null;
    }

    public static function byName(string $name): ?array
    {
        foreach (self::PROFILES as $slug => $profile) {
            if ($profile['name'] === $name) {
                return self::bySlug($slug);
            }
        }

        return null;
    }
}
