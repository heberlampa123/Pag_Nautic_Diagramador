<?php

namespace App\Modulos\TopologiaLogica\Servicios;

/**
 * Cálculos IPv6 sin base de datos: direcciones como 16 bytes.
 */
final class Ipv6
{
    /** Las redes locales IPv6 son /64. */
    public const PREFIJO_LAN = 64;

    public static function aBytes(?string $ip): ?string
    {
        return $ip !== null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? inet_pton($ip) : null;
    }

    /** Forma corta: «2001:0DB8:0::1» → «2001:db8::1». */
    public static function normalizar(string $ip): string
    {
        return inet_ntop(self::aBytes($ip));
    }

    /** La red de una dirección, en bytes. */
    public static function red(string $bytes, int $prefijo): string
    {
        $mascara = '';
        for ($i = 0; $i < 16; $i++) {
            $bits = max(0, min(8, $prefijo - 8 * $i));
            $mascara .= chr((0xFF << (8 - $bits)) & 0xFF);
        }

        return $bytes & $mascara;
    }

    public static function enRed(string $ip, string $red, int $prefijo): bool
    {
        $bytes = self::aBytes($ip);

        return $bytes !== null && self::red($bytes, $prefijo) === self::red(self::aBytes($red), $prefijo);
    }

    /** Global (2000::/3) o privada (fc00::/7): las que se asignan a un equipo. */
    public static function esAsignable(string $ip): bool
    {
        $primero = ord(self::aBytes($ip)[0]);

        return ($primero & 0xE0) === 0x20 || ($primero & 0xFE) === 0xFC;
    }

    /** Dirección automática (SLAAC, EUI-64): la red /64 y la MAC con FFFE al medio y el bit universal invertido. */
    public static function desdeMac(string $red, string $mac): string
    {
        $m = hex2bin(str_replace(':', '', $mac));

        return inet_ntop(substr(self::aBytes($red), 0, 8).chr(ord($m[0]) ^ 0x02).substr($m, 1, 2)."\xFF\xFE".substr($m, 3));
    }

    /** La del router en su red local: ::1. */
    public static function delRouter(string $red): string
    {
        return inet_ntop(substr(self::aBytes($red), 0, 15)."\x01");
    }
}
