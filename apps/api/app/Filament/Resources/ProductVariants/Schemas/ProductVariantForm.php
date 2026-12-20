<?php

namespace App\Filament\Resources\ProductVariants\Schemas;

use App\Enums\ProductStatus;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProductVariantForm
{
    public static function configure(Schema $schema, bool $forOwner = false): Schema
    {
        return $schema
            ->components([
                Hidden::make('original_stock')->visibleOn('edit'),
                ...($forOwner ? [] : [
                    Select::make('product_id')
                        ->label('محصول')
                        ->relationship('product', 'name')
                        ->searchable()
                        ->preload()
                        ->disabledOn('edit')
                        ->required(),
                ]),
                TextInput::make('sku')
                    ->label('کد یکتای بسته (SKU)')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->required(),
                TextInput::make('title')
                    ->label('عنوان واریانت')
                    ->placeholder('مثلاً بسته ۵ کیلویی')
                    ->maxLength(255)
                    ->required(),
                TextInput::make('weight_grams')
                    ->label('وزن (گرم)')
                    ->required()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(4294967295),
                TextInput::make('price_rials')
                    ->label('قیمت فروش (ریال)')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(9007199254740991),
                TextInput::make('compare_at_price_rials')
                    ->label('قیمت قبل از تخفیف (ریال)')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(9007199254740991),
                TextInput::make('cost_price_rials')
                    ->label('قیمت تمام‌شده (ریال)')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(9007199254740991),
                TextInput::make('stock_on_hand')
                    ->label('موجودی فیزیکی')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(4294967295)
                    ->default(0),
                TextInput::make('position')
                    ->label('ترتیب نمایش')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(4294967295)
                    ->default(0),
                Select::make('status')
                    ->label('وضعیت')
                    ->options(ProductStatus::class)
                    ->default('active')
                    ->required(),
                Toggle::make('tracks_stock')
                    ->label('کنترل موجودی')
                    ->default(true),
                Toggle::make('allows_backorder')
                    ->label('اجازه پیش‌فروش')
                    ->default(false),
                TextInput::make('low_stock_threshold')
                    ->label('هشدار کمبود موجودی')
                    ->required()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(4294967295)
                    ->default(5),
            ]);
    }
}
