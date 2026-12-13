<?php

namespace Tests\Unit\Food;

use App\Modules\Food\Support\TbcaFoodMapper;
use App\Modules\Food\Support\TbcaHtmlParser;
use Tests\TestCase;

class TbcaHtmlParserTest extends TestCase
{
    public function test_listing_reads_code_group_brand_and_next_page(): void
    {
        $html = <<<'HTML'
        <table><tbody><tr><td><a href='int_composicao_alimentos.php?id=1'>BRC0001T</a></td><td><a href='int_composicao_alimentos.php?id=1'>Banana, <i>nanica</i></a></td><td><a href='int_composicao_alimentos.php?id=1'><i>Musa</i></a></td><td><a href='int_composicao_alimentos.php?id=1'>Frutas e derivados</a></td><td><a href='int_composicao_alimentos.php?id=1'>Dole</a></td></tr></tbody></table>
        <a href='composicao_alimentos.php?pagina=2&atuald=1' class='nav-link'>pr&oacute;xima&nbsp;&raquo;</a>
        HTML;

        $parser = new TbcaHtmlParser;
        $rows = $parser->listingRows($html);

        $this->assertCount(1, $rows);
        $this->assertSame('BRC0001T', $rows[0]['code']);
        $this->assertSame('Banana, nanica', $rows[0]['name']);
        $this->assertSame('Frutas e derivados', $rows[0]['group']);
        $this->assertSame('Dole', $rows[0]['brand']);
        $this->assertSame('composicao_alimentos.php?pagina=2&atuald=1', $parser->nextListingPath($html));
    }

    public function test_detail_keeps_available_carbs_trace_as_missing_and_gram_portions(): void
    {
        $html = <<<'HTML'
        <h5><strong>Nome Científico:</strong> <i>Musa</i> sp.<br><strong>Descrição:</strong> Banana, nanica, crua<br> &lt&lt Banana &gt&gt</h5>
        <table id='tabela1'><thead><tr><th>Componente</th><th>Unidades</th><th>Valor por 100g</th><th>Colher sopa (10 g)</th><th>Copo (200 mL)</th><th>Unidade (80 g)</th></tr></thead><tbody>
        <tr><td>Energia</td><td>kcal</td><td>98</td><td>10</td><td>196</td><td>78</td></tr>
        <tr><td>Carboidrato total</td><td>g</td><td>26,0</td><td>2</td><td>52</td><td>20</td></tr>
        <tr><td>Carboidrato disponível</td><td>g</td><td>22,4</td><td>2</td><td>44</td><td>18</td></tr>
        <tr><td>Proteína</td><td>g</td><td>1,10</td><td>0</td><td>2</td><td>1</td></tr>
        <tr><td>Lipídios</td><td>g</td><td>0,30</td><td>0</td><td>0</td><td>0</td></tr>
        <tr><td>Fibra alimentar</td><td>g</td><td>1,90</td><td>0</td><td>4</td><td>1</td></tr>
        <tr><td>Colesterol</td><td>mg</td><td>0,00</td><td>0</td><td>0</td><td>0</td></tr>
        <tr><td>Sódio</td><td>mg</td><td>tr</td><td>tr</td><td>tr</td><td>tr</td></tr>
        <tr><td>Vitamina C</td><td>mg</td><td>8,7</td><td>1</td><td>17</td><td>7</td></tr>
        </tbody></table>
        HTML;

        $parser = new TbcaHtmlParser;
        $detail = $parser->detail($html);
        $record = (new TbcaFoodMapper)->record([
            'code' => 'BRC0001T',
            'name' => 'Banana, nanica',
            'group' => 'Frutas e derivados',
            'brand' => 'Dole',
        ], $detail);

        $this->assertSame('Banana, nanica, crua (Dole)', $record['name']);
        $this->assertSame('Musa sp.', $record['scientific_name']);
        $this->assertSame('98', $record['kcal']);
        $this->assertSame('22.4', $record['carbs_g']);
        $this->assertSame('1.10', $record['protein_g']);
        $this->assertSame('0.30', $record['fat_g']);
        $this->assertSame('1.90', $record['fiber_g']);
        $this->assertSame('0.00', $record['extra']['cholesterol_mg']);
        $this->assertSame('8.7', $record['extra']['vitamin_c_mg']);
        $this->assertArrayNotHasKey('sodium_mg', $record['extra']);
        $this->assertSame([
            ['label' => 'Colher sopa', 'amount' => '10'],
            ['label' => 'Unidade', 'amount' => '80'],
        ], $record['portions']);
        $this->assertSame('frutas', (new TbcaFoodMapper)->categorySlug($record['group']));
    }

    public function test_decimal_accepts_thousands_separator_and_rejects_markers(): void
    {
        $parser = new TbcaHtmlParser;

        $this->assertSame('1234.56', $parser->decimal('1.234,56'));
        $this->assertNull($parser->decimal('NA'));
        $this->assertNull($parser->decimal('tr'));
        $this->assertSame('0.00', $parser->decimal('0,00'));
    }
}
