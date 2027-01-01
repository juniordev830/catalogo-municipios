<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Catalog.php';

use Municipios\Catalog;

function sampleCatalog(array $changes = []): array
{
    return array_replace([
        'fonte' => 'Conjunto demonstrativo autoral (não oficial)',
        'atualizado_em' => '2026-11-08',
        'municipios' => [
            [
                'id' => 1, 'nome' => 'Natal', 'uf' => 'RN',
                'populacao' => 800000, 'latitude' => -5.7945,
                'longitude' => -35.2110, 'codigo_ibge' => '2408102',
            ],
            [
                'id' => 2, 'nome' => 'São Gonçalo do Amarante', 'uf' => 'RN',
                'populacao' => 100000, 'latitude' => -5.7930,
                'longitude' => -35.3290, 'codigo_ibge' => '2412005',
            ],
            [
                'id' => 3, 'nome' => 'Recife', 'uf' => 'PE',
                'populacao' => 1500000, 'latitude' => -8.0476,
                'longitude' => -34.8770,
            ],
            ['id' => 4, 'nome' => 'Mossoró', 'uf' => 'RN'],
        ],
    ], $changes);
}

function equal(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' esperado=' . var_export($expected, true)
            . ' recebido=' . var_export($actual, true));
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function invalid(callable $callback, string $message = ''): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $error) {
        if ($message !== '' && !str_contains($error->getMessage(), $message)) {
            throw new RuntimeException('Mensagem inesperada: ' . $error->getMessage());
        }
        return;
    }
    throw new RuntimeException('Entrada inválida foi aceita');
}

