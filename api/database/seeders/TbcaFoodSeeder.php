<?php

namespace Database\Seeders;

use App\Modules\Food\Support\TbcaFoodStore;
use Illuminate\Database\Seeder;

/** Recarrega a TBCA a partir do cache local (database/data/tbca/foods.jsonl). Não baixa a internet. */
class TbcaFoodSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/tbca/foods.jsonl');
        if (! is_file($path)) {
            $this->command?->warn('TBCA ausente. Rode: php artisan tbca:import');

            return;
        }

        $count = app(TbcaFoodStore::class)->importFile($path);
        $this->command?->info("TBCA: {$count} alimentos.");
    }
}
