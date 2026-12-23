<?php

namespace App\Modulos\Seguridad\Servicios;

/** Contraseña al azar para el primer acceso, fácil de dictar y copiar a mano: «kmp7-xw4d-9hrt» (RN-20). */
final class PasswordTemporal
{
    /** Sin los que se confunden: 0 y o, 1, i y l. */
    private const LETRAS = 'abcdefghjkmnpqrstuvwxyz';

    private const NUMEROS = '23456789';

    public static function generar(): string
    {
        $grupo = function (): string {
            $al = fn (string $de) => $de[random_int(0, strlen($de) - 1)];
            $signos = [$al(self::LETRAS), $al(self::NUMEROS), $al(self::LETRAS.self::NUMEROS), $al(self::LETRAS.self::NUMEROS)];
            for ($i = 3; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$signos[$i], $signos[$j]] = [$signos[$j], $signos[$i]];
            }

            return implode($signos);
        };

        return "{$grupo()}-{$grupo()}-{$grupo()}";
    }
}
