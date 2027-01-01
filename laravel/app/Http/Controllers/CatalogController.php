<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Http\Requests\CatalogRequest;
use Municipios\Catalog;
use Municipios\CatalogFile;
use Municipios\PopulationTotalOverflow;

final class CatalogController
{
    public function __construct(private readonly ?string $catalogFile = null) {}

    private function catalog(): ?array
    {
        $file = $this->catalogFile ?? config('catalog.path');
        if (!is_string($file) || !str_starts_with($file, DIRECTORY_SEPARATOR)) return null;
        try {
            $data = json_decode(CatalogFile::read($file), true, 64, JSON_THROW_ON_ERROR);
            return is_array($data) ? Catalog::validate($data) : null;
        } catch (\RuntimeException | \InvalidArgumentException | \JsonException) {
            // O catálogo é dado do servidor, não entrada do filtro do cliente.
            return null;
        }
    }

    private function unavailable()
    {
        return response()->json(['erro' => 'Catálogo indisponível ou inválido.'], 500);
    }

    public function index(CatalogRequest $request)
    {
        $catalog = $this->catalog();
        if ($catalog === null) return $this->unavailable();
        try {
            return response()->json(Catalog::search($catalog, $request->filters()));
        } catch (\InvalidArgumentException $error) {
            return response()->json(['erro' => $error->getMessage()], 422);
        }
    }

    public function export(CatalogRequest $request, string $format)
    {
        $catalog = $this->catalog();
        if ($catalog === null) return $this->unavailable();
        try {
            $filters = $request->filters();
            // Like the CLI, page the points that can actually be exported.
            if ($format === 'geojson') $filters['coordenadas'] ??= 'presentes';
            $result = Catalog::search($catalog, $filters);
            if ($format === 'geojson') {
                return response()->json(Catalog::geojson($result))->header('Content-Type', 'application/geo+json');
            }
            return response(Catalog::csv($result), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="municipios.csv"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (\InvalidArgumentException $error) {
            return response()->json(['erro' => $error->getMessage()], 422);
        }
    }

    public function statistics()
    {
        $catalog = $this->catalog();
        if ($catalog === null) return $this->unavailable();
        try {
            return response()->json(Catalog::statistics($catalog));
        } catch (PopulationTotalOverflow) {
            return response()->json(['erro' => 'Não foi possível calcular a população somada do catálogo.'], 500);
        }
    }
}
