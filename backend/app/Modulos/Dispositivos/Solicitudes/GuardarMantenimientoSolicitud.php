<?php

namespace App\Modulos\Dispositivos\Solicitudes;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Tipo, ejecutor, fechas, descripción y resultado de un mantenimiento (RF-15).
 */
class GuardarMantenimientoSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('operar', $this->route('dispositivo'));
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'in:preventivo,correctivo'],
            'tipo_ejecutor' => ['required', 'in:interno,externo'],
            'proveedor' => ['nullable', 'required_if:tipo_ejecutor,externo', 'string', 'max:150'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'fecha_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio', 'before_or_equal:today'],
            'descripcion' => ['required', 'string', 'max:2000'],
            'resultado' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo.required' => 'Elija el tipo.',
            'tipo.in' => 'Tipo no válido.',
            'tipo_ejecutor.required' => 'Indique quién lo realiza.',
            'tipo_ejecutor.in' => 'Ejecutor no válido.',
            'proveedor.required_if' => 'Indique el proveedor externo.',
            'proveedor.max' => 'El proveedor admite hasta 150 caracteres.',
            'fecha_inicio.required' => 'Indique la fecha de inicio.',
            'fecha_inicio.date_format' => 'Ingrese una fecha válida.',
            'fecha_inicio.before_or_equal' => 'La fecha de inicio no puede ser futura.',
            'fecha_fin.date_format' => 'Ingrese una fecha válida.',
            'fecha_fin.after_or_equal' => 'La fecha de fin no puede ser anterior al inicio.',
            'fecha_fin.before_or_equal' => 'La fecha de fin no puede ser futura.',
            'descripcion.required' => 'Describa el mantenimiento.',
            'descripcion.max' => 'La descripción admite hasta 2000 caracteres.',
            'resultado.max' => 'El resultado admite hasta 2000 caracteres.',
        ];
    }
}
