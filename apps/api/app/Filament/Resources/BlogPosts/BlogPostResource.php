<?php

namespace App\Filament\Resources\BlogPosts;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Models\BlogPost;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BlogPostResource extends Resource
{
    protected static ?string $model = BlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = 'محتوا';

    protected static ?string $modelLabel = 'نوشته';

    protected static ?string $pluralModelLabel = 'نوشته‌های وبلاگ';

    protected static ?string $navigationLabel = 'وبلاگ';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return BlogPostForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('عنوان')->searchable()->wrap(),
                TextColumn::make('category')->label('دسته‌بندی')->searchable(),
                TextColumn::make('author')->label('نویسنده')->searchable(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->state(fn (BlogPost $record): string => match (true) {
                        ! $record->is_published => 'پیش‌نویس',
                        $record->published_at->isFuture() => 'زمان‌بندی‌شده',
                        default => 'منتشرشده',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'منتشرشده' => 'success',
                        'زمان‌بندی‌شده' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('زمان انتشار')->dateTime('Y/m/d H:i', 'Asia/Tehran')->sortable(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogPosts::route('/'),
            'create' => CreateBlogPost::route('/create'),
            'edit' => EditBlogPost::route('/{record}/edit'),
        ];
    }
}
