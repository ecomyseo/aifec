<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Kernel;

/**
 * La memoria compartida de APCu (una por servicio de PHP-FPM; la consola no la comparte).
 *
 * La clave es la ruta entera del fichero, así que dos sitios o dos instalaciones en el mismo PHP-FPM no se pisan. No hace
 * falta avisarle de nada: lo que otro proceso escriba, borre o vacíe cambia el sello del fichero y la copia deja de valer.
 */
final class ApcuStore implements CacheStore
{
    private const PREFIX = 'aifec:';

    /** ¿Hay APCu en este proceso y está encendido? (en la consola solo con apc.enable_cli) */
    public static function available(): bool
    {
        return function_exists('apcu_enabled') && apcu_enabled();
    }

    public function fetch(string $file, string $stamp): ?array
    {
        $hit = apcu_fetch(self::PREFIX . $file, $found);
        if (!$found || !is_array($hit) || !isset($hit[0], $hit[1]) || $hit[0] !== $stamp || !is_array($hit[1])) {
            return null;
        }

        return $hit[1];
    }

    public function store(string $file, string $stamp, array $entry, int $ttl): void
    {
        // Con la memoria llena devuelve false: se sigue sirviendo del fichero.
        @apcu_store(self::PREFIX . $file, [$stamp, $entry], $ttl);
    }

    public function remove(string $file): void
    {
        apcu_delete(self::PREFIX . $file);
    }
}
