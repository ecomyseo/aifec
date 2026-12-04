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
 * Primer nivel de la caché, en memoria, delante de los ficheros de Cache.
 *
 * El fichero sigue siendo la verdad: lo guardado aquí lleva el sello de escritura del fichero del que salió y solo se entrega
 * si se pide con ese mismo sello. La caducidad y las etiquetas las sigue comprobando Cache.
 */
interface CacheStore
{
    /**
     * @return array<string,mixed>|null la entrada guardada con ese sello
     */
    public function fetch(string $file, string $stamp): ?array;

    /**
     * @param array<string,mixed> $entry
     * @param int                 $ttl   segundos; 0 = sin caducidad
     */
    public function store(string $file, string $stamp, array $entry, int $ttl): void;

    public function remove(string $file): void;
}
