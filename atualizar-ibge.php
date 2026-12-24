<?php
declare(strict_types=1);

require_once __DIR__ . '/src/IbgeCache.php';

use Municipios\IbgeCache;

if ($argc !== 2 || in_array($argv[1], ['--help', '-h'], true)) {
    fwrite(STDOUT, "Uso: php atualizar-ibge.php DIRETORIO_PRIVADO\n");
    exit($argc === 2 ? 0 : 2);
}

try {
    $result = IbgeCache::refresh($argv[1], IbgeCache::download(...), gmdate('Y-m-d'));
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
} catch (\RuntimeException | \InvalidArgumentException | \JsonException $error) {
    fwrite(STDERR, 'Erro: ' . $error->getMessage() . "\n");
    exit(2);
}
