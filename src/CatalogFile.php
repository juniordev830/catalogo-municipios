<?php
declare(strict_types=1);

namespace Municipios;

final class CatalogFile
{
    private const MAX_BYTES = 5_000_000;

    /** Read a bounded local catalog, counting its BOM before stripping it. */
    public static function read(
        string $path,
        string $unavailable = 'Arquivo não encontrado ou ilegível',
        string $failed = 'Falha ao ler catálogo'
    ): string {
        if (!is_file($path) || !is_readable($path)) {
            throw new \RuntimeException($unavailable);
        }
        $contents = @file_get_contents($path, false, null, 0, self::MAX_BYTES + 1);
        if ($contents === false) {
            throw new \RuntimeException($failed);
        }
        if (strlen($contents) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Catálogo JSON excede 5 MB');
        }
        return str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;
    }
}
