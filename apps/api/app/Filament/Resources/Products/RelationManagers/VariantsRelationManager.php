<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Actions\Catalog\SaveProductVariant;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use App\Filament\Resources\ProductVariants\Schemas\ProductVariantForm;
use App\Filament\Resources\ProductVariants\Tables\ProductVariantsTable;
use App\Models\ProductVariant;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'وزن‌ها، قیمت و موجودی';

    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->trashed() || ! ProductResource::canEdit($this->getOwnerRecord());
    }

    public function form(Schema $schema): Schema
    {
        return ProductVariantForm::configure($schema, forOwner: true);
    }

    public function table(Table $table): Table
    {
        return ProductVariantsTable::configure($table)
            ->modelLabel('واریانت')
            ->headerActions([
                CreateAction::make()
                    ->label('افزودن وزن و واریانت')
                    ->visible(fn (): bool => ! $this->isReadOnly() && ProductVariantResource::canCreate())
                    ->using(fn (array $data): ProductVariant => app(SaveProductVariant::class)
                        ->handle($this->getOwnerRecord(), $data, auth()->user())),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (ProductVariant $record) => ProductVariantResource::getUrl('view', ['record' => $record])),
                EditAction::make()->url(fn (ProductVariant $record) => ProductVariantResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
