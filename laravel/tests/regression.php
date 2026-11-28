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
];
foreach ($queries as $filters) {
    http('GET', '/api/municipios?'.http_build_query($filters), 200, null,
        fn ($r) => payload($r) === Catalog::search($catalog, $filters));
}
foreach (['limit=0','limit=1001','offset=-1','limit[]=1','min_pop=1.5','latitude=1','longitude=500','latitude=NaN&longitude=0&raio_km=1','min_pop=2&max_pop=1','limit=99999999999999999999999','sort[]=id','raio_km=-1'] as $query) {
    http('GET', '/api/municipios?'.$query, 422);
}
http('GET', '/api/municipios/exportar/csv?limit=1', 200, null,
    fn ($r) => $r->getContent() === Catalog::csv(Catalog::search($catalog, ['limit'=>1])) && str_contains($r->headers->get('Content-Disposition'), 'municipios.csv'));
http('GET', '/api/municipios/exportar/geojson?uf=RN', 200, null,
    fn ($r) => payload($r) === Catalog::geojson(Catalog::search($catalog, ['uf'=>'RN'])));
http('GET', '/api/municipios/exportar/html', 404);
$probe = '/api/municipios'; $probeStatus = 200;

Cache::store('array')->flush();
for ($i = 0; $i < 60; $i++) http('GET', $probe, $probeStatus);
http('GET', $probe, 429, null, fn ($r) => $r->headers->has('Retry-After'));
http('GET', '/up', 200);
http('PUT', '/storage/probe', 404);
echo "API regression checks passed: $checks\n";
