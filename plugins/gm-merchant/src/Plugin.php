<?php
/**
 * AIFEC — GM Google Merchant Center: lo que comparten el panel, las tareas y la consola.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Kernel\App;
use Aifec\Modules\Semantic\Feeds;

final class Plugin
{
    public static function mapping(App $app): Mapping
    {
        return $app->service('gm.merchant');
    }

    /** Deja pedida la reconstrucción de los feeds; la hace la cola de tareas. */
    public static function rebuild(App $app): void
    {
        $app->service('jobs')->push('semantic.feeds', [], ['unique' => 'semantic.feeds']);
    }

    /** Cuándo se escribió el feed de Google (hora del servidor), o cero si aún no existe. */
    public static function feedTime(App $app): int
    {
        $file = Feeds::path($app, 'google');
        clearstatcache(true, $file);

        return is_file($file) ? (int) filemtime($file) : 0;
    }

    /** La asociación de las categorías nuevas y, si ha cambiado algo, el feed. */
    public static function associate(App $app, bool $again = false): string
    {
        $result = AutoMap::run($app, $again);
        if ($result['mapped'] + $result['excluded'] > 0) {
            self::rebuild($app);
        }
        $text = $result['mapped'] . ' categories linked, ' . $result['excluded'] . ' excluded, ' . $result['none'] . ' without a match' . ($result['ai'] ? '' : ' (AI off: by name only)');

        return $result['error'] !== '' ? $text . '. Stopped: ' . $result['error'] : $text;
    }
}
