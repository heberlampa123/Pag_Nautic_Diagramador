<?php

namespace App\Modulos\Catalogo\Solicitudes;

use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GuardarConvencionSolicitud extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', ConvencionNombre::class);
    }

    public function rules(): array
    {
        return [
            'patron' => ['bail', 'required', 'string', 'max:150', $this->patronValido(...)],
        ];
    }

    public function messages(): array
    {
        return [
            'patron.required' => 'Ingrese la convención.',
            'patron.max' => 'La convención admite hasta 150 caracteres.',
        ];
    }

    private function patronValido(string $campo, string $patron, Closure $falla): void
    {
        preg_match_all('/\{([^{}]*)\}/', $patron, $encontradas);
        $permitidas = ConvencionNombre::variablesDe($this->route('objetivo'));
        $correlativos = 0;

        foreach ($encontradas[1] as $variable) {
            if (preg_match('/^n(:[1-6])?$/', $variable)) {
                $correlativos++;
            } elseif (str_starts_with($variable, 'n:')) {
                $falla('El número correlativo admite de 1 a 6 dígitos.');

                return;
            } elseif (! in_array($variable, $permitidas, true)) {
                $falla("La variable «{$variable}» no existe o no se aplica aquí.");

                return;
            }
        }

        if ($correlativos !== 1) {
            $falla('La convención lleva un número correlativo {n}, una sola vez.');
        } elseif (! preg_match('/^[A-Za-z0-9._\/-]*$/', preg_replace('/\{[^{}]*\}/', '', $patron))) {
            $falla('Fuera de las variables use solo letras sin tilde, números, guion, punto, barra o guion bajo.');
        }
    }
}