function executeCli(array $args, string $script = "catalog.php", string $input = ""): array
{
    $stdin = tmpfile();
    if ($stdin === false || fwrite($stdin, $input) !== strlen($input) || !rewind($stdin)) {
        if (is_resource($stdin)) {
            fclose($stdin);
        }
        throw new RuntimeException('Falha ao preparar entrada da CLI');
    }
    $process = proc_open(
        array_merge([PHP_BINARY, __DIR__ . '/../' . $script], $args),
        [0 => $stdin, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    fclose($stdin);
    if (!is_resource($process)) {
        throw new RuntimeException('Falha ao iniciar CLI');
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}

$tests = [
    'ajuda documenta faixa populacional e consulta por raio' => function (): void {
        foreach (['--help', '-h'] as $flag) {
            [$status, $output, $error] = executeCli([$flag]);
            equal(0, $status);
            equal('', $error);
            foreach (['--min-pop=', '--max-pop=', '--latitude=', '--longitude=', '--raio-km='] as $option) {
                check(str_contains($output, $option), "ajuda omite $option");
            }
        }
        [$status, $output, $error] = executeCli([]);
        equal(2, $status);
        equal('', $output);
        check(str_contains($error, 'Uso:'), 'erro sem instrução de uso');
    },
    'cli reads a catalog from stdin without changing filter behavior' => function (): void {
        $input = "\xEF\xBB\xBF" . json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
        [$status, $out, $error] = executeCli(['-', '--uf=RN', '--format=contagem'], input: $input);
        equal(0, $status, $error);
        equal('', $error);
        equal(['total' => 3, 'quantidade_por_uf' => ['RN' => 3]],
            json_decode($out, true, 32, JSON_THROW_ON_ERROR));
        [$status, $out, $error] = executeCli(['-'], input: '{');
        equal(2, $status);
        equal('', $out);
        check(str_contains($error, 'Erro:'), 'JSON inválido precisa de diagnóstico');
    },
    'stdin counts exactly five million bytes including BOM' => function (): void {
        $input = "\xEF\xBB\xBF" . json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
        $boundary = str_pad($input, 5_000_000);
        [$status, $out, $error] = executeCli(['-', '--format=contagem'], input: $boundary);
        equal(0, $status, $error);
        check(str_contains($out, '"total"'), 'Entrada no limite precisa gerar saída');
        [$status, $out, $error] = executeCli(['-'], input: $boundary . ' ');
        equal(2, $status);
        equal('', $out);
        check(str_contains($error, 'excede 5 MB'), 'Entrada acima do limite precisa de diagnóstico');
    },
    'cli supports several states before pagination' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $input = sampleCatalog();
            $input['municipios'][] = ['id' => 5, 'nome' => 'Cidade Fictícia', 'uf' => 'PB'];
            $before = json_encode($input, JSON_THROW_ON_ERROR);
            file_put_contents($file, $before);
            [$status, $out, $error] = executeCli([$file, '--ufs=rn,PB,rn', '--format=contagem', '--limit=1']);
            equal(0, $status, $error);
            equal(['total' => 4, 'quantidade_por_uf' => ['PB' => 1, 'RN' => 3]],
                json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--ufs=RN, PB', '--sort=id', '--offset=2', '--limit=1']);
            equal(0, $status, $error);
            equal([4], array_column(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['resultados'], 'id'));
            foreach ([['--ufs=RN,,PB'], ['--uf=RN', '--ufs=PB'], ['--ufs=XX']] as $flags) {
                [$status, $out] = executeCli([$file, ...$flags]);
                equal(2, $status);
                equal('', $out);
            }
            equal($before, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'validates and normalizes states' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][0]['uf'] = 'rn';
        $validated = Catalog::validate($input);
        equal('RN', $validated['municipios'][0]['uf']);
        equal(4, count($validated['municipios']));
    },
    'requires metadata and real dates' => function (): void {
        invalid(fn () => Catalog::validate(sampleCatalog(['fonte' => ''])), 'fonte');
        invalid(fn () => Catalog::validate(sampleCatalog(['atualizado_em' => '2026-02-29'])), 'atualizado_em');
        equal('2028-02-29', Catalog::validate(sampleCatalog(['atualizado_em' => '2028-02-29']))['atualizado_em']);
    },
    'rejects duplicate ids' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][1]['id'] = 1;
        invalid(fn () => Catalog::validate($input), 'duplicado');
    },
    'rejects missing or malformed ids' => function (): void {
        foreach ([0, '1', null, -5] as $id) {
            $input = sampleCatalog();
            $input['municipios'][0]['id'] = $id;
            invalid(fn () => Catalog::validate($input), 'id');
        }
    },
    'rejects unsupported state' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][0]['uf'] = 'XX';
        invalid(fn () => Catalog::validate($input), 'UF');
    },
    'rejects invalid municipality names' => function (): void {
        foreach (['', 4, "\x00", "\xFF"] as $name) {
            $input = sampleCatalog();
            $input['municipios'][0]['nome'] = $name;
            invalid(fn () => Catalog::validate($input), 'nome');
        }
    },
    'rejects malformed coordinates' => function (): void {
        $input = sampleCatalog();
        unset($input['municipios'][0]['longitude']);
        invalid(fn () => Catalog::validate($input), 'latitude e longitude');
        $input = sampleCatalog();
        $input['municipios'][0]['latitude'] = -100;
        invalid(fn () => Catalog::validate($input), 'latitude');
    },
    'rejects invalid population and ibge codes' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][0]['populacao'] = -1;
        invalid(fn () => Catalog::validate($input), 'populacao');
        $input = sampleCatalog();
        $input['municipios'][0]['codigo_ibge'] = '123';
        invalid(fn () => Catalog::validate($input), 'codigo_ibge');
    },
    'rejects duplicate IBGE codes without confusing optional nulls' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][2]['codigo_ibge'] = '2408102';
        invalid(fn () => Catalog::validate($input), 'codigo_ibge duplicado');
        $input['municipios'][2]['codigo_ibge'] = null;
        equal(4, count(Catalog::validate($input)['municipios']));
    },
    'searches with accent and case folding' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()), ['termo' => 'sao gonc']);
        equal(1, $result['total']);
        equal('São Gonçalo do Amarante', $result['resultados'][0]['nome']);
    },
    'filters by uf' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()), ['uf' => 'rn']);
        equal(3, $result['total']);
        equal(['RN' => 3], $result['quantidade_por_uf']);
    },
    'filters by population and omits unknown values' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()), [
            'min_pop' => 100000, 'max_pop' => 800000,
        ]);
        equal(2, $result['total']);
        equal(['Natal', 'São Gonçalo do Amarante'], array_column($result['resultados'], 'nome'));
    },
    'filters present and missing IBGE codes before pagination' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][2]['codigo_ibge'] = null;
        $input['municipios'][] = [
            'id' => 5, 'nome' => 'Município sintético', 'uf' => 'RN', 'codigo_ibge' => '0000001',
        ];
        $catalog = Catalog::validate($input);
        $known = Catalog::search($catalog, [
            'ibge' => 'presente', 'uf' => 'RN', 'sort' => 'id', 'offset' => 2, 'limit' => 1,
        ]);
        equal(3, $known['total']);
        equal([5], array_column($known['resultados'], 'id'));
        equal([4], array_column(Catalog::search($catalog, [
            'ibge' => 'ausente', 'uf' => 'RN', 'coordenadas' => 'ausentes', 'populacao' => 'ausente',
        ])['resultados'], 'id'));
        equal([3], array_column(Catalog::search($catalog, [
            'ibge' => 'ausente', 'uf' => 'PE', 'populacao' => 'presente',
        ])['resultados'], 'id'));
        foreach (['presente' => 1, 'ausente' => 0] as $mode => $total) {
            equal($total, Catalog::search($catalog, [
                'ibge' => $mode, 'codigo_ibge' => '2408102',
            ])['total']);
        }
        foreach (['', false, 'inválido'] as $mode) {
            invalid(fn () => Catalog::search($catalog, ['ibge' => $mode]), 'ibge');
        }
    },
    'cli selects incomplete records before paging and treats numeric zeros as present' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'municipios_');
        $input = sampleCatalog();
        foreach (['populacao', 'latitude', 'longitude'] as $key) {
            $input['municipios'][0][$key] = 0;
        }
        $contents = json_encode($input, JSON_THROW_ON_ERROR);
        try {
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--cadastro=incompleto', '--sort=id', '--limit=1']);
            equal(0, $status, $error);
            $result = json_decode($out, true, 64, JSON_THROW_ON_ERROR);
            equal(2, $result['total']);
            equal([3], array_column($result['resultados'], 'id'));
            [$status, $out, $error] = executeCli([$file, '--cadastro=completo', '--uf=RN']);
            equal(0, $status, $error);
            equal([1, 2], array_column(json_decode($out, true, 64, JSON_THROW_ON_ERROR)['resultados'], 'id'));
            [$status, $out, $error] = executeCli([$file, '--cadastro=inválido']);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, 'cadastro'), 'Erro deve indicar o filtro');
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'cli exports missing IBGE codes without modifying source' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'municipios_');
        $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
        try {
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--ibge=ausente', '--uf=RN', '--format=csv']);
            equal(0, $status, $error);
            check(str_contains($out, 'Mossoró') && !str_contains($out, 'Natal'), 'Apenas Mossoró está sem código');
            [$status, $out, $error] = executeCli([$file, '--ibge=presente', '--codigo-ibge=2408102']);
            equal(0, $status, $error);
            equal([1], array_column(json_decode($out, true, 64, JSON_THROW_ON_ERROR)['resultados'], 'id'));
            foreach ([
                [['--ibge=invalido'], 'ibge'],
                [['--ibge=ausente', '--format=stats'], 'stats'],
                [['--ibge=presente', '--ibge=ausente'], 'repetida'],
            ] as [$options, $message]) {
                [$status, $out, $error] = executeCli([$file, ...$options]);
                equal(2, $status);
                equal('', $out);
                check(str_contains($error, $message), 'O erro deve identificar a opção incompatível');
            }
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'filters known and unknown populations before pagination' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][] = ['id' => 5, 'nome' => 'Vila sintética', 'uf' => 'RN', 'populacao' => 0];
        $catalog = Catalog::validate($input);
        $known = Catalog::search($catalog, [
            'populacao' => 'presente', 'uf' => 'RN', 'sort' => 'id', 'offset' => 2, 'limit' => 1,
        ]);
        equal(3, $known['total']);
        equal([5], array_column($known['resultados'], 'id'));
        $missing = Catalog::search($catalog, ['populacao' => 'ausente', 'uf' => 'RN']);
        equal([4], array_column($missing['resultados'], 'id'));
        $zero = Catalog::search($catalog, ['populacao' => 'presente', 'max_pop' => 0]);
        equal([5], array_column($zero['resultados'], 'id'));
        equal(0, Catalog::search($catalog, ['populacao' => 'ausente', 'min_pop' => 0])['total']);
        foreach (['', false, 'desconhecida'] as $mode) {
            invalid(fn () => Catalog::search($catalog, ['populacao' => $mode]), 'populacao');
        }
    },
    'cli exports missing population and preserves source' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'municipios_');
        $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
        try {
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--populacao=ausente', '--uf=RN', '--format=csv']);
            equal(0, $status, $error);
            check(str_contains($out, 'Mossoró') && !str_contains($out, 'Natal'), 'Apenas Mossoró está sem população');
            equal($contents, file_get_contents($file));
            foreach ([['--populacao=invalida'], ['--populacao=ausente', '--format=stats']] as $options) {
                [$status, $out, $error] = executeCli([$file, ...$options]);
                equal(2, $status);
                equal('', $out);
                check($error !== '', 'O erro deve ser explicado');
            }
        } finally {
            unlink($file);
        }
    },
    'filters missing and present coordinates before pagination' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][] = [
            'id' => 5, 'nome' => 'Marco sintético', 'uf' => 'RN',
            'latitude' => 0, 'longitude' => 0,
        ];
        $catalog = Catalog::validate($input);
        $present = Catalog::search($catalog, [
            'coordenadas' => 'presentes', 'uf' => 'RN', 'sort' => 'id', 'offset' => 2, 'limit' => 1,
        ]);
        equal(3, $present['total']);
        equal([5], array_column($present['resultados'], 'id'));
        $missing = Catalog::search($catalog, ['coordenadas' => 'ausentes', 'uf' => 'RN']);
        equal([4], array_column($missing['resultados'], 'id'));
        invalid(fn () => Catalog::search($catalog, ['coordenadas' => '']), 'coordenadas');
        invalid(fn () => Catalog::search($catalog, ['coordenadas' => false]), 'coordenadas');
    },
    'cli exports municipalities missing coordinates without editing the catalog' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'municipios_');
        $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
        try {
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--coordenadas=ausentes', '--uf=RN', '--format=csv']);
            equal(0, $status, $error);
            check(str_contains($out, 'Mossoró') && !str_contains($out, 'Natal'), 'Apenas Mossoró está sem coordenadas');
            equal($contents, file_get_contents($file));
            [$status, $out, $error] = executeCli([$file, '--coordenadas=invalido']);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, 'coordenadas'), 'Erro deve indicar o filtro');
        } finally {
            unlink($file);
        }
    },
    'paginates deterministically' => function (): void {
        $catalog = Catalog::validate(sampleCatalog());
        $first = Catalog::search($catalog, ['limit' => 2]);
        equal(4, $first['total']);
        equal(2, $first['paginacao']['proximo_offset']);
        $second = Catalog::search($catalog, ['limit' => 2, 'offset' => 2]);
        equal(null, $second['paginacao']['proximo_offset']);
        equal(2, count($second['resultados']));
    },
    'name ordering preserves accents, lexical comparison and ties across pages' => function (): void {
        $catalog = Catalog::validate(sampleCatalog(['municipios' => [
            ['id' => 9, 'nome' => 'São Cristóvão', 'uf' => 'SE'],
            ['id' => 2, 'nome' => 'SAO CRISTOVAO', 'uf' => 'RN'],
            ['id' => 3, 'nome' => 'São Domingos', 'uf' => 'SE'],
            ['id' => 4, 'nome' => '10', 'uf' => 'RN'],
            ['id' => 5, 'nome' => '2', 'uf' => 'RN'],
        ]]));
        $all = Catalog::search($catalog);
        equal([4, 5, 2, 9, 3], array_column($all['resultados'], 'id'));
        $first = Catalog::search($catalog, ['termo' => 'são', 'order' => 'desc', 'limit' => 2]);
        equal([3, 2], array_column($first['resultados'], 'id'));
        equal(['RN' => 1, 'SE' => 2], $first['quantidade_por_uf']);
        $second = Catalog::search($catalog, ['termo' => 'São', 'order' => 'desc', 'limit' => 2, 'offset' => 2]);
        equal([9], array_column($second['resultados'], 'id'));
        equal('São Cristóvão', $second['resultados'][0]['nome']);
        equal(array_keys($catalog['municipios'][0]), array_keys($second['resultados'][0]));
    },
    'matches decomposed Portuguese accents and sorts equivalent names by id' => function (): void {
        $decomposed = "Sa\u{0303}o Aurora";
        $data = sampleCatalog(['municipios' => [
            ['id' => 9, 'nome' => 'São Aurora', 'uf' => 'RN'],
            ['id' => 2, 'nome' => $decomposed, 'uf' => 'RN', 'latitude' => 0, 'longitude' => 0],
            ['id' => 1, 'nome' => 'Santa Brisa', 'uf' => 'RN'],
            ['id' => 6, 'nome' => "Ac\u{0327}u Demonstrativo", 'uf' => 'RN'],
        ]]);
        $catalog = Catalog::validate($data);
        $found = Catalog::search($catalog, ['termo' => 'sao aurora']);
        equal([2, 9], array_column($found['resultados'], 'id'));
        equal([2, 9], array_column(
            Catalog::search($catalog, ['termo' => "SA\u{0303}O"])['resultados'], 'id'));
        equal([6], array_column(Catalog::search($catalog, ['termo' => 'AÇU'])['resultados'], 'id'));
        equal($decomposed, $found['resultados'][0]['nome']);
        equal($decomposed, Catalog::geojson($found)['features'][0]['properties']['nome']);

        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $original = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            file_put_contents($file, $original);
            [$status, $output, $error] = executeCli([$file, '--termo=sao aurora']);
            equal(0, $status);
            equal('', $error);
            equal([2, 9], array_column(
                json_decode($output, true, 32, JSON_THROW_ON_ERROR)['resultados'], 'id'));
            equal($original, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'sorts descending by population' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()), [
            'sort' => 'populacao', 'order' => 'desc',
        ]);
        equal('Recife', $result['resultados'][0]['nome']);
        equal('Mossoró', $result['resultados'][3]['nome']);
    },
    'rejects invalid filters' => function (): void {
        $catalog = Catalog::validate(sampleCatalog());
        invalid(fn () => Catalog::search($catalog, ['uf' => 'XX']), 'UF');
        invalid(fn () => Catalog::search($catalog, ['limit' => 0]), 'limit');
        invalid(fn () => Catalog::search($catalog, ['offset' => -1]), 'offset');
        invalid(fn () => Catalog::search($catalog, ['sort' => 'sql']), 'sort');
        invalid(fn () => Catalog::search($catalog, ['order' => 'random']), 'order');
        invalid(fn () => Catalog::search($catalog, ['min_pop' => 10, 'max_pop' => 5]), 'min_pop');
    },
    'geojson features expose stable municipality ids' => function (): void {
        $search = Catalog::search(Catalog::validate(sampleCatalog()));
        $geo = Catalog::geojson($search);
        check($geo['type'] === 'FeatureCollection', 'GeoJSON collection');
        check($geo['features'] !== [], 'GeoJSON features expected');
        foreach ($geo['features'] as $feature) {
            equal($feature['properties']['id'], $feature['id'], 'stable feature identifier');
            equal('Point', $feature['geometry']['type'], 'GeoJSON point');
        }
    },
    'geofilter selects nearby cities only' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()), [
            'latitude' => -5.7945, 'longitude' => -35.211, 'raio_km' => 20,
            'sort' => 'distancia',
        ]);
        equal(2, $result['total']);
        equal('Natal', $result['resultados'][0]['nome']);
        equal(0.0, $result['resultados'][0]['distancia_km']);
        check($result['resultados'][1]['distancia_km'] > 0, 'Distância ausente');
    },
    'distance order uses unrounded values across pages and keeps true ties stable' => function (): void {
        $catalog = Catalog::validate(sampleCatalog(['municipios' => [
            ['id' => 1, 'nome' => 'Mais distante', 'uf' => 'RN', 'latitude' => 0, 'longitude' => 0.01002],
            ['id' => 3, 'nome' => 'Ponto próximo B', 'uf' => 'RN', 'latitude' => 0, 'longitude' => -0.01],
            ['id' => 2, 'nome' => 'Ponto próximo A', 'uf' => 'RN', 'latitude' => 0, 'longitude' => 0.01],
        ]]));
        $query = ['latitude' => 0, 'longitude' => 0, 'raio_km' => 2, 'sort' => 'distancia'];
        $ascending = Catalog::search($catalog, $query);
        equal([2, 3, 1], array_column($ascending['resultados'], 'id'));
        equal([1.11, 1.11, 1.11], array_column($ascending['resultados'], 'distancia_km'));
        $descending = Catalog::search($catalog, $query + ['order' => 'desc']);
        equal([1, 2, 3], array_column($descending['resultados'], 'id'));
        $first = Catalog::search($catalog, $query + ['limit' => 2]);
        equal(2, $first['paginacao']['proximo_offset']);
        equal([2, 3], array_column($first['resultados'], 'id'));
        $second = Catalog::search($catalog, $query + ['limit' => 2, 'offset' => 2]);
        equal([1], array_column($second['resultados'], 'id'));
    },
    'geofilter rejects incomplete or invalid options' => function (): void {
        $catalog = Catalog::validate(sampleCatalog());
        invalid(fn () => Catalog::search($catalog, ['latitude' => 0]), 'geográfico');
        invalid(fn () => Catalog::search($catalog, [
            'latitude' => 0, 'longitude' => 0, 'raio_km' => 0,
        ]), 'raio_km');
        invalid(fn () => Catalog::search($catalog, ['sort' => 'distancia']), 'distancia');
    },
    'statistics reports only known population values' => function (): void {
        $stats = Catalog::statistics(Catalog::validate(sampleCatalog()));
        equal(4, $stats['total_municipios']);
        equal(3, $stats['com_populacao']);
        equal(3, $stats['com_coordenadas']);
        equal(2400000, $stats['populacao_somada_dos_registros']);
        equal(['PE' => 1, 'RN' => 3], $stats['municipios_por_uf']);
    },
    'geojson excludes missing coordinates and uses lon lat order' => function (): void {
        $result = Catalog::search(Catalog::validate(sampleCatalog()));
        $geo = Catalog::geojson($result);
        equal('FeatureCollection', $geo['type']);
        equal(3, count($geo['features']));
        equal([-35.211, -5.7945], $geo['features'][0]['geometry']['coordinates']);
    },
    'csv protects spreadsheet formula values' => function (): void {
        $input = sampleCatalog();
        $input['municipios'][0]['nome'] = '=2+3';
        $csv = Catalog::csv(Catalog::search(Catalog::validate($input)));
        check(str_contains($csv, "'=2+3"), 'Fórmula não neutralizada');
        $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', ''), array_filter(explode("\n", trim($csv))));
        equal(5, count($rows));
        equal(8, count($rows[1]));
    },
    'empty catalog is valid and searchable' => function (): void {
        $catalog = Catalog::validate(sampleCatalog(['municipios' => []]));
        equal(0, Catalog::search($catalog)['total']);
        equal(0, Catalog::statistics($catalog)['total_municipios']);
    },
    'cli produces json and stats' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            file_put_contents($file, json_encode(sampleCatalog(), JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--uf=RN', '--termo=natal']);
            equal(0, $status);
            equal(1, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['total']);
            [$status, $out] = executeCli([$file, '--format=stats']);
            equal(0, $status);
            equal(4, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['total_municipios']);
        } finally {
            unlink($file);
        }
    },
    'cli keeps population totals exact and rejects an oversized sum' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $input = [
                'fonte' => 'Cenário fictício',
                'atualizado_em' => '2030-01-02',
                'municipios' => [
                    ['id' => 1, 'nome' => 'Porto Fictício', 'uf' => 'RN', 'populacao' => PHP_INT_MAX - 1],
                    ['id' => 2, 'nome' => 'Serra Fictícia', 'uf' => 'PE', 'populacao' => 1],
                    ['id' => 3, 'nome' => 'Lagoa Fictícia', 'uf' => 'RN'],
                ],
            ];
            file_put_contents($file, json_encode($input, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=stats']);
            equal(0, $status);
            equal('', $error);
            $stats = json_decode($out, true, 32, JSON_THROW_ON_ERROR);
            equal(PHP_INT_MAX, $stats['populacao_somada_dos_registros']);
            equal(2, $stats['com_populacao']);

            $input['municipios'][1]['populacao'] = 2;
            file_put_contents($file, json_encode($input, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=stats']);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, 'População somada'), 'Deve identificar a contagem que excedeu o limite');

            [$status, $out, $error] = executeCli([$file, '--uf=RN']);
            equal(0, $status);
            equal('', $error);
            equal(2, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['total']);
        } finally {
            unlink($file);
        }
    },
    'cli never ignores search options when producing full catalog stats' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            file_put_contents($file, json_encode(sampleCatalog(), JSON_THROW_ON_ERROR));
            foreach ([
                ['--format=stats', '--uf=RN'],
                ['--min-pop=100000', '--format=stats'],
                ['--format=stats', '--limit=1'],
                ['--format=stats', '--sort=nome'],
                ['--latitude=-5.79', '--longitude=-35.21', '--raio-km=20', '--format=stats'],
            ] as $options) {
                [$status, $out, $error] = executeCli([$file, ...$options]);
                equal(2, $status);
                equal('', $out);
                check(str_contains($error, 'catálogo completo'), 'Escopo das estatísticas não informado');
            }
        } finally {
            unlink($file);
        }
    },
    'CLI GeoJSON paginates mappable municipalities by default' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $catalog = sampleCatalog();
            $catalog['municipios'][0]['latitude'] = null;
            $catalog['municipios'][0]['longitude'] = null;
            $contents = json_encode($catalog, JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            foreach ([0 => [2], 1 => [3], 2 => []] as $offset => $expected) {
                [$status, $out, $error] = executeCli([
                    $file, '--format=geojson', '--sort=id', '--limit=1', "--offset=$offset",
                ]);
                equal(0, $status, $error);
                equal($expected, array_column(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['features'], 'id'));
            }
            [$status, $out, $error] = executeCli([$file, '--format=geojson', '--coordenadas=ausentes']);
            equal(0, $status, $error);
            equal([], json_decode($out, true, 32, JSON_THROW_ON_ERROR)['features']);
            [$status, $out, $error] = executeCli([$file, '--sort=id', '--limit=1']);
            equal(0, $status, $error);
            equal([1], array_column(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['resultados'], 'id'));
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'cli produces csv and geojson' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            file_put_contents($file, json_encode(sampleCatalog(), JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--format=csv']);
            equal(0, $status);
            check(str_contains($out, 'ID,Nome,UF'), 'CSV ausente');
            [$status, $out] = executeCli([$file, '--format=geojson']);
            equal(0, $status);
            equal(3, count(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['features']));
        } finally {
            unlink($file);
        }
    },
    'cli accepts a 5 MB UTF-8 BOM catalog' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $document = "\xEF\xBB\xBF" . json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            $contents = str_pad($document, 5_000_000, ' ');
            equal(5_000_000, file_put_contents($file, $contents));
            [$status, $out, $error] = executeCli([$file, '--format=stats']);
            equal(0, $status);
            equal('', $error);
            equal(4, json_decode($out, true, 32, JSON_THROW_ON_ERROR)['total_municipios']);
        } finally {
            unlink($file);
        }
    },
    'cli rejects a catalog one byte larger than 5 MB before decoding' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $document = "\xEF\xBB\xBF" . json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            $contents = str_pad($document, 5_000_001, ' ');
            equal(5_000_001, file_put_contents($file, $contents));
            [$status, $out, $error] = executeCli([$file]);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, '5 MB'), 'Limite não apresentado na CLI');
        } finally {
            unlink($file);
        }
    },
    'legacy CLI preserves its output and applies the same 5 MB cap' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog-legacy');
        $municipality = ['id' => 19, 'nome' => 'Vila Fictícia', 'uf' => 'RN', 'extra' => 'preservado'];
        $document = json_encode([
            'fonte' => 'Exemplo fictício', 'atualizado_em' => '2026-12-08',
            'municipios' => [$municipality],
        ], JSON_THROW_ON_ERROR);
        try {
            file_put_contents($file, $document);
            [$status, $normal, $error] = executeCli([$file, 'RN', 'vila'], 'main.php');
            equal(0, $status);
            equal('', $error);
            equal([$municipality], json_decode($normal, true, 32, JSON_THROW_ON_ERROR)['resultados']);

            $contents = str_pad("\xEF\xBB\xBF" . $document, 5_000_000, ' ');
            equal(5_000_000, file_put_contents($file, $contents));
            [$status, $out, $error] = executeCli([$file, 'RN', 'vila'], 'main.php');
            equal(0, $status);
            equal('', $error);
            equal($normal, $out);
            equal($contents, file_get_contents($file));

            $contents .= ' ';
            equal(5_000_001, file_put_contents($file, $contents));
            [$status, $out, $error] = executeCli([$file, 'RN', 'vila'], 'main.php');
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, '5 MB'), 'Limite não apresentado na CLI legada');
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
        [$status, $out, $error] = executeCli([$file, 'RN', 'vila'], 'main.php');
        equal(2, $status);
        equal('', $out);
        check(str_contains($error, 'Falha de leitura'), 'Mensagem legada de arquivo ausente');
    },
    'matches only the exact IBGE code and composes with other filters' => function (): void {
        $catalog = Catalog::validate(sampleCatalog());
        $exact = Catalog::search($catalog, ['codigo_ibge' => '2408102']);
        equal([1], array_column($exact['resultados'], 'id'));
        equal(0, Catalog::search($catalog, ['codigo_ibge' => '2408102', 'uf' => 'PE'])['total']);
        equal(0, Catalog::search($catalog, ['codigo_ibge' => '9999999'])['total']);
        invalid(fn () => Catalog::search($catalog, ['codigo_ibge' => 2408102]), 'codigo_ibge');
    },
    'cli filters JSON and GeoJSON by exact IBGE code without rewriting input' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $original = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $original);
            [$status, $out, $error] = executeCli([$file, '--codigo-ibge=2412005', '--uf=RN']);
            equal(0, $status, $error);
            equal('', $error);
            $result = json_decode($out, true, 32, JSON_THROW_ON_ERROR);
            equal(1, $result['total']);
            equal([2], array_column($result['resultados'], 'id'));
            [$status, $out, $error] = executeCli([$file, '--codigo-ibge=2412005', '--format=geojson']);
            equal(0, $status, $error);
            equal([2], array_column(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['features'], 'id'));

            foreach (['240810', '24081020', 'abcdefg', '', "2408102\n"] as $invalid) {
                [$status, $out, $error] = executeCli([$file, "--codigo-ibge=$invalid"]);
                equal(2, $status);
                equal('', $out);
                check(str_contains($error, '7 dígitos'), 'Código inválido não sinalizado');
            }
            [$status, $out, $error] = executeCli([$file, '--codigo-ibge=2412005', '--format=stats']);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, 'catálogo completo'), 'Estatística não pode aceitar filtro');
            equal($original, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'bounding box applies inclusive coordinates before pagination' => function (): void {
        $catalog = Catalog::validate(sampleCatalog());
        $box = '-35.329,-5.7945,-35.211,-5.793';
        $first = Catalog::search($catalog, ['bbox' => $box, 'uf' => 'RN', 'sort' => 'id', 'limit' => 1]);
        equal(2, $first['total']);
        equal(['RN' => 2], $first['quantidade_por_uf']);
        equal(1, $first['paginacao']['proximo_offset']);
        equal([1], array_column($first['resultados'], 'id'));
        $second = Catalog::search($catalog, ['bbox' => $box, 'sort' => 'id', 'offset' => 1]);
        equal([2], array_column($second['resultados'], 'id'));
        equal(0, Catalog::search($catalog, ['bbox' => $box, 'coordenadas' => 'ausentes'])['total']);
        equal(1, Catalog::search($catalog, ['bbox' => '-35.211,-5.7945,-35.211,-5.7945'])['total']);
        $radius = Catalog::search($catalog, [
            'bbox' => $box, 'latitude' => -5.7945, 'longitude' => -35.211, 'raio_km' => 1,
        ]);
        equal([1], array_column($radius['resultados'], 'id'));
    },
    'CLI exports a geographic box and rejects malformed bounds' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            $box = '--bbox=-35.329,-5.7945,-35.211,-5.793';
            [$status, $out, $error] = executeCli([$file, $box, '--format=geojson', '--sort=id', '--offset=1']);
            equal(0, $status, $error);
            equal('', $error);
            equal([2], array_column(json_decode($out, true, 32, JSON_THROW_ON_ERROR)['features'], 'id'));

            [$status, $out, $error] = executeCli([$file, $box, '--format=csv', '--codigo-ibge=2408102']);
            equal(0, $status, $error);
            check(str_contains($out, 'Natal'), 'Natal está na área');
            check(!str_contains($out, 'Recife'), 'Recife está fora da área');
            foreach (['', '-35,-5,-34', '-35,nan,-34,0', '0,0,181,1', '0,-91,1,0',
                '-34,-6,-35,-4', '-36,-4,-34,-6', '0,0,1e400,1'] as $malformed) {
                [$status, $out, $error] = executeCli([$file, "--bbox=$malformed"]);
                equal(2, $status);
                equal('', $out);
                check(str_contains($error, 'bbox'), 'Retângulo inválido não sinalizado');
            }
            [$status, $out, $error] = executeCli([$file, $box, '--format=stats']);
            equal(2, $status);
            equal('', $out);
            check(str_contains($error, 'catálogo completo'), 'Estatística não pode aceitar bbox');
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'CLI counts filtered municipalities by state without listing records' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--coordenadas=presentes',
                '--format=contagem', '--offset=9', '--limit=1']);
            equal(0, $status, $error);
            equal('', $error);
            equal(['total' => 3, 'quantidade_por_uf' => ['PE' => 1, 'RN' => 2]],
                json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--uf=AC', '--format=contagem']);
            equal(0, $status, $error);
            equal('', $error);
            equal(['total' => 0, 'quantidade_por_uf' => []], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--uf=invalida', '--format=contagem']);
            equal(2, $status);
            equal('', $out);
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'CLI summarizes field coverage for the complete filtered selection' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--format=cobertura',
                '--ufs=RN,PE', '--limit=1', '--offset=99']);
            equal(0, $status, $error);
            equal(['total' => 4, 'cobertura_por_uf' => [
                'PE' => ['total' => 1, 'com_ibge' => 0, 'com_populacao' => 1, 'com_coordenadas' => 1, 'completo' => 0],
                'RN' => ['total' => 3, 'com_ibge' => 2, 'com_populacao' => 2, 'com_coordenadas' => 2, 'completo' => 2],
            ]], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=cobertura',
                '--uf=RN', '--cadastro=incompleto']);
            equal(0, $status, $error);
            equal(['total' => 1, 'cobertura_por_uf' => [
                'RN' => ['total' => 1, 'com_ibge' => 0, 'com_populacao' => 0, 'com_coordenadas' => 0, 'completo' => 0],
            ]], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=cobertura', '--uf=AC']);
            equal(0, $status, $error);
            equal(['total' => 0, 'cobertura_por_uf' => []], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--format=cobertura', '--limit=0']);
            equal(2, $status);
            equal('', $out);
            equal($contents, file_get_contents($file));
            $zero = sampleCatalog();
            $zero['municipios'][0]['populacao'] = 0;
            $zero['municipios'][0]['latitude'] = 0;
            $zero['municipios'][0]['longitude'] = 0;
            file_put_contents($file, json_encode($zero, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=cobertura', '--codigo-ibge=2408102']);
            equal(0, $status, $error);
            equal(['total' => 1, 'cobertura_por_uf' => [
                'RN' => ['total' => 1, 'com_ibge' => 1, 'com_populacao' => 1, 'com_coordenadas' => 1, 'completo' => 1],
            ]], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            $zero['municipios'][2]['uf'] = 'XX';
            file_put_contents($file, json_encode($zero, JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--format=cobertura', '--uf=RN']);
            equal(2, $status);
            equal('', $out);
        } finally {
            unlink($file);
        }
    },
    'CLI population bands count the filtered selection including unknown and boundaries' => function (): void {
        $input = sampleCatalog(['municipios' => []]);
        $values = [null, 0, 9999, 10000, 99999, 100000, 999999, 1000000, PHP_INT_MAX];
        foreach ($values as $index => $population) {
            $input['municipios'][] = ['id' => $index + 1, 'nome' => 'Aurora ' . $index,
                'uf' => $index === 8 ? 'PE' : 'RN', 'populacao' => $population];
        }
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $contents = json_encode($input, JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            [$status, $out, $error] = executeCli([$file, '--format=faixas-populacao',
                '--uf=RN', '--limit=1', '--offset=99']);
            equal(0, $status, $error);
            equal(['total' => 8, 'faixas_por_uf' => ['RN' => [
                'sem_dado' => 1, '0_a_9999' => 2, '10000_a_99999' => 2,
                '100000_a_999999' => 2, '1000000_ou_mais' => 1,
            ]]], json_decode($out, true, 32, JSON_THROW_ON_ERROR));
            [$status, $out, $error] = executeCli([$file, '--format=faixas-populacao',
                '--min-pop=1000000']);
            equal(0, $status, $error);
            $data = json_decode($out, true, 32, JSON_THROW_ON_ERROR);
            equal(2, $data['total']);
            equal(['PE', 'RN'], array_keys($data['faixas_por_uf']));
            foreach ($data['faixas_por_uf'] as $counts) {
                equal(1, array_sum($counts));
                equal(1, $counts['1000000_ou_mais']);
            }
            [$status, $out] = executeCli([$file, '--format=faixas-populacao', '--uf=AC']);
            equal(0, $status);
            equal(['total' => 0, 'faixas_por_uf' => []], json_decode($out, true));
            foreach (['--limit=0', '--uf=XX'] as $bad) {
                [$status, $out] = executeCli([$file, '--format=faixas-populacao', $bad]);
                equal(2, $status);
                equal('', $out);
            }
            equal($contents, file_get_contents($file));
            $input['municipios'][8]['populacao'] = -1;
            file_put_contents($file, json_encode($input, JSON_THROW_ON_ERROR));
            [$status, $out] = executeCli([$file, '--format=faixas-populacao', '--uf=RN']);
            equal(2, $status);
            equal('', $out);
        } finally {
            unlink($file);
        }
    },
    'CLI exports only IBGE codes as strings and pages after dropping missing codes' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $contents = json_encode(sampleCatalog(), JSON_THROW_ON_ERROR);
            file_put_contents($file, $contents);
            [$status, $output, $error] = executeCli([
                $file, '--format=codigos-ibge', '--uf=RN', '--sort=nome', '--limit=1', '--offset=1',
            ]);
            equal(0, $status, $error);
            equal([
                'total' => 2, 'paginacao' => ['limit' => 1, 'offset' => 1, 'proximo_offset' => null],
                'codigos_ibge' => ['2412005'],
            ], json_decode($output, true, 32, JSON_THROW_ON_ERROR));
            [$status, $output] = executeCli([$file, '--format=codigos-ibge', '--uf=AC']);
            equal(0, $status);
            equal([], json_decode($output, true, 32, JSON_THROW_ON_ERROR)['codigos_ibge']);
            [$status, $output] = executeCli([$file, '--format=codigos-ibge', '--ibge=ausente']);
            equal(2, $status);
            equal('', $output);
            equal($contents, file_get_contents($file));
        } finally {
            unlink($file);
        }
    },
    'cli rejects conflicting duplicate filter options' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            file_put_contents($file, json_encode(sampleCatalog(), JSON_THROW_ON_ERROR));
            foreach ([['--uf=RN', '--uf=PE'], ['--format=json', '--format=csv']] as $options) {
                [$status, $output, $error] = executeCli([$file, ...$options]);
                equal(2, $status);
                equal('', $output);
                check(str_contains($error, 'repetida'), 'Opção repetida não sinalizada');
            }
        } finally {
            unlink($file);
        }
    },
    'cli rejects integer overflow and preserves exact population bounds' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            $input = sampleCatalog();
            $input['municipios'][0]['populacao'] = PHP_INT_MAX;
            file_put_contents($file, json_encode($input, JSON_THROW_ON_ERROR));
            $max = (string) PHP_INT_MAX;
            foreach (['min-pop', 'max-pop', 'limit', 'offset'] as $option) {
                [$status, $output, $error] = executeCli([$file, "--$option={$max}0"]);
                equal(2, $status);
                equal('', $output);
                check(str_contains($error, 'fora do intervalo'), 'Limite inteiro não sinalizado');
            }
            [$status, $output, $error] = executeCli([
                $file, "--min-pop=000$max", "--max-pop=$max", '--limit=01', '--offset=000',
            ]);
            equal(0, $status);
            equal('', $error);
            $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
            equal(1, $result['total']);
            equal(PHP_INT_MAX, $result['resultados'][0]['populacao']);
        } finally {
            unlink($file);
        }
    },
    'cli reports errors without tracebacks' => function (): void {
        $file = tempnam(sys_get_temp_dir(), 'catalog');
        try {
            file_put_contents($file, '{');
            [$status, , $error] = executeCli([$file]);
            equal(2, $status);
            check(str_contains($error, 'Erro:'), 'Mensagem amigável ausente');
            [$status] = executeCli([$file, '--limit=no']);
            equal(2, $status);
            [$status] = executeCli([$file, '--format=wrong']);
            equal(2, $status);
        } finally {
            unlink($file);
        }
    },
];

$failures = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[OK] $name\n";
    } catch (Throwable $error) {
        $failures++;
        fwrite(STDERR, "[FAIL] $name: " . $error->getMessage() . "\n");
    }
}
echo sprintf("%d testes; %d falhas\n", count($tests), $failures);
exit($failures === 0 ? 0 : 1);
