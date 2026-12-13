<?php

namespace Tests\Feature\Food;

use App\Modules\Food\Enums\FoodSource;
use App\Modules\Food\Models\Food;
use App\Modules\Food\Models\FoodNutrient;
use App\Modules\Food\Models\FoodPortion;
use App\Modules\Food\Support\TbcaFoodStore;
use Database\Seeders\FoodCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\NutriFlowAccounts;
use Tests\TestCase;

class TbcaSearchTest extends TestCase
{
    use NutriFlowAccounts;
    use RefreshDatabase;

    public function test_import_stores_reference_food_and_hides_taco_from_search(): void
    {
        $this->seed(FoodCategorySeeder::class);
        $this->actingAsPerson();
        $this->referenceFood('Arroz TACO', '100', '2', '20', '1');

        $food = app(TbcaFoodStore::class)->upsert([
            'code' => 'BRC0001T',
            'name' => 'Banana, nanica, crua (Dole)',
            'scientific_name' => 'Musa sp.',
            'group' => 'Frutas e derivados',
            'kcal' => '98',
            'protein_g' => '1.10',
            'carbs_g' => '22.4',
            'fat_g' => '0.30',
            'fiber_g' => '1.90',
            'extra' => ['cholesterol_mg' => '0.00', 'vitamin_c_mg' => '8.7'],
            'portions' => [
                ['label' => 'Unidade', 'amount' => '80'],
            ],
        ]);

        $this->assertSame(FoodSource::TBCA, $food->source);
        $this->assertSame('frutas', $food->category->slug);
        $this->assertEquals(22.4, (float) $food->carbs_g);
        $this->assertNotNull(FoodNutrient::query()->where('food_id', $food->id)->where('nutrient', 'vitamin_c_mg')->first());
        $portion = FoodPortion::query()->where('food_id', $food->id)->whereNull('user_id')->first();
        $this->assertSame('Unidade', $portion->label);
        $this->assertEquals(80, (float) $portion->amount);

        $names = array_column($this->getJson('/api/foods?per_page=100')->json('data'), 'name');
        $this->assertContains('Banana, nanica, crua (Dole)', $names);
        $this->assertNotContains('Arroz TACO', $names);

        $this->getJson('/api/foods/'.$this->tacoId())->assertOk();
    }

    private function tacoId(): string
    {
        return Food::query()->where('source', FoodSource::TACO)->where('name', 'Arroz TACO')->firstOrFail()->uuid;
    }
}
