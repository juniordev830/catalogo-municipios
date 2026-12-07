<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Catalog.php';

use Municipios\Catalog;

/**
 * Read-only catalog CLI. Source files are never modified.
 *
 * php catalog.php examples/catalogo.json --uf=RN --termo=natal
 * php catalog.php examples/catalogo.json --latitude=-5.79 --longitude=-35.21 --raio-km=50
 */
function catalogCli(array $arguments): int
{
    $usage = "Uso: php catalog.php catalogo.json [--uf=RN] [--termo=Natal] [--sort=nome] [--order=asc] [--limit=50] [--offset=0] [--format=json|csv|geojson]\n"
        . "     php catalog.php catalogo.json --format=stats (catálogo completo, sem filtros)\n";
    if (count($arguments) < 2 || in_array($arguments[1], ['-h', '--help'], true)) {
        fwrite(STDERR, $usage);
        return count($arguments) > 1 ? 0 : 2;
    }
    $options = [];
    $format = 'json';
    $names = [
        'uf' => 'uf', 'termo' => 'termo', 'sort' => 'sort', 'order' => 'order',
        'limit' => 'limit', 'offset' => 'offset', 'min-pop' => 'min_pop',
        'max-pop' => 'max_pop', 'latitude' => 'latitude',
        'longitude' => 'longitude', 'raio-km' => 'raio_km',
    ];
    $seenOptions = [];
    $maxInteger = (string) PHP_INT_MAX;
    foreach (array_slice($arguments, 2) as $argument) {
        if (!str_starts_with($argument, '--') || !str_contains($argument, '=')) {
            fwrite(STDERR, "Opção inválida: $argument\n");
            return 2;
        }
        [$name, $value] = explode('=', substr($argument, 2), 2);
        if (isset($seenOptions[$name])) {
            fwrite(STDERR, "Opção repetida: $name\n");
            return 2;
        }
        $seenOptions[$name] = true;
        if ($name === 'format') {
            $format = $value;
        } elseif (isset($names[$name])) {
            $key = $names[$name];
            if (in_array($key, ['limit', 'offset', 'min_pop', 'max_pop'], true)) {
                if (!preg_match('/^\d+$/D', $value)) {
                    fwrite(STDERR, "Valor inteiro inválido: $argument\n");
                    return 2;
                }
                // PHP saturates out-of-range decimal strings when cast to int.
                $digits = ltrim($value, '0');
                $length = strlen($digits);
                if ($length > strlen($maxInteger)
                    || ($length === strlen($maxInteger) && strcmp($digits, $maxInteger) > 0)) {
                    fwrite(STDERR, "Valor inteiro fora do intervalo: $name\n");
                    return 2;
                }
                $options[$key] = (int) $digits;
            } elseif (in_array($key, ['latitude', 'longitude', 'raio_km'], true)) {
                if (!is_numeric($value)) {
                    fwrite(STDERR, "Número inválido: $argument\n");
                    return 2;
                }
                $options[$key] = (float) $value;
            } else {
                $options[$key] = $value;
            }
        } else {
            fwrite(STDERR, "Opção desconhecida: $argument\n");
            return 2;
        }
    }
    if (!in_array($format, ['json', 'csv', 'geojson', 'stats'], true)) {
        fwrite(STDERR, "Formato inválido: $format\n");
        return 2;
    }
    if ($format === 'stats' && $options !== []) {
        fwrite(STDERR, "O formato stats resume o catálogo completo e não aceita filtros, ordenação ou paginação. Use --format=json para consultar resultados filtrados.\n");
        return 2;
    }
    try {
        $file = $arguments[1];
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Arquivo não encontrado ou ilegível');
        }
        $maxCatalogBytes = 5_000_000;
        $contents = file_get_contents($file, false, null, 0, $maxCatalogBytes + 1);
        if ($contents === false) {
            throw new RuntimeException('Falha ao ler catálogo');
        }
        if (strlen($contents) > $maxCatalogBytes) {
            throw new InvalidArgumentException('Catálogo JSON excede 5 MB');
        }
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }
        $input = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($input)) {
            throw new InvalidArgumentException('JSON deve conter um objeto');
        }
        $catalog = Catalog::validate($input);
        if ($format === 'stats') {
            $output = Catalog::statistics($catalog);
        } else {
            $search = Catalog::search($catalog, $options);
            $output = match ($format) {
                'csv' => Catalog::csv($search),
                'geojson' => Catalog::geojson($search),
                default => $search,
            };
        }
        fwrite(STDOUT, is_string($output) ? $output :
            json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
        return 0;
    } catch (JsonException | InvalidArgumentException | RuntimeException $error) {
        fwrite(STDERR, 'Erro: ' . $error->getMessage() . "\n");
        return 2;
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(catalogCli($argv));
}
