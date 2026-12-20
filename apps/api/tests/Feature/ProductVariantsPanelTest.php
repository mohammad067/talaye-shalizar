<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Resources\ProductVariants\Pages\CreateProductVariant;
use App\Filament\Resources\ProductVariants\Pages\EditProductVariant;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductVariantsPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        filament()->setCurrentPanel(filament()->getPanel('admin'));
    }

    private function fields(int $weight): array
    {
        return [
            'sku' => 'TEST-'.$weight, 'title' => 'بسته '.$weight.' گرمی',
            'weight_grams' => $weight, 'price_rials' => $weight * 1000, 'stock_on_hand' => 7,
        ];
    }

    public function test_admin_adds_two_packages_directly_on_the_owner_and_inventory_is_audited(): void
    {
        $product = Product::factory()->create();
        foreach ([1000 => ViewProduct::class, 5000 => EditProduct::class] as $grams => $page) {
            Livewire::test(VariantsRelationManager::class, [
                'ownerRecord' => $product, 'pageClass' => $page,
            ])->callTableAction('create', data: $this->fields($grams))
                ->assertHasNoTableActionErrors();
        }
        $this->assertSame(2, $product->variants()->count());
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk()
            ->assertJsonCount(2, 'data.variants')
            ->assertJsonPath('data.variants.0.availableQuantity', 7)
            ->assertJsonPath('data.variants.1.priceRials', 5000000);
    }

    public function test_standalone_creation_edit_and_reservation_guard(): void
    {
        $product = Product::factory()->create();
        Livewire::test(CreateProductVariant::class)
            ->fillForm(['product_id' => $product->id, ...$this->fields(2000)])
            ->call('create')->assertHasNoFormErrors();
        $variant = ProductVariant::sole();
        $variant->inventoryItem->update(['reserved' => 3]);
        $edit = Livewire::test(EditProductVariant::class, ['record' => $variant->getRouteKey()]);
        $edit->fillForm(['stock_on_hand' => 2, 'price_rials' => 123456])
            ->call('save')->assertHasFormErrors(['stock_on_hand']);
        $this->assertSame(2000000, $variant->fresh()->price_rials);
        $edit->fillForm(['stock_on_hand' => 5, 'price_rials' => 135790])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(135790, $variant->fresh()->price_rials);
        $this->assertSame(2, $variant->inventoryItem->fresh()->availableQuantity());
    }

    public function test_price_edit_does_not_restore_sold_stock_and_conflicting_recounts_are_rejected(): void
    {
        $variant = ProductVariant::factory()->create();
        $stock = $variant->inventoryItem()->create(['on_hand' => 12, 'reserved' => 2]);
        $edit = Livewire::test(EditProductVariant::class, ['record' => $variant->getRouteKey()]);
        $stock->update(['on_hand' => 10]);
        $edit->fillForm(['price_rials' => 123456])->call('save')->assertHasNoFormErrors();
        $this->assertSame(10, $stock->fresh()->on_hand);

        $edit = Livewire::test(EditProductVariant::class, ['record' => $variant->getRouteKey()]);
        $stock->update(['on_hand' => 9]);
        $edit->fillForm(['stock_on_hand' => 15])->call('save')->assertHasFormErrors(['stock_on_hand']);
        $this->assertSame(9, $stock->fresh()->on_hand);
    }

    public function test_invalid_package_and_duplicate_sku_are_rejected(): void
    {
        $variant = ProductVariant::factory()->create(['sku' => 'TEST-0']);
        Livewire::test(VariantsRelationManager::class, [
            'ownerRecord' => $variant->product, 'pageClass' => EditProduct::class,
        ])->callTableAction('create', data: [...$this->fields(0), 'stock_on_hand' => -1])
            ->assertHasTableActionErrors(['sku', 'weight_grams', 'stock_on_hand']);
        $this->assertDatabaseCount('product_variants', 1);
    }
}
