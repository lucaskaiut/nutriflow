<?php

namespace App\Modules\Food\Support;

use App\Modules\Food\Enums\FoodSource;
use App\Modules\Food\Models\Food;
use App\Modules\Food\Models\FoodCategory;
use App\Modules\Food\Models\FoodNutrient;
use App\Modules\Food\Models\FoodPortion;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Grava o cache local da TBCA em foods / food_nutrients / food_portions. Idempotente pelo código da fonte. */
class TbcaFoodStore
{
    public function __construct(private readonly TbcaFoodMapper $mapper) {}

    public function importFile(string $path): int
    {
        $handle = fopen($path, 'r') ?: throw new RuntimeException("Não foi possível ler {$path}.");
        $count = 0;
        $batch = [];

        try {
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $row = json_decode($line, true);
                if (! is_array($row) || ! isset($row['code'])) {
                    continue;
                }
                $batch[] = $row;
                if (count($batch) >= 40) {
                    $count += $this->flush($batch);
                    $batch = [];
                }
            }
        } finally {
            fclose($handle);
        }

        return $count + $this->flush($batch);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function flush(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $this->upsert($row);
            }
        });

        return count($rows);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public function upsert(array $row): Food
    {
        $food = Food::query()->withTrashed()->updateOrCreate(
            ['source' => FoodSource::TBCA->value, 'source_ref' => $row['code']],
            [
                'user_id' => null,
                'food_category_id' => $this->categoryId(isset($row['group']) ? (string) $row['group'] : null),
                'name' => (string) $row['name'],
                'description' => $row['scientific_name'] ?? null,
                'reference_amount' => '100',
                'reference_unit' => 'g',
                'kcal' => $row['kcal'] ?? null,
                'protein_g' => $row['protein_g'] ?? null,
                'carbs_g' => $row['carbs_g'] ?? null,
                'fat_g' => $row['fat_g'] ?? null,
                'fiber_g' => $row['fiber_g'] ?? null,
            ],
        );

        if ($food->trashed()) {
            $food->restore();
        }

        $this->syncExtras($food, is_array($row['extra'] ?? null) ? $row['extra'] : []);
        $this->syncPortions($food, is_array($row['portions'] ?? null) ? $row['portions'] : []);

        return $food;
    }

    /**
     * @param  array<string, string>  $extra
     */
    private function syncExtras(Food $food, array $extra): void
    {
        $keys = [];
        foreach ($extra as $nutrient => $amount) {
            if ($amount === null || $amount === '') {
                continue;
            }
            $nutrient = (string) $nutrient;
            FoodNutrient::query()->updateOrCreate(
                ['food_id' => $food->id, 'nutrient' => $nutrient],
                ['amount' => (string) $amount, 'unit' => $this->unit($nutrient)],
            );
            $keys[] = $nutrient;
        }

        $stale = FoodNutrient::query()->where('food_id', $food->id);
        if ($keys !== []) {
            $stale->whereNotIn('nutrient', $keys);
        }
        $stale->delete();
    }

    /**
     * @param  list<array{label?: string, amount?: string}>  $portions
     */
    private function syncPortions(Food $food, array $portions): void
    {
        $keep = [];
        foreach ($portions as $portion) {
            $label = trim((string) ($portion['label'] ?? ''));
            $amount = (string) ($portion['amount'] ?? '');
            if ($label === '' || $amount === '') {
                continue;
            }
            $row = FoodPortion::query()->updateOrCreate(
                ['food_id' => $food->id, 'user_id' => null, 'label' => mb_substr($label, 0, 160)],
                ['amount' => $amount],
            );
            $keep[] = $row->id;
        }

        $stale = FoodPortion::query()->where('food_id', $food->id)->whereNull('user_id');
        if ($keep !== []) {
            $stale->whereNotIn('id', $keep);
        }
        $stale->delete();
    }

    private function unit(string $nutrient): string
    {
        return match (true) {
            str_ends_with($nutrient, '_mg') => 'mg',
            str_ends_with($nutrient, '_mcg') => 'mcg',
            default => 'g',
        };
    }

    private function categoryId(?string $group): ?int
    {
        $slug = $this->mapper->categorySlug($group);
        $id = FoodCategory::query()->where('slug', $slug)->value('id')
            ?? FoodCategory::query()->where('slug', 'outros')->value('id');

        return $id !== null ? (int) $id : null;
    }
}
