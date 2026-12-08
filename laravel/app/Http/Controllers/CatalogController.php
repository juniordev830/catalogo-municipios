<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Http\Requests\CatalogRequest;
use Municipios\Catalog;
use Municipios\PopulationTotalOverflow;

final class CatalogController
{
    public function __construct(private readonly ?string $catalogFile = null) {}

    private function catalog(): array
    {
        $file = $this->catalogFile ?? base_path('../examples/catalogo.json');
        return Catalog::validate(json_decode(file_get_contents($file), true, 64, JSON_THROW_ON_ERROR));
    }

    public function index(CatalogRequest $request)
    {
        try {
            return response()->json(Catalog::search($this->catalog(), $request->filters()));
        } catch (\InvalidArgumentException $error) {
            return response()->json(['erro' => $error->getMessage()], 422);
        }
    }

    public function export(CatalogRequest $request, string $format)
    {
        try {
            $result = Catalog::search($this->catalog(), $request->filters());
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
        try {
            return response()->json(Catalog::statistics($this->catalog()));
        } catch (PopulationTotalOverflow) {
            return response()->json(['erro' => 'Não foi possível calcular a população somada do catálogo.'], 500);
        }
    }
}
