<?php
declare(strict_types=1);

use App\Http\Controllers\CatalogController;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

putenv('CACHE_STORE=array');
putenv('SESSION_DRIVER=array');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
});

function requestStatisticsFixture(Kernel $kernel, string $path, int $status): array
{
    $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException("Status inesperado para $path: ".$response->getStatusCode());
    }
    if (!str_starts_with($response->headers->get('Content-Type', ''), 'application/json')) {
        throw new RuntimeException("A resposta de $path não é JSON");
    }
    return json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR);
}

$fixture = tempnam(sys_get_temp_dir(), 'population-test-');
if ($fixture === false) {
    throw new RuntimeException('Não foi possível criar o catálogo fictício');
}
try {
    $app->instance(CatalogController::class, new CatalogController($fixture));
    $app['config']->set('app.debug', true);
    $data = [
        'fonte' => 'Catálogo fictício',
        'atualizado_em' => '2030-01-02',
        'municipios' => [
            ['id' => 1, 'nome' => 'Porto Fictício', 'uf' => 'RN', 'populacao' => PHP_INT_MAX - 1],
            ['id' => 2, 'nome' => 'Serra Fictícia', 'uf' => 'PE', 'populacao' => 1],
        ],
    ];
    file_put_contents($fixture, json_encode($data, JSON_THROW_ON_ERROR));
    $exact = requestStatisticsFixture($kernel, '/api/municipios/estatisticas', 200);
    if ($exact['populacao_somada_dos_registros'] !== PHP_INT_MAX) {
        throw new RuntimeException('O limite exato deve continuar inteiro');
    }

    $data['municipios'][1]['populacao'] = 2;
    file_put_contents($fixture, json_encode($data, JSON_THROW_ON_ERROR));
    $overflow = requestStatisticsFixture($kernel, '/api/municipios/estatisticas', 500);
    if ($overflow !== ['erro' => 'Não foi possível calcular a população somada do catálogo.']) {
        throw new RuntimeException('Erro precisa ser estável e não incluir detalhes internos');
    }

    $list = requestStatisticsFixture($kernel, '/api/municipios?uf=RN', 200);
    if ($list['total'] !== 1 || $list['resultados'][0]['populacao'] !== PHP_INT_MAX - 1) {
        throw new RuntimeException('A consulta não depende do total populacional');
    }
    // O arquivo do servidor usa o mesmo limite, BOM e validação da CLI.
    $valid = json_encode($data, JSON_THROW_ON_ERROR);
    $valid = str_replace('"populacao":2', '"populacao":1', $valid);
    file_put_contents($fixture, "\xEF\xBB\xBF".$valid);
    requestStatisticsFixture($kernel, '/api/municipios', 200);
    $error = ['erro' => 'Catálogo indisponível ou inválido.'];
    $exactBytes = $valid.str_repeat(' ', 5_000_000 - strlen($valid));
    file_put_contents($fixture, $exactBytes);
    requestStatisticsFixture($kernel, '/api/municipios', 200);
    foreach ([$exactBytes.' ', '{', 'null', '{"fonte":"Fictícia","atualizado_em":"2030-01-02","municipios":"invalido"}'] as $invalid) {
        file_put_contents($fixture, $invalid);
        foreach (['/api/municipios', '/api/municipios/estatisticas', '/api/municipios/exportar/csv'] as $path) {
            if (requestStatisticsFixture($kernel, $path, 500) !== $error) {
                throw new RuntimeException('Erro do catálogo deve ser genérico');
            }
        }
    }
    unlink($fixture);
    if (requestStatisticsFixture($kernel, '/api/municipios', 500) !== $error) {
        throw new RuntimeException('Arquivo ausente deve produzir erro estável');
    }
} finally {
    if (is_file($fixture)) unlink($fixture);
}
echo "18 cenários HTTP para estatísticas e integridade do catálogo passaram\n";
