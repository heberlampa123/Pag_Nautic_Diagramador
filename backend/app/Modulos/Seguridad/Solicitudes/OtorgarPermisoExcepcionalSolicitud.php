<?php

namespace App\Modulos\Seguridad\Solicitudes;

use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Otorgar un permiso excepcional: motivo, ámbito y fecha de fin a 30 días como máximo (RN-14).
 */
class OtorgarPermisoExcepcionalSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', PermisoExcepcional::class);
    }

    public function rules(): array
    {
        return [
            'usuario_id' => ['required', 'integer', 'exists:usuarios,id'],
            'permiso' => ['required', 'string', 'exists:permisos,codigo'],
            'ambito_tipo' => ['required', Rule::in(ServicioAmbitos::TIPOS)],
            'ambito_id' => [
                Rule::requiredIf(fn () => $this->ambito_tipo !== 'institucion'),
                Rule::prohibitedIf(fn () => $this->ambito_tipo === 'institucion'),
                'nullable', 'integer',
                function (string $campo, mixed $valor, Closure $fallar) {
                    if (in_array($this->ambito_tipo, ServicioAmbitos::TIPOS, true) && $this->ambito_tipo !== 'institucion'
                        && ! app(ServicioAmbitos::class)->existe($this->ambito_tipo, (int) $valor)) {
                        $fallar('El ámbito elegido no existe o está dado de baja.');
                    }
                },
            ],
            // 5 minutos de tolerancia para "desde ahora".
            'inicia_en' => ['required', 'date', 'after_or_equal:'.now()->subMinutes(5)->toIso8601String()],
            'finaliza_en' => [
                'required', 'date', 'after:inicia_en',
                function (string $campo, mixed $valor, Closure $fallar) {
                    $inicia = strtotime((string) $this->inicia_en) ? Carbon::parse($this->inicia_en) : null;
                    if ($inicia && Carbon::parse($valor)->gt($inicia->copy()->addDays(PermisoExcepcional::MAX_DIAS))) {
                        $fallar('El permiso puede durar como máximo '.PermisoExcepcional::MAX_DIAS.' días.');
                    }
                },
            ],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario_id.required' => 'Elija el usuario.',
            'usuario_id.exists' => 'El usuario no existe.',
            'permiso.required' => 'Elija el permiso.',
            'permiso.exists' => 'El permiso no existe.',
            'ambito_tipo.required' => 'Elija el tipo de ámbito.',
            'ambito_id.required' => 'Elija el ámbito.',
            'ambito_id.prohibited' => 'El ámbito institución no lleva un lugar específico.',
            'inicia_en.required' => 'Indique el inicio.',
            'inicia_en.after_or_equal' => 'El inicio no puede estar en el pasado.',
            'finaliza_en.required' => 'Indique la fecha de fin.',
            'finaliza_en.after' => 'El fin debe ser posterior al inicio.',
            'motivo.required' => 'Indique el motivo.',
            'motivo.min' => 'Describa el motivo con al menos 10 caracteres.',
        ];
    }
}
