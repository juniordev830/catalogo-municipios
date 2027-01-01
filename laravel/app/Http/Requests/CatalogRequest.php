<?php
declare(strict_types=1);
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CatalogRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'uf' => ['sometimes', 'string', 'size:2'],
            'ufs' => ['sometimes', 'required', 'string', 'max:134'],
            'codigo_ibge' => ['sometimes', 'required', 'string', 'regex:/^\d{7}$/D'],
            'ibge' => ['sometimes', 'required', 'in:presente,ausente'],
            'populacao' => ['sometimes', 'required', 'in:presente,ausente'],
            'coordenadas' => ['sometimes', 'required', 'in:presentes,ausentes'],
            'cadastro' => ['sometimes', 'required', 'in:completo,incompleto'],
            'bbox' => ['sometimes', 'required', 'string', 'max:150'],
            'termo' => ['sometimes', 'string', 'max:200'],
            'min_pop' => ['sometimes', 'integer', 'min:0'],
            'max_pop' => ['sometimes', 'integer', 'min:0'],
            'sort' => ['sometimes', 'in:nome,uf,id,populacao,distancia'],
            'order' => ['sometimes', 'in:asc,desc'],
            'limit' => ['sometimes', 'integer', 'between:1,1000'],
            'offset' => ['sometimes', 'integer', 'between:0,1000000'],
            'latitude' => ['required_with:longitude,raio_km', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:latitude,raio_km', 'numeric', 'between:-180,180'],
            'raio_km' => ['required_with:latitude,longitude', 'numeric', 'gt:0', 'max:20000'],
        ];
    }

    /** Convert only validated HTTP values; keep the domain's strict numeric types. */
    public function filters(): array
    {
        $filters = $this->validated();
        foreach (['min_pop', 'max_pop', 'limit', 'offset'] as $key) {
            if (array_key_exists($key, $filters)) $filters[$key] = (int) $filters[$key];
        }
        foreach (['latitude', 'longitude', 'raio_km'] as $key) {
            if (array_key_exists($key, $filters)) $filters[$key] = (float) $filters[$key];
        }
        return $filters;
    }
}
