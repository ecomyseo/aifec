<?php
/**
 * AIFEC — GM abandoned carts: lo que escucha de la tienda: el pedido, la baja de una persona y la caja.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Gm\Carritos\Checkout;
use Gm\Carritos\Config;
use Gm\Carritos\Permissions;
use Gm\Carritos\Privacy;
use Gm\Carritos\Sequence;
use Gm\Carritos\Winback;

return static function (App $app): void {
    $hooks = $app->hooks();

    // Un pedido corta los recordatorios de ese carrito y de esa dirección.
    $hooks->on('order.placed', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id'])) {
            Sequence::markOrdered($app, $order);
        }
    });
    $hooks->on('order.paid', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id'])) {
            Sequence::markOrdered($app, $order);
            Winback::schedule($app, $order);
        }
    });
    $hooks->on('order.cancelled', static function ($order) use ($app): void {
        if (is_array($order) && isset($order['id'])) {
            Sequence::cancelled($app, $order);
        }
    });

    // Encender o apagar el plugin anula en el acto lo que quedara programado.
    $hooks->on('settings.saved', static function ($module) use ($app): void {
        if ($module === 'gm-carritos') {
            Config::gate($app);
        }
    });

    // La baja general de publicidad de la tienda corta también los recordatorios.
    $hooks->on('mail.optout', static function ($email) use ($app): void {
        Permissions::unsubscribe($app, (string) $email, '', 'mail');
    });

    // Los derechos de la persona: su copia de datos y su anonimización.
    $hooks->filter('customer.export', static function ($data, $customerId = 0) use ($app) {
        return is_array($data) ? Privacy::export($app, $data, (int) $customerId) : $data;
    });
    $hooks->on('customer.anonymised', static function ($customerId, $email = '') use ($app): void {
        Privacy::forget($app, (int) $customerId, (string) $email);
    });

    // La casilla de la caja con la que el comprador pide el recordatorio. No impide comprar.
    $hooks->slot('checkout.review.after', static function ($summary) use ($app): string {
        return Checkout::slot($app, $summary);
    });
};
