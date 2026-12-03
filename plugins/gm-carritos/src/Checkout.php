<?php
/**
 * AIFEC — GM abandoned carts: la casilla de la caja con la que el comprador pide que se le recuerde el carrito.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Checkout
{
    /**
     * Lo que se pinta en el hueco de la caja. Sale oculto: el guion lo coloca bajo el correo y lo enseña, así que sin
     * JavaScript no queda una casilla que no hace nada. No impide comprar ni marcada ni sin marcar.
     *
     * @param mixed $summary resumen del carrito
     */
    public static function slot(App $app, $summary): string
    {
        if (!Config::bool($app, 'enabled')) {
            return '';
        }
        $email = Config::bool($app, 'checkbox');
        $whatsapp = Whatsapp::enabled($app) && Config::bool($app, 'wa_consent');
        if (!$email && !$whatsapp) {
            return '';
        }
        $cartId = is_array($summary) ? (int) ($summary['id'] ?? 0) : 0;
        $core = $cartId > 0 ? $app->db()->find('carts', ['id' => $cartId]) : null;
        $address = $core !== null ? Carts::contact($app, $core)['email'] : '';

        return $app->view()->render('gm-carritos::front/consent', [
            'email_box' => $email,
            'email_checked' => $email && Permissions::latest($app, 'email', $address, $cartId) === true,
            'email_wording' => Content::consentWording($app),
            'whatsapp_box' => $whatsapp,
            'whatsapp_checked' => $whatsapp && Permissions::latest($app, 'whatsapp', $address, $cartId) === true,
            'whatsapp_wording' => Content::whatsappWording($app),
            'purpose' => Content::purposeNotice($app),
            'privacy' => Links::privacy($app, $app->lang()),
        ]);
    }
}
