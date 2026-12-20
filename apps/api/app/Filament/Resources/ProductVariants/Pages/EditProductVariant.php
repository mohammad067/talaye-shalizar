<?php

namespace App\Filament\Resources\ProductVariants\Pages;

use App\Actions\Catalog\SaveProductVariant;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProductVariant extends EditRecord
{
    protected static string $resource = ProductVariantResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['stock_on_hand'] = $this->record->inventoryItem?->on_hand ?? 0;
        $data['original_stock'] = $data['stock_on_hand'];

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(SaveProductVariant::class)->handle($record->product, $data, auth()->user(), $record);
        $this->data['original_stock'] = $data['stock_on_hand'];

        return $record->refresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
