<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Http;

/**
 * A dónde puede salir una petición cuya dirección la ha escrito un tercero: solo a la internet pública. Ni la propia máquina, ni
 * la red local, ni los metadatos del alojamiento. Un nombre concreto de la red propia se autoriza en la configuración de la
 * tienda («http.private_hosts»).
 */
final class PublicDestination
{
    /** Rangos IPv4 que no son internet pública: [red, bits de la máscara]. */
    private const IPV4 = [
        ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16], ['172.16.0.0', 12],
        ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.88.99.0', 24], ['192.168.0.0', 16], ['198.18.0.0', 15],
        ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
    ];

    /** El nombre tal como se compara: en minúsculas, sin corchetes y sin el punto final. */
    public static function normalize(string $host): string
    {
        return rtrim(trim(strtolower(trim($host)), '[]'), '.');
    }

    /**
     * ¿Se ve ya, sin preguntar al DNS, que ese nombre o esa IP no es un destino público?
     *
     * @param array<int,string> $allowed nombres de la red propia que la tienda autoriza
     */
    public static function forbiddenHost(string $host, array $allowed = []): bool
    {
        $host = self::normalize($host);
        if ($host === '') {
            return true;
        }
        if (in_array($host, array_map([self::class, 'normalize'], $allowed), true)) {
            return false;
        }
        if (strpos($host, ':') !== false || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return !self::isPublicIp($host);
        }
        if (preg_match('/^[\p{L}\p{M}\p{N}_-]+(\.[\p{L}\p{M}\p{N}_-]+)*$/u', $host) !== 1) {
            return true;
        }
        // Un nombre que acaba en número es otra forma de escribir una IP («127.1», «2130706433», «0x7f000001»).
        $labels = explode('.', $host);
        if (preg_match('/^(0x[0-9a-f]*|[0-9]+)$/', (string) end($labels)) === 1) {
            return true;
        }

        return $host === 'localhost' || preg_match('/\.(localhost|local|internal)$/', $host) === 1;
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 4) {
            foreach (self::IPV4 as [$network, $bits]) {
                $base = (string) inet_pton($network);
                $bytes = intdiv($bits, 8);
                $rest = $bits % 8;
                if (substr($bin, 0, $bytes) !== substr($base, 0, $bytes)) {
                    continue;
                }
                if ($rest === 0 || (ord($bin[$bytes]) >> (8 - $rest)) === (ord($base[$bytes]) >> (8 - $rest))) {
                    return false;
                }
            }

            return true;
        }
        $hex = bin2hex($bin);
        // NAT64: lleva dentro una IPv4 y vale lo que valga ella.
        if (strpos($hex, '0064ff9b0000000000000000') === 0) {
            return self::isPublicIp((string) inet_ntop(substr($bin, 12)));
        }
        // Solo el espacio global (2000::/3), sin Teredo, documentación ni 6to4.
        if ((ord($bin[0]) & 0xE0) !== 0x20) {
            return false;
        }

        return strpos($hex, '20010000') !== 0 && strpos($hex, '20010db8') !== 0 && strpos($hex, '2002') !== 0;
    }

    /**
     * Las direcciones de un nombre según el resolvedor del sistema.
     *
     * @return array<int,string>
     */
    public static function resolve(string $host): array
    {
        $ips = gethostbynamel($host);
        $ips = is_array($ips) ? $ips : [];
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_AAAA);
            foreach (is_array($records) ? $records : [] as $record) {
                if (isset($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
