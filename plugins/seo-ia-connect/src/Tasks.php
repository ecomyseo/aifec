<?php
/**
 * AIFEC — SEO IA Connect: la tarea de `php aifec cron`. Sin clave puesta no hace nada.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Tasks
{
    public static function work(App $app): ?string
    {
        if (!Client::connected($app)) {
            return null;
        }

        return Sync::work($app, 45) ? 'ok' : null;
    }
}
