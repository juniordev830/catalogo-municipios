<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Catalog.php';
require_once __DIR__ . '/src/CatalogFile.php';

use Municipios\Catalog;

/**
 * Read-only catalog CLI. Source files are never modified.
 *
 * php catalog.php examples/catalogo.json --uf=RN --termo=natal
 * php catalog.php examples/catalogo.json --latitude=-5.79 --longitude=-35.21 --raio-km=50
 */
function catalogCli(array $arguments): int
{
    $usage = <<<'HELP'
Uso: php catalog.php catalogo.json|- [OPÇÕES]
     php catalog.php catalogo.json|- --format=stats (catálogo completo, sem filtros)
     php catalog.php --help

Filtros:
  --uf=RN ou --ufs=RN,PB                 Estado ou lista de estados
  --termo=Natal --codigo-ibge=2408102    Nome ou código exato
  --min-pop=100000 --max-pop=1000000     Faixa inclusiva de população
  --ibge=presente|ausente --populacao=presente|ausente
  --coordenadas=presentes|ausentes --cadastro=completo|incompleto
  --bbox=OESTE,SUL,LESTE,NORTE           Área retangular
  --latitude=-5.79 --longitude=-35.21 --raio-km=50
                                        Consulta por raio (as três opções juntas)

Saída:
  --sort=nome --order=asc --limit=50 --offset=0
  --format=json|csv|geojson|contagem|codigos-ibge|cobertura|faixas-populacao

HELP;
    if (in_array($arguments[1] ?? '', ['-h', '--help'], true)) {
        fwrite(STDOUT, $usage . "\n");
        return 0;
    }
    if (count($arguments) < 2) {
        fwrite(STDERR, $usage . "\n");
        return 2;
    }
    $options = [];
    $format = 'json';
    $names = [
        'uf' => 'uf', 'ufs' => 'ufs', 'termo' => 'termo', 'sort' => 'sort', 'order' => 'order',
        'codigo-ibge' => 'codigo_ibge', 'ibge' => 'ibge', 'coordenadas' => 'coordenadas',
        'populacao' => 'populacao', 'cadastro' => 'cadastro', 'bbox' => 'bbox', 'limit' => 'limit', 'offset' => 'offset', 'min-pop' => 'min_pop',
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
    if (!in_array($format, ['json', 'csv', 'geojson', 'contagem', 'codigos-ibge', 'cobertura', 'faixas-populacao', 'stats'], true)) {
        fwrite(STDERR, "Formato inválido: $format\n");
        return 2;
    }
    if ($format === 'stats' && $options !== []) {
        fwrite(STDERR, "O formato stats resume o catálogo completo e não aceita filtros, ordenação ou paginação. Use --format=json para consultar resultados filtrados.\n");
        return 2;
    }
    if ($format === 'codigos-ibge') {
        if (isset($options['ibge']) && $options['ibge'] !== 'presente') {
            fwrite(STDERR, "O formato codigos-ibge requer códigos IBGE presentes.\n");
            return 2;
        }
        $options['ibge'] = 'presente';
    }
    try {
        $contents = $arguments[1] === '-'
            ? \Municipios\CatalogFile::readStream(STDIN)
            : \Municipios\CatalogFile::read($arguments[1]);
        $input = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($input)) {
            throw new InvalidArgumentException('JSON deve conter um objeto');
        }
        $catalog = Catalog::validate($input);
        if ($format === 'stats') {
            $output = Catalog::statistics($catalog);
        } elseif ($format === 'faixas-populacao') {
            $output = Catalog::populationBands($catalog, $options);
        } else {
            if ($format === 'geojson') {
                // Page the features that can actually be emitted.
                $options['coordenadas'] ??= 'presentes';
            }
            $search = Catalog::search($catalog, $options, $format === 'cobertura');
            $output = match ($format) {
                'csv' => Catalog::csv($search),
                'geojson' => Catalog::geojson($search),
                'contagem' => ['total' => $search['total'], 'quantidade_por_uf' => $search['quantidade_por_uf']],
                'codigos-ibge' => [
                    'total' => $search['total'],
                    'paginacao' => $search['paginacao'],
                    'codigos_ibge' => array_column($search['resultados'], 'codigo_ibge'),
                ],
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
