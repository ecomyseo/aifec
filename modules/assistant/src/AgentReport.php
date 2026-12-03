<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Assistant;

use Aifec\Kernel\App;

/**
 * Las cifras del panel «Agent purchases»: hasta dónde llegan las compras de los programas (buscar, carrito, revisión, código,
 * pedido, pagado) y cuántos fallos hay por cada cien llamadas, por herramienta, programa, puerta y clave. Solo lee los apuntes
 * de AgentLog y, de los pedidos que esos apuntes nombran, si están pagados.
 */
final class AgentReport
{
    /** Periodos que se pueden pedir, en días. */
    public const PERIODS = [7, 30, 90];

    /**
     * @return array{days:int,calls:int,errors:int,rate:float,funnel:array<string,int>,tools:array<int,array<string,mixed>>,agents:array<int,array<string,mixed>>,doors:array<int,array<string,mixed>>,keys:array<int,array<string,mixed>>,first:array<string,int>,common:array<int,array<string,mixed>>}
     */
    public static function build(App $app, int $days = 30): array
    {
        $days = in_array($days, self::PERIODS, true) ? $days : 30;
        $since = $app->clock()->sql($app->clock()->now() - $days * 86400);
        $db = $app->db();
        $table = '{' . AgentLog::TABLE . '}';
        $count = static function (string $what, string $tool) use ($db, $table, $since): int {
            return (int) $db->value('SELECT ' . $what . ' FROM ' . $table . " WHERE created_at >= ? AND ok = 1 AND tool = ? AND flow <> ''", [$since, $tool]);
        };

        $numbers = $db->column('SELECT DISTINCT order_number FROM ' . $table . " WHERE created_at >= ? AND ok = 1 AND tool = 'checkout_place' AND order_number IS NOT NULL", [$since]);
        $paid = 0;
        if ($numbers !== [] && $app->has('orders')) {
            foreach (array_chunk($numbers, 200) as $chunk) {
                $params = [];
                $in = $db->in($chunk, $params);
                $paid += (int) $db->value('SELECT COUNT(*) FROM {orders} WHERE number IN (' . $in . ") AND payment_status IN ('paid', 'partially_refunded', 'refunded')", $params);
            }
        }

        $funnel = [
            'search' => (int) $db->value('SELECT COUNT(*) FROM ' . $table . " WHERE created_at >= ? AND ok = 1 AND tool = 'search_products'", [$since]),
            'cart' => $count('COUNT(DISTINCT flow)', 'cart_add'),
            'review' => $count('COUNT(DISTINCT flow)', 'checkout_review'),
            'code' => $count('COUNT(DISTINCT flow)', 'buyer_code'),
            'order' => count($numbers),
            'paid' => $paid,
        ];

        // «buyer_code» es una comprobación dentro de «checkout_place»: sale en su fila, pero no cuenta como otra llamada.
        $group = static function (string $column) use ($db, $table, $since): array {
            $where = $column === 'tool' ? '' : " AND tool <> 'buyer_code'";
            $out = [];
            foreach ($db->select('SELECT ' . $column . ' AS name, COUNT(*) AS calls, SUM(CASE WHEN ok = 1 THEN 0 ELSE 1 END) AS errors FROM ' . $table . ' WHERE created_at >= ?' . $where . ' GROUP BY ' . $column . ' ORDER BY calls DESC, name', [$since]) as $row) {
                $calls = (int) $row['calls'];
                $errors = (int) $row['errors'];
                $out[] = ['name' => (string) $row['name'], 'calls' => $calls, 'errors' => $errors, 'rate' => self::rate($errors, $calls)];
            }

            return $out;
        };

        // La primera herramienta que falla en cada recorrido: por dónde se tuercen las compras.
        $seen = [];
        $first = [];
        foreach ($db->select('SELECT flow, tool FROM ' . $table . " WHERE created_at >= ? AND ok = 0 AND flow <> '' ORDER BY id DESC LIMIT 5000", [$since]) as $row) {
            $seen[(string) $row['flow']] = (string) $row['tool'];
        }
        foreach ($seen as $tool) {
            $first[$tool] = ($first[$tool] ?? 0) + 1;
        }
        arsort($first);

        $doors = $group('door');
        $calls = array_sum(array_column($doors, 'calls'));
        $errors = array_sum(array_column($doors, 'errors'));

        return [
            'days' => $days,
            'calls' => (int) $calls,
            'errors' => (int) $errors,
            'rate' => self::rate((int) $errors, (int) $calls),
            'funnel' => $funnel,
            'tools' => $group('tool'),
            'agents' => $group('agent'),
            'doors' => $doors,
            'keys' => $group('keyed'),
            'first' => $first,
            'common' => $db->select('SELECT tool, error, COUNT(*) AS n FROM ' . $table . ' WHERE created_at >= ? AND ok = 0 GROUP BY tool, error ORDER BY n DESC, tool LIMIT 15', [$since]),
        ];
    }

    /** Fallos por cada cien llamadas, con un decimal. */
    public static function rate(int $errors, int $calls): float
    {
        return $calls > 0 ? round(100 * $errors / $calls, 1) : 0.0;
    }
}
