<?php

namespace App\Modules\Food\Console;

use App\Modules\Food\Support\TbcaFoodMapper;
use App\Modules\Food\Support\TbcaFoodStore;
use App\Modules\Food\Support\TbcaHtmlParser;
use Database\Seeders\FoodCategorySeeder;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Baixa a TBCA 7.3 (composição em medidas caseiras) para uso local e grava no banco.
 * O cache fica em database/data/tbca e não entra no git: a tabela não é redistribuída.
 */
class ImportTbcaCommand extends Command
{
    protected $signature = 'tbca:import
        {--fresh : Apaga o cache local e baixa de novo}
        {--delay=250 : Pausa em milissegundos entre páginas de detalhe}
        {--limit=0 : Quantidade máxima de alimentos nesta execução (0 = todos)}';

    protected $description = 'Importa a TBCA (USP/FoRC) como base de alimentos de uso local';

    private const BASE = 'https://www.tbca.net.br/base-dados/';

    public function handle(TbcaHtmlParser $parser, TbcaFoodMapper $mapper, TbcaFoodStore $store): int
    {
        $dir = database_path('data/tbca');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            $this->error("Não foi possível criar {$dir}.");

            return self::FAILURE;
        }

        $catalogPath = $dir.'/catalog.json';
        $jsonlPath = $dir.'/foods.jsonl';

        if ($this->option('fresh')) {
            @unlink($catalogPath);
            @unlink($jsonlPath);
        }

        $catalog = $this->catalog($parser, $catalogPath);
        if ($catalog === []) {
            $this->error('A listagem da TBCA não retornou alimentos.');

            return self::FAILURE;
        }

        $this->download($parser, $mapper, $catalog, $jsonlPath);

        (new FoodCategorySeeder)->run();
        $count = $store->importFile($jsonlPath);
        $this->info("TBCA pronta: {$count} alimentos na base local. A busca passa a usar esta tabela.");

        return self::SUCCESS;
    }

    /**
     * @return list<array{code: string, name: string, group: string, brand: string, url: string}>
     */
    private function catalog(TbcaHtmlParser $parser, string $path): array
    {
        if (is_file($path)) {
            $cached = json_decode((string) file_get_contents($path), true);
            if (is_array($cached) && $cached !== []) {
                $this->line('Listagem em cache: '.count($cached).' alimentos.');

                return $cached;
            }
        }

        $this->line('Baixando a listagem da TBCA…');
        $jar = new CookieJar;
        $seen = [];
        $pages = 0;
        $pathOrUrl = 'composicao_alimentos.php';

        while ($pathOrUrl !== null && $pages < 400) {
            $pages++;
            $html = $this->get(self::BASE.$pathOrUrl, $jar);
            if ($html === null) {
                break;
            }

            $added = 0;
            foreach ($parser->listingRows($html) as $row) {
                if (isset($seen[$row['code']])) {
                    continue;
                }
                $seen[$row['code']] = $row;
                $added++;
            }

            $next = $parser->nextListingPath($html);
            if ($added === 0 || $next === null || isset($seen['__page:'.$next])) {
                break;
            }
            $seen['__page:'.$next] = true;
            $pathOrUrl = $next;
            usleep(150_000);
        }

        $catalog = [];
        foreach ($seen as $key => $row) {
            if (is_string($key) && str_starts_with($key, '__page:')) {
                continue;
            }
            $catalog[] = $row;
        }

        file_put_contents($path, json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->line("Listagem: {$pages} páginas, ".count($catalog).' alimentos.');

        return $catalog;
    }

    /**
     * @param  list<array{code: string, name: string, group: string, brand: string, url: string}>  $catalog
     */
    private function download(TbcaHtmlParser $parser, TbcaFoodMapper $mapper, array $catalog, string $jsonlPath): void
    {
        $done = $this->cachedCodes($jsonlPath);
        $limit = max(0, (int) $this->option('limit'));
        $delay = max(0, (int) $this->option('delay'));
        $pending = array_values(array_filter($catalog, fn (array $row): bool => ! isset($done[$row['code']])));
        if ($limit > 0) {
            $pending = array_slice($pending, 0, $limit);
        }

        if ($pending === []) {
            $this->line('Detalhes já estão no cache ('.count($done).').');

            return;
        }

        $this->line('Baixando '.count($pending).' fichas. Pausa de '.$delay.' ms entre cada uma.');
        $bar = $this->output->createProgressBar(count($pending));
        $bar->start();
        $handle = fopen($jsonlPath, 'a') ?: throw new \RuntimeException("Não foi possível gravar {$jsonlPath}.");
        $failed = 0;

        try {
            foreach ($pending as $row) {
                $html = $this->get(self::BASE.ltrim($row['url'], '/'));
                $detail = $html !== null ? $parser->detail($html) : null;
                if ($detail === null || $detail['components'] === []) {
                    $failed++;
                    $bar->advance();
                    usleep($delay * 1000);

                    continue;
                }

                fwrite($handle, json_encode($mapper->record($row, $detail), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
                fflush($handle);
                $bar->advance();
                usleep($delay * 1000);
            }
        } finally {
            fclose($handle);
            $bar->finish();
            $this->newLine();
        }

        if ($failed > 0) {
            $this->warn("{$failed} fichas ficaram sem nutrientes e serão tentadas de novo na próxima execução.");
        }
    }

    /**
     * @return array<string, true>
     */
    private function cachedCodes(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $codes = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }
        while (($line = fgets($handle)) !== false) {
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['code'])) {
                $codes[(string) $row['code']] = true;
            }
        }
        fclose($handle);

        return $codes;
    }

    private function get(string $url, ?CookieJar $jar = null): ?string
    {
        try {
            $request = Http::withHeaders([
                'User-Agent' => 'NutriFlow/1.0 (uso pessoal, sem redistribuicao)',
                'Accept' => 'text/html',
            ])->timeout(40)->retry(3, 700, throw: false);

            if ($jar !== null) {
                $request = $request->withOptions(['cookies' => $jar]);
            }

            $response = $request->get($url);
            if ($response->status() === 429 || $response->serverError()) {
                sleep(5);
                $response = $request->get($url);
            }

            return $response->successful() ? $response->body() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
