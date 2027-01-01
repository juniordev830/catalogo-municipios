<?php
declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

putenv('CACHE_STORE=array');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(function (Throwable $error): void { fwrite(STDERR, (string) $error); exit(1); });
$checks = 0;
function http(string $method, string $uri, int $status, ?string $body = null, ?callable $verify = null, array $server = []) {
    global $kernel, $checks;
    $request = Request::create($uri, $method, [], [], [], $server + ['HTTP_ACCEPT'=>'application/json', 'CONTENT_TYPE'=>'application/json'], $body);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== $status || ($verify && !$verify($response))) {
        throw new RuntimeException("$method $uri: expected $status, got ".$response->getStatusCode().' '.$response->getContent());
    }
    $checks++;
    return $response;
}
function payload($response): array { return json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR); }

use Municipios\Catalog;
$catalog = Catalog::validate(json_decode(file_get_contents(__DIR__.'/../../examples/catalogo.json'), true, 64, JSON_THROW_ON_ERROR));
$queries = [
    ['limit'=>1,'offset'=>1], ['min_pop'=>0,'max_pop'=>10000000],
    ['latitude'=>-5.79,'longitude'=>-35.21,'raio_km'=>20000,'sort'=>'distancia'],
    ['sort'=>'populacao','order'=>'desc','limit'=>2], ['termo'=>'Natal'],
    ['ufs'=>'RN,PE', 'limit'=>1], ['codigo_ibge'=>'2408102'],
    ['ibge'=>'ausente'], ['populacao'=>'ausente'], ['coordenadas'=>'ausentes'],
    ['cadastro'=>'incompleto'], ['bbox'=>'-36,-6,-35,-5'],
    ['ufs'=>'RN', 'coordenadas'=>'ausentes', 'sort'=>'id', 'limit'=>1],
];
foreach ($queries as $filters) {
    http('GET', '/api/municipios?'.http_build_query($filters), 200, null,
        fn ($r) => payload($r) === Catalog::search($catalog, $filters));
}
foreach (['limit=0','limit=1001','offset=-1','limit[]=1','min_pop=1.5','latitude=1','longitude=500','latitude=NaN&longitude=0&raio_km=1','min_pop=2&max_pop=1','limit=99999999999999999999999','sort[]=id','raio_km=-1','uf=RN&ufs=PE','ufs=ZZ','ufs=','codigo_ibge=123','codigo_ibge[]=2408102','ibge=sim','populacao=sim','coordenadas=sim','cadastro=sim','bbox=0,0,0','bbox=1,1,0,0'] as $query) {
    http('GET', '/api/municipios?'.$query, 422);
}
http('GET', '/api/municipios/exportar/csv?limit=1', 200, null,
    fn ($r) => $r->getContent() === Catalog::csv(Catalog::search($catalog, ['limit'=>1])) && str_contains($r->headers->get('Content-Disposition'), 'municipios.csv'));
http('GET', '/api/municipios/exportar/geojson?uf=RN', 200, null,
    fn ($r) => payload($r) === Catalog::geojson(Catalog::search($catalog, ['uf'=>'RN'])));
http('GET', '/api/municipios/exportar/csv?ufs=RN&cadastro=incompleto&limit=1', 200, null,
    fn ($r) => $r->getContent() === Catalog::csv(Catalog::search($catalog, ['ufs'=>'RN', 'cadastro'=>'incompleto','limit'=>1])));
http('GET', '/api/municipios/exportar/geojson?coordenadas=ausentes', 200, null,
    fn ($r) => payload($r)['features'] === []);
http('GET', '/api/municipios/exportar/geojson?bbox=0,0,0', 422);
http('GET', '/api/municipios/exportar/html', 404);
// A synthetic mixed catalog exercises positive/negative results, code strings and
// geographic pagination instead of only the default fixture's missing fields.
$mixed = Catalog::validate([
    'fonte'=>'Fixture sintética', 'atualizado_em'=>'2026-12-01',
    'municipios'=>[
        ['id'=>1, 'nome'=>'Alfa', 'uf'=>'RN'],
        ['id'=>2, 'nome'=>'Beta', 'uf'=>'RN', 'codigo_ibge'=>'0000002',
             'latitude'=>-5.5, 'longitude'=>-35.5, 'populacao'=>0],
        ['id'=>3, 'nome'=>'Gama', 'uf'=>'PB', 'codigo_ibge'=>'0000003',
             'latitude'=>-7.1, 'longitude'=>-34.8, 'populacao'=>200],
    ],
]);
$file = tempnam(sys_get_temp_dir(), 'catalog-http-');
if ($file === false) throw new RuntimeException('Não foi possível preparar fixture HTTP');
$previousPath = config('catalog.path');
try {
    file_put_contents($file, json_encode($mixed, JSON_THROW_ON_ERROR));
    config(['catalog.path'=>$file]);
    foreach ([
        ['codigo_ibge'=>'0000002'], ['ufs'=>'RN,PB','ibge'=>'presente'],
        ['bbox'=>'-36,-6,-35,-5'], ['cadastro'=>'completo','populacao'=>'presente'],
        ['ufs'=>'RN','coordenadas'=>'ausentes'], ['codigo_ibge'=>'0000002','ibge'=>'ausente'],
    ] as $filters) {
        http('GET', '/api/municipios?'.http_build_query($filters), 200, null,
            fn ($r) => payload($r) === Catalog::search($mixed, $filters));
    }
    http('GET', '/api/municipios/exportar/geojson?limit=1', 200, null,
        fn ($r) => payload($r) === Catalog::geojson(Catalog::search($mixed, ['limit'=>1,'coordenadas'=>'presentes'])));
    http('GET', '/api/municipios/exportar/geojson?coordenadas=ausentes', 200, null,
        fn ($r) => payload($r)['features'] === []);
    http('GET', '/api/municipios/exportar/csv?codigo_ibge=0000002', 200, null,
        fn ($r) => $r->getContent() === Catalog::csv(Catalog::search($mixed,['codigo_ibge'=>'0000002'])));
} finally {
    config(['catalog.path'=>$previousPath]);
    unlink($file);
}
$probe = '/api/municipios'; $probeStatus = 200;

Cache::store('array')->flush();
for ($i = 0; $i < 60; $i++) http('GET', $probe, $probeStatus);
http('GET', $probe, 429, null, fn ($r) => $r->headers->has('Retry-After'));
http('GET', '/up', 200);
http('PUT', '/storage/probe', 404);
echo "API regression checks passed: $checks\n";
