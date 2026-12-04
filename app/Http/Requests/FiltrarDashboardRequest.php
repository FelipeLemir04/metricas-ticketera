<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Parámetros del dashboard: equipo, año (gráficos y tabla) y filtros de la tabla de tickets.
 *
 * Un parámetro inválido (por ejemplo, manipulado en la URL) lleva al dashboard sin filtros.
 */
class FiltrarDashboardRequest extends FormRequest
{
    /**
     * @var string
     */
    protected $redirectRoute = 'dashboard';

    /**
     * El acceso a cada equipo se resuelve en el controlador según el rol.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'equipo' => ['nullable', 'integer'],
            'anio' => ['nullable', 'integer', 'digits:4'],
            'nro' => ['nullable', 'integer', 'min:1'],
            'tecnico' => ['nullable', 'integer', 'min:1'],
            'estado' => ['nullable', 'integer', 'min:1'],
            // 0 = tickets sin departamento solicitante
            'solicitante' => ['nullable', 'integer', 'min:0'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function anio(): ?int
    {
        return $this->filled('anio') ? $this->integer('anio') : null;
    }

    /**
     * Filtros de la tabla de tickets que vienen en la URL.
     *
     * @return array{nro: ?string, tecnico: ?int, estado: ?int, solicitante: ?int, fecha: ?string}
     */
    public function filtrosTabla(): array
    {
        return [
            'nro' => $this->filled('nro') ? (string) $this->integer('nro') : null,
            'tecnico' => $this->filled('tecnico') ? $this->integer('tecnico') : null,
            'estado' => $this->filled('estado') ? $this->integer('estado') : null,
            'solicitante' => $this->filled('solicitante') ? $this->integer('solicitante') : null,
            'fecha' => $this->filled('fecha') ? $this->string('fecha')->toString() : null,
        ];
    }
}
