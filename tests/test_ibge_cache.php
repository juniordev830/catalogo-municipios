<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/IbgeCache.php';
use Municipios\IbgeCache;
use Municipios\Catalog;
use Municipios\CatalogFile;

$checks = 0;
function check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function rejects(callable $operation, string $message): void {
    try { $operation(); }
    catch (RuntimeException | InvalidArgumentException | JsonException) { check(true, $message); return; }
    throw new RuntimeException($message);
}
$states = [11=>'RO',12=>'AC',13=>'AM',14=>'RR',15=>'PA',16=>'AP',17=>'TO',21=>'MA',22=>'PI',23=>'CE',24=>'RN',25=>'PB',26=>'PE',27=>'AL',28=>'SE',29=>'BA',31=>'MG',32=>'ES',33=>'RJ',35=>'SP',41=>'PR',42=>'SC',43=>'RS',50=>'MS',51=>'MT',52=>'GO',53=>'DF'];
$rows = [];
foreach ($states as $id=>$state) {
    for ($i=1; $i<=190; $i++) {
        $rows[] = ['id'=>$id*100000+$i, 'nome'=>"Município fictício $state $i",
            'microrregiao'=>null, 'regiao-imediata'=>['regiao-intermediaria'=>['UF'=>['id'=>$id,'sigla'=>$state]]]];
    }
}
$fixture = json_encode($rows, JSON_THROW_ON_ERROR);
$catalog = IbgeCache::normalize($fixture, '2026-12-31');
check(count($catalog['municipios']) === 5130, 'Total incorreto');
check($catalog['fonte'] === IbgeCache::SOURCE && $catalog['atualizado_em'] === '2026-12-31', 'Origem/data');
check($catalog['municipios'][0]['populacao'] === null && $catalog['municipios'][0]['latitude'] === null && $catalog['municipios'][0]['longitude'] === null, 'Não inventar dados');
$filtered=Catalog::search($catalog, ['uf'=>'RN', 'codigo_ibge'=>'2400001']);
rejects(fn()=>IbgeCache::normalize($fixture, '2026-02-30'), 'Data inválida aceita');
check($filtered['total']===1 && $filtered['resultados'][0]['codigo_ibge']==='2400001', 'Consulta offline textual');
foreach (['[]', '{}', '[{}]', 'broken', str_repeat('x',5000001)] as $invalid) {
    rejects(fn()=>IbgeCache::normalize($invalid, '2026-12-31'), 'Resposta incompleta ou excessiva aceita');
}
foreach (['duplicate','wrong-state','missing-modern-uf','string-id','empty-name','wrong-uf-prefix'] as $case) {
    $bad=$rows;
    switch($case) {
        case 'duplicate': $bad[1]=$bad[0]; break;
        case 'wrong-state': $bad[0]['regiao-imediata']['regiao-intermediaria']['UF']['sigla']='RN'; break;
        case 'missing-modern-uf': unset($bad[0]['regiao-imediata']); break;
        case 'string-id': $bad[0]['id']=(string)$bad[0]['id']; break;
        case 'empty-name': $bad[0]['nome']=''; break;
        case 'wrong-uf-prefix': $bad[0]['id']=2409999; break;
    }
    rejects(fn()=>IbgeCache::normalize(json_encode($bad, JSON_THROW_ON_ERROR), '2026-12-31'), "Caso $case aceito");
}
$withoutDf = $rows;
for ($i=0;$i<190;$i++) {
    $withoutDf[count($rows)-190+$i] = ['id'=>1101000+$i, 'nome'=>'Outro município fictício',
        'regiao-imediata'=>['regiao-intermediaria'=>['UF'=>['id'=>11,'sigla'=>'RO']]]];
}
rejects(fn()=>IbgeCache::normalize(json_encode($withoutDf, JSON_THROW_ON_ERROR), '2026-12-31'), 'UF ausente aceita');
$directory=sys_get_temp_dir().'/ibge-fixture-'.bin2hex(random_bytes(8));
mkdir($directory,0700);
$file=$directory.'/'.IbgeCache::FILENAME;
try {
    $result=IbgeCache::refresh($directory, fn()=>$fixture, '2026-12-31');
    check($result['total']===5130 && is_file($file), 'Cache não criado');
    $hash=hash_file('sha256',$file);
    check((fileperms($file) & 0777) === 0600, 'Cache não é privado');
    $restored=Catalog::validate(json_decode(CatalogFile::read($file),true,64,JSON_THROW_ON_ERROR));
    check($restored===$catalog, 'Cache não compatível');
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>throw new RuntimeException('rede indisponível'), '2027-01-01'), 'Falha de rede aceita');
    check(hash_file('sha256',$file)===$hash, 'Falha de rede alterou cache');
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>'[]', '2027-01-01'), 'Resposta parcial aceita');
    check(hash_file('sha256',$file)===$hash, 'Falha de validação alterou cache');
    $missing = $rows;
    array_pop($missing);
    // A partial response may pass the national minimum and still cover all 27 UFs.
    check(count(IbgeCache::normalize(json_encode($missing, JSON_THROW_ON_ERROR), '2027-01-01')['municipios']) === 5129, 'Fixture de resposta incompleta inválida');
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>json_encode($missing, JSON_THROW_ON_ERROR), '2027-01-01'), 'Resposta com município anterior ausente aceita');
    check(hash_file('sha256',$file)===$hash, 'Resposta com ausência alterou cache');
    $replaced = $rows;
    $replaced[0]['id'] = 1100999;
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>json_encode($replaced, JSON_THROW_ON_ERROR), '2027-01-01'), 'Troca de código sem revisão aceita');
    check(hash_file('sha256',$file)===$hash, 'Troca de código alterou cache');
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>$fixture, '2026-12-30'), 'Data de recuperação regressiva aceita');
    check(hash_file('sha256',$file)===$hash, 'Data regressiva alterou cache');
    $lock=fopen($directory.'/.ibge-refresh.lock','c');
    flock($lock, LOCK_EX);
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>$fixture, '2027-01-01'), 'Concorrência não bloqueada');
    flock($lock,LOCK_UN); fclose($lock);
    check(hash_file('sha256',$file)===$hash, 'Concorrência alterou cache');
    IbgeCache::refresh($directory, fn()=>$fixture, '2027-01-01');
    check(hash_file('sha256',$file)!==$hash && json_decode(file_get_contents($file),true)['atualizado_em']==='2027-01-01', 'Cache não atualizou');
    $expanded = $rows;
    $expanded[0]['nome'] = 'Município fictício renomeado';
    $expanded[] = $rows[0];
    $expanded[count($expanded)-1]['id'] = 1100999;
    $result = IbgeCache::refresh($directory, fn()=>json_encode($expanded, JSON_THROW_ON_ERROR), '2027-01-01');
    $newCatalog = json_decode(file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
    check($result['total'] === 5131 && $newCatalog['municipios'][0]['nome'] === 'Município fictício renomeado', 'Adição ou renomeação legítima rejeitada');
    check(glob($directory.'/.ibge-tmp-*')===[], 'Arquivo temporário residual');
    unlink($file); file_put_contents($file, 'não sobrescrever');
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>$fixture, '2027-01-01'), 'Arquivo alheio sobrescrito');
    check(file_get_contents($file)==='não sobrescrever','Arquivo alheio alterado');
    unlink($file); symlink($directory.'/.ibge-refresh.lock',$file);
    rejects(fn()=>IbgeCache::refresh($directory, fn()=>$fixture, '2027-01-01'), 'Symlink aceito');
    unlink($file);
} finally {
    if (is_file($file) || is_link($file)) unlink($file);
    unlink($directory.'/.ibge-refresh.lock');
    rmdir($directory);
}
echo "$checks verificações de importação/cache IBGE aprovadas\n";
