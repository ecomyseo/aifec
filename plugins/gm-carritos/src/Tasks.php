<?php
/**
 * AIFEC — GM abandoned carts: lo que hacen las tareas programadas. Ninguna recorre pedidos ni clientes: la de anotar solo
 * mira los carritos movidos en las últimas 24 horas y nunca los de antes de encender el plugin.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Tasks
{
    public static function scan(App $app): ?string
    {
        if (!Config::gate($app)) {
            return null;
        }
        $noted = Carts::scan($app);
        $scheduled = Sequence::scheduleAll($app);

        return $noted + $scheduled === 0 ? null : 'Carts noted: ' . $noted . ', reminders scheduled: ' . $scheduled;
    }

    public static function dispatch(App $app): ?string
    {
        return self::summary(Sequence::dispatch($app));
    }

    public static function winback(App $app): ?string
    {
        return self::summary(Winback::process($app));
    }

    public static function cleanup(App $app): ?string
    {
        // También con el plugin apagado: lo guardado se sigue borrando a su tiempo.
        Config::gate($app);

        return self::summary(Sequence::cleanup($app));
    }

    /** @param array<string,int> $counts */
    private static function summary(array $counts): ?string
    {
        $parts = [];
        foreach ($counts as $name => $count) {
            if ($count > 0) {
                $parts[] = $name . ': ' . $count;
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
