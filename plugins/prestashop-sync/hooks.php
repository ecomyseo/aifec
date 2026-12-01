<?php
/**
 * AIFEC — PrestaShop sync: apunta en la bandeja de salida lo que se paga y lo que se anula.
 *
 * Dentro de los avisos no se llama a ningún servidor: de eso se encarga la tarea programada.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Plugins\PrestashopSync\Orders;

return static function (App $app): void {
    $hooks = $app->hooks();

    $hooks->on('order.paid', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id'])) {
            (new Orders())->paid($app, $order);
        }
    });

    $hooks->on('order.cancelled', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id'])) {
            (new Orders())->cancelled($app, $order);
        }
    });

    // Un pedido cobrado no se anula, se devuelve: solo la devolución total viaja como anulación.
    $hooks->on('order.refunded', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id']) && (string) ($order['payment_status'] ?? '') === 'refunded') {
            (new Orders())->cancelled($app, $order);
        }
    });
};
