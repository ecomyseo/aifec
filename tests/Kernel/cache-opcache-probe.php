<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 *
 * Lo lanza CacheCoherenceTest en un PHP aparte con OPcache y validate_timestamps apagado (como un PHP-FPM que no vuelve a
 * mirar el disco). «Otro proceso» se imita escribiendo los ficheros sin invalidar nada.
 */

declare(strict_types=1);

require __DIR__ . '/../../core/src/Kernel/Clock.php';
require __DIR__ . '/../../core/src/Kernel/Cache.php';

use Aifec\Kernel\Cache;
use Aifec\Kernel\Clock;

$dir = (string) $argv[1];
$clock = new Clock();

/** Lo que haría la consola: calcular los ficheros nuevos aparte y dejarlos en su sitio sin tocar la OPcache de aquí. */
function probeSwap(string $from, string $to): void
{
    $items = scandir($from);
    foreach (is_array($items) ? $items : [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        if (is_dir($from . '/' . $item)) {
            @mkdir($to . '/' . $item, 0775, true);
            probeSwap($from . '/' . $item, $to . '/' . $item);
        } else {
            file_put_contents($to . '/' . $item, file_get_contents($from . '/' . $item));
        }
    }
}

// Testigo: un fichero corriente reescrito se sigue viendo viejo; si no, la prueba no estaría probando nada.
$plain = $dir . '/plano.php';
file_put_contents($plain, "<?php\nreturn 'viejo';\n");
include $plain;
file_put_contents($plain, "<?php\nreturn 'nuevo';\n");
$sinSello = include $plain;

$live = $dir . '/viva';
$other = $dir . '/otra';
$cache = new Cache($live, $clock);
$cache->set('k', 'viejo');
$cache->flushTags(['x']);
$cache->set('k', 'viejo');
Cache::export($live . '/boot.php', ['v' => 1]);
(new Cache($live, $clock))->get('k');
Cache::import($live . '/boot.php');

$console = new Cache($other, $clock);
$console->set('k', 'nuevo');
Cache::export($other . '/boot.php', ['v' => 2]);
probeSwap($other . '/data', $live . '/data');
file_put_contents($live . '/boot.php', file_get_contents($other . '/boot.php'));
$entrada = (new Cache($live, $clock))->get('k');

$console = new Cache($other, $clock);
$console->flushTags(['y']);
file_put_contents($live . '/tags.php', file_get_contents($other . '/tags.php'));

echo json_encode([
    'opcache' => function_exists('opcache_get_status') && opcache_get_status(false) !== false,
    'sin_sello' => $sinSello,
    'entrada' => $entrada,
    'etiqueta' => (new Cache($live, $clock))->tagVersion('y'),
    'fichero' => Cache::import($live . '/boot.php'),
]), "\n";
