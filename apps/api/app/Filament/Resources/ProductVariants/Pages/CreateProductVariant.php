<?php

namespace App\Filament\Resources\ProductVariants\Pages;

use App\Actions\Catalog\SaveProductVariant;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProductVariant extends CreateRecord
{
    protected static string $resource = ProductVariantResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $product = Product::query()->findOrFail($data['product_id']);

        return app(SaveProductVariant::class)->handle($product, $data, auth()->user());
    }
}
