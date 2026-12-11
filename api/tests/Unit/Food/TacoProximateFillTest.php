<?php

namespace Tests\Unit\Food;

use App\Modules\Food\Enums\FoodSource;
use App\Modules\Food\Models\Food;
use Database\Seeders\FoodCategorySeeder;
use Database\Seeders\TacoFoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Garante que alimentos TACO com proximate vazio recebem o fill documentado
 * (ex.: leite desnatado UHT via TBCA) sem inventar valores sem fonte.
 */
class TacoProximateFillTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_tbca_proximate_for_skim_uht_milk_and_leaves_unfilled_items_null(): void
    {
        $this->seed([FoodCategorySeeder::class, TacoFoodSeeder::class]);

        $skim = Food::query()
            ->where('source', FoodSource::TACO)
            ->where('source_ref', '457')
            ->firstOrFail();

        $this->assertSame('Leite, de vaca, desnatado, UHT', $skim->name);
        $this->assertEquals(38.0, (float) $skim->kcal);
        $this->assertEquals(2.98, (float) $skim->protein_g);
        $this->assertEquals(5.95, (float) $skim->carbs_g);
        $this->assertEquals(0.36, (float) $skim->fat_g);

        $whole = Food::query()
            ->where('source', FoodSource::TACO)
            ->where('source_ref', '458')
            ->firstOrFail();
        $this->assertEquals(62.0, (float) $whole->kcal);

        $salt = Food::query()
            ->where('source', FoodSource::TACO)
            ->where('source_ref', '516')
            ->firstOrFail();
        $this->assertEquals(0.0, (float) $salt->kcal);

        $pineappleYogurt = Food::query()
            ->where('source', FoodSource::TACO)
            ->where('source_ref', '450')
            ->firstOrFail();
        $this->assertNull($pineappleYogurt->kcal);

        $greenCoconut = Food::query()
            ->where('source', FoodSource::TACO)
            ->where('source_ref', '591')
            ->firstOrFail();
        $this->assertNull($greenCoconut->kcal);

        $stillMissing = Food::query()
            ->where('source', FoodSource::TACO)
            ->whereNull('kcal')
            ->count();
        $this->assertSame(2, $stillMissing);
    }

    public function test_apply_proximate_fill_never_overrides_existing_taco_values(): void
    {
        $seeder = new TacoFoodSeeder;
        $method = new ReflectionMethod(TacoFoodSeeder::class, 'applyProximateFill');
        $method->setAccessible(true);

        $merged = $method->invoke($seeder, [
            'foodId' => '457',
            'moisture' => '',
            'kcal' => '12',
            'kJ' => '',
            'protein' => '',
            'lipids' => '',
            'carbohydrates' => '',
            'dietaryFiber' => '',
        ], [
            'foodId' => '457',
            'moisture' => '89.9',
            'kcal' => '38',
            'kJ' => '165',
            'protein' => '2.98',
            'lipids' => '0.36',
            'carbohydrates' => '5.95',
            'dietaryFiber' => '0.00',
        ]);

        $this->assertSame('12', $merged['kcal']);
        $this->assertSame('89.9', $merged['moisture']);
        $this->assertSame('2.98', $merged['protein']);
    }
}
