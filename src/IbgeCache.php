<?php
declare(strict_types=1);

namespace Municipios;

require_once __DIR__ . '/Catalog.php';
require_once __DIR__ . '/CatalogFile.php';

/** Explicit refresh of public locality data; ordinary queries remain offline. */
final class IbgeCache
{
    public const URL = 'https://servicodados.ibge.gov.br/api/v1/localidades/municipios';
    public const SOURCE = 'IBGE — API de Localidades: ' . self::URL;
    public const FILENAME = 'ibge-municipios.json';
    private const MAX_BYTES = 5_000_000;
    private const UF_CODES = [
        11=>'RO',12=>'AC',13=>'AM',14=>'RR',15=>'PA',16=>'AP',17=>'TO',
        21=>'MA',22=>'PI',23=>'CE',24=>'RN',25=>'PB',26=>'PE',27=>'AL',28=>'SE',29=>'BA',
        31=>'MG',32=>'ES',33=>'RJ',35=>'SP',41=>'PR',42=>'SC',43=>'RS',
        50=>'MS',51=>'MT',52=>'GO',53=>'DF',
    ];

    /** Only the fixed public endpoint; bounded response, verified TLS and no redirects. */
    public static function download(): string
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('A atualização online requer a extensão PHP cURL.');
        }
        $curl = curl_init(self::URL);
        $contents = '';
        try {
            curl_setopt_array($curl, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$contents): int {
                    if (strlen($contents) + strlen($chunk) > self::MAX_BYTES) return 0;
                    $contents .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($curl);
            if ($ok !== true || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
                throw new \RuntimeException('Não foi possível atualizar pela API oficial do IBGE.');
            }
            return $contents;
        } finally {
            unset($curl);
        }
    }

    /** Validate consumed official fields, including modern geographic hierarchy. */
    public static function normalize(string $contents, string $date): array
    {
        if (strlen($contents) > self::MAX_BYTES) throw new \InvalidArgumentException('Resposta IBGE excede 5 MB.');
        $rows = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
        // A national catalogue should not be replaced by an empty or obviously partial response.
        // The lower bound is a sanity guard, not an assertion of current official totals.
        if (!is_array($rows) || !array_is_list($rows) || count($rows) < 5000 || count($rows) > 10000) {
            throw new \InvalidArgumentException('Resposta nacional IBGE ausente, inválida ou incompleta.');
        }
        $municipalities = [];
        $states = [];
        foreach ($rows as $row) {
            $code = $row['id'] ?? null;
            $name = $row['nome'] ?? null;
            $uf = $row['regiao-imediata']['regiao-intermediaria']['UF'] ?? null;
            if (!is_int($code) || strlen((string) $code) !== 7 || !is_string($name)
                || !is_array($uf) || !is_int($uf['id'] ?? null)
                || !isset(self::UF_CODES[$uf['id']]) || ($uf['sigla'] ?? null) !== self::UF_CODES[$uf['id']]
                || substr((string) $code, 0, 2) !== (string) $uf['id']) {
                throw new \InvalidArgumentException('Registro territorial IBGE inválido.');
            }
            $states[$uf['sigla']] = true;
            $municipalities[] = ['id'=>$code, 'nome'=>$name, 'uf'=>$uf['sigla'], 'codigo_ibge'=>(string)$code];
        }
        if (count($states) !== count(self::UF_CODES)) throw new \InvalidArgumentException('Resposta nacional sem todas as UFs.');
        // Population and coordinates are not provided by this endpoint and remain null.
        $catalog = Catalog::validate(['fonte'=>self::SOURCE, 'atualizado_em'=>$date, 'municipios'=>$municipalities]);
        usort($catalog['municipios'], static fn(array $a, array $b): int => $a['id'] <=> $b['id']);
        return $catalog;
    }

    /** Refresh inside an existing private local directory; failures leave the prior cache unchanged. */
    public static function refresh(string $directory, callable $fetch, string $date): array
    {
        $path = str_starts_with($directory, DIRECTORY_SEPARATOR) ? $directory : getcwd() . DIRECTORY_SEPARATOR . $directory;
        $path = rtrim($path, DIRECTORY_SEPARATOR);
        // Refuse symlink ancestors and ambiguous paths, including '..'.
        if ($path === '' || realpath($path) !== $path || !is_dir($path)
            || !is_writable($path) || (fileperms($path) & 0077) !== 0) {
            throw new \InvalidArgumentException('Use diretório local privado existente (chmod 700), sem links simbólicos.');
        }
        $destination = $path . '/' . self::FILENAME;
        $lockPath = $path . '/.ibge-refresh.lock';
        self::checkRegular($lockPath);
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) throw new \RuntimeException('Não foi possível abrir bloqueio do cache.');
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) throw new \RuntimeException('Outra atualização está em andamento.');
            self::checkRegular($destination);
            $previous = null;
            if (is_file($destination)) {
                $previous = Catalog::validate(json_decode(CatalogFile::read($destination), true, 64, JSON_THROW_ON_ERROR));
                if ($previous['fonte'] !== self::SOURCE) throw new \RuntimeException('Arquivo existente não é cache IBGE; não será sobrescrito.');
            }
            $catalog = self::normalize($fetch(), $date);
            if ($previous !== null) {
                if ($date < $previous['atualizado_em']) {
                    throw new \RuntimeException('Data de recuperação anterior à do cache; preserve o arquivo existente.');
                }
                // A plausible national total alone does not detect partial snapshots
                // or unexpected code substitutions; keep previously observed IDs.
                $incoming = array_fill_keys(array_column($catalog['municipios'], 'id'), true);
                foreach ($previous['municipios'] as $municipality) {
                    if (!isset($incoming[$municipality['id']])) {
                        throw new \RuntimeException('Resposta IBGE sem código anterior; revise a mudança territorial antes de substituir o cache.');
                    }
                }
            }
            $encoded = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            if (strlen($encoded) > self::MAX_BYTES) throw new \RuntimeException('Cache convertido excede 5 MB.');
            $temporary = @tempnam($path, '.ibge-tmp-');
            if ($temporary === false || dirname($temporary) !== $path) throw new \RuntimeException('Não foi possível criar arquivo temporário local.');
            if (!chmod($temporary, 0600) || file_put_contents($temporary, $encoded) !== strlen($encoded)) {
                throw new \RuntimeException('Não foi possível gravar cache completo.');
            }
            if (!rename($temporary, $destination)) throw new \RuntimeException('Não foi possível substituir cache.');
            return ['arquivo'=>$destination, 'total'=>count($catalog['municipios']), 'fonte'=>self::SOURCE, 'atualizado_em'=>$date];
        } finally {
            if (is_string($temporary) && is_file($temporary)) unlink($temporary);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function checkRegular(string $path): void
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat !== false && (($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1)) {
            throw new \RuntimeException('Cache ou bloqueio não é arquivo regular exclusivo.');
        }
    }
}
