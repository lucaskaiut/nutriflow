<?php

namespace App\Modules\Food\Support;

use DOMDocument;
use DOMElement;

/**
 * Lê o HTML público da TBCA (composição em medidas caseiras).
 * Não altera números: só converte vírgula decimal e trata traço / NA como valor ausente.
 */
class TbcaHtmlParser
{
    /**
     * @return list<array{code: string, name: string, group: string, brand: string, url: string}>
     */
    public function listingRows(string $html): array
    {
        $rows = [];
        $pattern = "/<tr>\s*<td>\s*<a href=(['\"])(.*?)\\1[^>]*>\s*([^<]*?)\s*<\\/a>\s*<\\/td>\s*<td>\s*<a [^>]*>(.*?)<\\/a>\s*<\\/td>\s*<td>\s*<a [^>]*>(.*?)<\\/a>\s*<\\/td>\s*<td>\s*<a [^>]*>(.*?)<\\/a>\s*<\\/td>\s*<td>\s*<a [^>]*>(.*?)<\\/a>/is";

        if (! preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $match) {
            $code = strtoupper($this->plain($match[3]));
            if (! preg_match('/^[A-Z]{3}\d+[A-Z0-9]+$/', $code)) {
                continue;
            }

            $rows[] = [
                'code' => $code,
                'name' => $this->plain($match[4]),
                'group' => $this->plain($match[6]),
                'brand' => $this->plain($match[7]),
                'url' => html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ];
        }

        return $rows;
    }

    /** Caminho relativo da página seguinte da listagem, ou null no fim. */
    public function nextListingPath(string $html): ?string
    {
        if (preg_match("/href=(['\"])(composicao_alimentos\\.php\\?pagina=\\d+&(?:amp;)?atuald=\\d+)\\1[^>]*>\\s*(?:pr&oacute;xima|próxima)/iu", $html, $match)) {
            return str_replace('&amp;', '&', $match[2]);
        }

        if (preg_match("/href=(['\"])(composicao_alimentos\\.php\\?pagina=\\d+&(?:amp;)?atuald=\\d+)\\1[^>]*>\\s*(?:&#187;?|»)/u", $html, $match)) {
            return str_replace('&amp;', '&', $match[2]);
        }

        return null;
    }

    /**
     * @return array{name: ?string, scientific_name: ?string, components: list<array{name: string, unit: string, value: ?string}>, portions: list<array{label: string, amount: string}>}
     */
    public function detail(string $html): array
    {
        $table = $this->table($html);

        return [
            'name' => $this->labeled($html, 'Descrição'),
            'scientific_name' => $this->labeled($html, 'Nome Científico'),
            'components' => $table['components'],
            'portions' => $table['portions'],
        ];
    }

    private function labeled(string $html, string $label): ?string
    {
        $pattern = '/<strong>\s*'.preg_quote($label, '/').'\s*:<\/strong>\s*(.*?)(?:<br\b|<\/h\d>|$)/iu';
        if (! preg_match($pattern, $html, $match)) {
            return null;
        }

        $text = $this->plain($match[1]);
        $text = preg_replace('/\s*(?:<<|&lt&lt|&lt;&lt;).*$/u', '', $text) ?? $text;
        $text = trim($text);

        return $text === '' ? null : $text;
    }

    /**
     * @return array{components: list<array{name: string, unit: string, value: ?string}>, portions: list<array{label: string, amount: string}>}
     */
    private function table(string $html): array
    {
        if (! preg_match("/<table id='tabela1'[^>]*>(.*?)<\\/table>/is", $html, $match)) {
            return ['components' => [], 'portions' => []];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><table>'.$match[1].'</table>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $components = [];
        $portions = [];
        $valueIndex = null;
        $header = true;

        foreach ($dom->getElementsByTagName('tr') as $tr) {
            if (! $tr instanceof DOMElement) {
                continue;
            }

            $cells = [];
            foreach ($tr->childNodes as $child) {
                if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['th', 'td'], true)) {
                    $cells[] = $this->plain($child->textContent ?? '');
                }
            }

            if ($cells === []) {
                continue;
            }

            if ($header) {
                $header = false;
                foreach ($cells as $index => $title) {
                    if (TbcaFoodMapper::normalize($title) === 'valor por 100g') {
                        $valueIndex = $index;
                    }
                }
                if ($valueIndex === null) {
                    return ['components' => [], 'portions' => []];
                }
                for ($index = $valueIndex + 1, $count = count($cells); $index < $count; $index++) {
                    $portion = $this->portion($cells[$index]);
                    if ($portion !== null) {
                        $portions[] = $portion;
                    }
                }

                continue;
            }

            $name = $cells[0] ?? '';
            if ($name === '') {
                continue;
            }

            $components[] = [
                'name' => $name,
                'unit' => $cells[1] ?? '',
                'value' => $this->decimal($cells[$valueIndex] ?? ''),
            ];
        }

        return ['components' => $components, 'portions' => $this->uniquePortions($portions)];
    }

    /**
     * Medidas em gramas. Volume (mL) fica de fora: a referência da TBCA é 100 g e não há densidade.
     *
     * @return array{label: string, amount: string}|null
     */
    private function portion(string $header): ?array
    {
        if (! preg_match('/\((\d+(?:[.,]\d+)?)\s*g\)\s*$/iu', $header, $match)) {
            return null;
        }

        $amount = $this->decimal($match[1]);
        if ($amount === null || preg_match('/^0+(\.0+)?$/', $amount)) {
            return null;
        }

        $label = trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $header));
        if ($label === '') {
            return null;
        }

        return ['label' => mb_substr($label, 0, 160), 'amount' => $amount];
    }

    /**
     * @param  list<array{label: string, amount: string}>  $portions
     * @return list<array{label: string, amount: string}>
     */
    private function uniquePortions(array $portions): array
    {
        $seen = [];
        $unique = [];
        foreach ($portions as $portion) {
            $key = mb_strtolower($portion['label']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $portion;
        }

        return $unique;
    }

    private function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xc2\xa0", ' ', $text);
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        return $text;
    }

    /** Número como a TBCA publicou (vírgula vira ponto). Traço, NA e vazio continuam ausentes. */
    public function decimal(string $raw): ?string
    {
        $raw = str_replace(["\xc2\xa0", ' '], '', trim($raw));
        $token = mb_strtolower($raw);
        if ($raw === '' || in_array($token, ['tr', 'traço', 'traco', 'na', 'n/a', 'nd', '*', '-', '—'], true)) {
            return null;
        }

        if (str_contains($raw, ',') && str_contains($raw, '.')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif (str_contains($raw, ',')) {
            $raw = str_replace(',', '.', $raw);
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $raw)) {
            return null;
        }

        return $raw;
    }
}
