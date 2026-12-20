<?php

namespace App\Filament\Resources\BlogPosts\Schemas;

use App\Support\BlogAuthors;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class BlogPostForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('عنوان نوشته')->required()->maxLength(255),
            TextInput::make('slug')
                ->label('نامک')
                ->helperText('اگر خالی بماند، از عنوان ساخته می‌شود. از حروف، اعداد و خط تیره استفاده کنید.')
                ->maxLength(180)
                ->regex('/^[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*$/uD')
                ->unique(ignoreRecord: true),
            TextInput::make('author')->label('نام نویسنده')->default(BlogAuthors::DEFAULT_NAME)->datalist(BlogAuthors::names())->required()->maxLength(120),
            TextInput::make('category')->label('دسته‌بندی')->maxLength(80),
            Textarea::make('excerpt')->label('خلاصه برای فهرست وبلاگ')->required()->rows(3)->maxLength(500)->columnSpanFull(),
            RichEditor::make('body')
                ->label('متن نوشته')
                ->required()
                ->toolbarButtons([
                    ['bold', 'italic', 'underline', 'link'],
                    ['h2', 'h3', 'blockquote', 'bulletList', 'orderedList'],
                    ['undo', 'redo'],
                ])
                ->columnSpanFull(),
            FileUpload::make('cover_path')
                ->label('تصویر شاخص')
                ->disk('public')
                ->directory('blog')
                ->visibility('public')
                ->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)
                ->preventFilePathTampering()
                ->columnSpanFull(),
            Toggle::make('is_published')
                ->label('انتشار در سایت')
                ->helperText('اگر خاموش باشد، نوشته فقط در پنل به‌صورت پیش‌نویس می‌ماند.')
                ->default(false),
            DateTimePicker::make('published_at')
                ->label('زمان انتشار به وقت تهران')
                ->timezone('Asia/Tehran')
                ->seconds(false)
                ->helperText('برای انتشار فوری، انتشار را روشن کنید و زمان را خالی بگذارید.'),
        ]);
    }
}
