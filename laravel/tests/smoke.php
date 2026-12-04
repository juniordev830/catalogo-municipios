<?php
declare(strict_types=1);
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
putenv('CACHE_STORE=array');
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(function (Throwable $error): void { fwrite(STDERR, (string) $error); exit(1); });
function check(Kernel $kernel, string $method, string $uri, ?string $body, int $status, ?callable $verify = null): void {
    $request = Request::create($uri, $method, [], [], [], ['HTTP_ACCEPT'=>'application/json', 'CONTENT_TYPE'=>'application/json'], $body);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() !== $status || ($verify && !$verify(json_decode($response->getContent(), true, 64, JSON_THROW_ON_ERROR)))) {
        throw new RuntimeException("$method $uri: expected $status, got ".$response->getStatusCode());
    }
}
check($kernel, 'GET', '/api/municipios?uf=RN', null, 200, fn ($data) => $data['total'] === 2);
check($kernel, 'GET', '/api/municipios?uf=ZZ', null, 422);
check($kernel, 'GET', '/api/municipios?uf[]=RN', null, 422);
check($kernel, 'GET', '/api/municipios/estatisticas', null, 200, fn ($data) => $data['total_municipios'] === 3);
echo "API smoke tests passed\n";
