<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * NutriFlow: categorias e a base de referência (TBCA, se o cache local existir; senão TACO).
 * Conta de demonstração apenas em APP_ENV=local.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FoodCategorySeeder::class);
        $this->call(is_file(database_path('data/tbca/foods.jsonl')) ? TbcaFoodSeeder::class : TacoFoodSeeder::class);

        if (app()->environment('local')) {
            $this->call(DemoAccountSeeder::class);
        }
    }
}
