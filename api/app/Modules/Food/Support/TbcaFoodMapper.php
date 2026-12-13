<?php

namespace App\Modules\Food\Support;

/**
 * Monta o registro local a partir da listagem e do detalhe da TBCA.
 * Carboidrato disponível tem prioridade sobre o total, que inclui a fibra.
 */
class TbcaFoodMapper
{
    /** @var array<string, string> */
    private const GROUPS = [
        'acucares e doces' => 'acucarados',
        'alimentos industrializados' => 'industrializados',
        'alimentos para fins especiais' => 'especiais',
        'bebidas' => 'bebidas',
        'carnes e derivados' => 'carnes',
        'cereais e derivados' => 'cereais',
        'fast food' => 'preparados',
        'frutas e derivados' => 'frutas',
        'gorduras e oleos' => 'gorduras',
        'leguminosas e derivados' => 'leguminosas',
        'leite e derivados' => 'leite',
        'miscelaneas' => 'miscelaneas',
        'nozes e sementes' => 'nozes',
        'ovos e derivados' => 'ovos',
        'pescados e frutos do mar' => 'pescados',
        'refeicoes completas' => 'preparados',
        'vegetais e derivados' => 'verduras',
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const EXTRAS = [
        'colesterol' => ['cholesterol_mg', 'mg'],
        'acidos graxos saturados' => ['saturated_fat_g', 'g'],
        'sodio' => ['sodium_mg', 'mg'],
        'calcio' => ['calcium_mg', 'mg'],
        'ferro' => ['iron_mg', 'mg'],
        'magnesio' => ['magnesium_mg', 'mg'],
        'fosforo' => ['phosphorus_mg', 'mg'],
        'potassio' => ['potassium_mg', 'mg'],
        'zinco' => ['zinc_mg', 'mg'],
        'vitamina c' => ['vitamin_c_mg', 'mg'],
        'acucares totais' => ['sugar_g', 'g'],
        'acucar total' => ['sugar_g', 'g'],
    ];

    /**
     * @param  array{code: string, name: string, group: string, brand: string, url?: string}  $listed
     * @param  array{name: ?string, scientific_name: ?string, components: list<array{name: string, unit: string, value: ?string}>, portions: list<array{label: string, amount: string}>}  $detail
     * @return array<string, mixed>
     */
    public function record(array $listed, array $detail): array
    {
        $values = [];
        foreach ($detail['components'] as $component) {
            $key = self::normalize($component['name']).'|'.self::normalize($component['unit']);
            $values[$key] = $component['value'];
        }

        $name = $detail['name'] ?: $listed['name'];
        $brand = trim($listed['brand']);
        if ($brand !== '' && ! str_contains(mb_strtolower($name), mb_strtolower($brand))) {
            $name .= ' ('.$brand.')';
        }

        $extra = [];
        foreach (self::EXTRAS as $component => [$nutrient, $unit]) {
            $key = $component.'|'.$unit;
            if (! array_key_exists($key, $values) || $values[$key] === null) {
                continue;
            }
            $extra[$nutrient] = $values[$key];
        }

        return [
            'code' => $listed['code'],
            'name' => mb_substr(trim($name), 0, 500),
            'scientific_name' => $detail['scientific_name'] !== null ? mb_substr($detail['scientific_name'], 0, 500) : null,
            'group' => $listed['group'],
            'kcal' => $values['energia|kcal'] ?? null,
            'protein_g' => $values['proteina|g'] ?? null,
            'carbs_g' => array_key_exists('carboidrato disponivel|g', $values)
                ? $values['carboidrato disponivel|g']
                : ($values['carboidrato total|g'] ?? null),
            'fat_g' => $values['lipidios|g'] ?? null,
            'fiber_g' => $values['fibra alimentar|g'] ?? null,
            'extra' => $extra,
            'portions' => $detail['portions'],
        ];
    }

    public function categorySlug(?string $group): string
    {
        $key = self::normalize((string) $group);

        return self::GROUPS[$key] ?? 'outros';
    }

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? '';

        return trim($value);
    }
}
