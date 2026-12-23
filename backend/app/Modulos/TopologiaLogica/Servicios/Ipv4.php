<?php

namespace App\Modulos\TopologiaLogica\Servicios;

/**
 * Cálculos IPv4 sin base de datos: direcciones como enteros de 32 bits.
 */
final class Ipv4
{
    public static function aEntero(?string $ip): ?int
    {
        if ($ip === null || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }

        return ip2long($ip);
    }

    public static function aTexto(int $numero): string
    {
        return long2ip($numero);
    }

    /**
     * «192.168.10.0/24» → red, prefijo, difusión y si la dirección dada era la de red.
     *
     * @return array{ip: int, red: int, prefijo: int, difusion: int, es_red: bool}|null
     */
    public static function cidr(?string $cidr): ?array
    {
        if ($cidr === null || ! preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', trim($cidr), $m)) {
            return null;
        }
        $ip = self::aEntero($m[1]);
        $prefijo = (int) $m[2];
        if ($ip === null || $prefijo > 32) {
            return null;
        }
        $mascara = $prefijo === 0 ? 0 : (0xFFFFFFFF << (32 - $prefijo)) & 0xFFFFFFFF;
        $red = $ip & $mascara;

        return ['ip' => $ip, 'red' => $red, 'prefijo' => $prefijo, 'difusion' => $red | (~$mascara & 0xFFFFFFFF), 'es_red' => $ip === $red];
    }

    /** Primera y última dirección asignables a equipos (en /31 y /32, todas). @return array{0: int, 1: int} */
    public static function asignables(array $cidr): array
    {
        return $cidr['prefijo'] >= 31 ? [$cidr['red'], $cidr['difusion']] : [$cidr['red'] + 1, $cidr['difusion'] - 1];
    }

    public static function cantidadAsignable(array $cidr): int
    {
        [$desde, $hasta] = self::asignables($cidr);

        return $hasta - $desde + 1;
    }

    public static function esAsignable(array $cidr, int $ip): bool
    {
        [$desde, $hasta] = self::asignables($cidr);

        return $ip >= $desde && $ip <= $hasta;
    }

    /** «255.255.255.0» para /24. */
    public static function mascara(int $prefijo): string
    {
        return self::aTexto($prefijo === 0 ? 0 : (0xFFFFFFFF << (32 - $prefijo)) & 0xFFFFFFFF);
    }
}
