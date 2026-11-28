<?php
use App\Http\Controllers\CatalogController;
use Illuminate\Support\Facades\Route;

Route::get('/municipios', [CatalogController::class, 'index']);
Route::get('/municipios/estatisticas', [CatalogController::class, 'statistics']);
Route::get('/municipios/exportar/{format}', [CatalogController::class, 'export'])->whereIn('format', ['csv', 'geojson']);
