<?php
/**
 * AIFEC — PrestaShop sync: una sola pasada de cada trabajo a la vez.
 *
 * El planificador puede volver a lanzar una tarea que todavía no ha terminado, y dos pasadas de existencias a la vez sumarían
 * el mismo cambio dos veces. El cerrojo caduca solo por si un proceso muere con él puesto.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;

final class Lock
{
    /** Segundos que aguanta un cerrojo que nadie ha soltado. */
    private const TTL = 900;

    /**
     * Hace el trabajo con el cerrojo puesto. Si ya lo tiene otro, no hace nada y devuelve null.
     */
    public static function run(App $app, string $name, callable $work): ?string
    {
        $now = $app->clock()->now();
        $free = gmdate('Y-m-d H:i:s', $now - 1);
        $app->db()->insertIgnore('prestashop_sync_locks', ['name' => $name, 'until_at' => $free]);
        $until = gmdate('Y-m-d H:i:s', $now + self::TTL);
        $taken = $app->db()->run('UPDATE {prestashop_sync_locks} SET until_at = ? WHERE name = ? AND until_at <= ?', [$until, $name, gmdate('Y-m-d H:i:s', $now)]);
        if ($taken !== 1) {
            return null;
        }
        try {
            return (string) $work();
        } finally {
            $app->db()->update('prestashop_sync_locks', ['until_at' => $free], ['name' => $name]);
        }
    }
}
