<?php
/**
 * AIFEC — ejecuta en un PHP aparte, con OPcache, el guion de precarga que se le pasa y cuenta lo que ha quedado compilado.
 * La precarga de verdad (opcache.preload) no existe en Windows: esto ejecuta el mismo guion en la consola.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

$files = [];
require $argv[1];

$compiled = 0;
foreach ($files as $file) {
    if (opcache_is_script_cached($file)) {
        ++$compiled;
    }
}
echo "\n" . json_encode(['total' => count($files), 'compiled' => $compiled]);
