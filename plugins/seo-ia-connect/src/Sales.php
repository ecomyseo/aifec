<?php
/**
 * AIFEC — SEO IA Connect: las ventas. SOLO totales por producto y día de pedidos pagados de los últimos doce meses: ni
 * nombres, ni correos, ni direcciones, ni números de pedido.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Sales
{
    public const BATCH = 250;

    private const EVERY = 86400;

    /** Envía una tanda. true = queda otra por enviar. */
    public static function step(App $app): bool
    {
        $state = Config::arr($app, 'sales');
        if (empty($state['active'])) {
            if (!empty($state['finished']) && $app->clock()->now() - (int) $state['finished'] < self::EVERY) {
                return false;
            }
            $month = (new \DateTime('@' . $app->clock()->now()))->modify('first day of this month')->modify('-12 months');
            $state = ['active' => 1, 'offset' => 0, 'since' => $month->format('Y-m-01'), 'finished' => 0];
        }
        $rows = self::rows($app, (string) $state['since'], (int) $state['offset']);
        $last = count($rows) < self::BATCH;
        $result = Sync::call($app, 'ventas', ['desde' => $state['since'], 'ventas' => $rows, 'fin' => $last ? 1 : 0]);
        if (!$result['ok']) {
            Config::set($app, 'sales', $state);

            return false;
        }
        $state['offset'] = (int) $state['offset'] + count($rows);
        if ($last) {
            $state['active'] = 0;
            $state['finished'] = $app->clock()->now();
        }
        Config::set($app, 'sales', $state);

        return !$last;
    }

    /** @return array<int,array<string,mixed>> */
    public static function rows(App $app, string $since, int $offset): array
    {
        $rows = $app->db()->select(
            "SELECT i.product_id AS producto, SUBSTR(o.placed_at, 1, 10) AS fecha, o.currency AS moneda,
                    COUNT(DISTINCT o.id) AS pedidos, SUM(i.qty) AS unidades, SUM(i.refunded_qty) AS devoluciones,
                    SUM(i.line_total) AS bruto, SUM(i.refunded_total) AS devuelto
             FROM {order_items} i JOIN {orders} o ON o.id = i.order_id
             WHERE o.placed_at >= ? AND o.paid_at IS NOT NULL AND o.test = 0 AND o.status NOT IN ('cancelled', 'failed')
                   AND i.kind = 'product' AND i.product_id IS NOT NULL
             GROUP BY i.product_id, SUBSTR(o.placed_at, 1, 10), o.currency
             ORDER BY fecha DESC, producto, moneda LIMIT " . self::BATCH . ' OFFSET ' . max(0, $offset),
            [$since . ' 00:00:00']
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'producto' => (int) $row['producto'],
                'fecha' => (string) $row['fecha'],
                'moneda' => (string) $row['moneda'],
                'pedidos' => (int) $row['pedidos'],
                'unidades' => (int) $row['unidades'],
                'devoluciones' => (int) $row['devoluciones'],
                'bruto' => self::money((int) $row['bruto']),
                'devuelto' => self::money((int) $row['devuelto']),
                'neto' => self::money((int) $row['bruto'] - (int) $row['devuelto']),
            ];
        }

        return $out;
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
