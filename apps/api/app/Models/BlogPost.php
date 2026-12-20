<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class BlogPost extends Model
{
    protected $fillable = [
        'title', 'slug', 'category', 'author', 'excerpt', 'body',
        'cover_path', 'is_published', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $post): void {
            if (blank($post->slug)) {
                $base = Str::limit(Str::slug($post->title, '-', null), 160, '');
                $post->slug = trim($base, '-') ?: 'post';

                if (self::where('slug', $post->slug)->exists()) {
                    $post->slug .= '-'.Str::lower(Str::random(10));
                }
            }

            if ($post->is_published && ! $post->published_at) {
                $post->published_at = now();
            }
        });
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true)->where('published_at', '<=', now());
    }
}
