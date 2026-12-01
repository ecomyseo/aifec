<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Orders\Front;

use Aifec\Geo\Spain;
use Aifec\Kernel\App;
use Aifec\Modules\Orders\CartView;

/**
 * Lo que necesita la plantilla orders::front/cart además del carrito: líneas ya formateadas, desglose, la estimación del
 * envío y si el botón de finalizar la compra se puede pulsar.
 */
final class CartPage
{
    /**
     * @param array<string,mixed> $cart Cart::summary()
     *
     * @return array<string,mixed>
     */
    public static function data(App $app, array $cart): array
    {
        $lines = [];
        foreach ($cart['lines'] as $line) {
            $lines[] = CartView::line($app, $line, $cart);
        }
        $destination = is_array($cart['destination']) ? $cart['destination'] : [];
        $country = isset($destination['country']) ? (string) $destination['country'] : '';
        $province = self::province($destination);
        $known = self::destinationKnown($destination);

        // Sin saber la provincia no se puede decir que no se llega: se pide, y la caja la exige con la dirección.
        $problems = $cart['problems'];
        if (!$known && $country === 'ES') {
            $problems = array_values(array_diff($problems, [t('We cannot deliver to this destination')]));
        }
        $shipping=$app->has('shipping') ? $app->service('shipping') : null;
        $estimate = !empty($cart['needs_shipping']) && $shipping !== null && $shipping->estimateInCart();

        $options = [];
        if ($estimate && $known) {
            $currency = (string) $cart['currency'];
            foreach ($cart['shipping_options'] as $option) {
                $price = TotalsView::optionPrice($app, $cart, $option);
                $options[] = [
                    'name' => (string) $option['name'],
                    'delay' => isset($option['delay']) ? (string) $option['delay'] : '',
                    'price' => $price['free'] ? t('Free') : $app->i18n()->money($price['cents'], $currency),
                    'selected' => (int) $option['carrier_id'] === (int) $cart['carrier_id'],
                ];
            }
        }

        return [
            'lines' => $lines,
            'view' => TotalsView::forCartPage($app, $cart),
            'estimate' => $estimate,
            'estimated' => $estimate && $known,
            'countries' => $estimate ? Destinations::countries($app, true) : [],
            'destination' => $destination,
            'provinces' => $estimate && $country === 'ES' ? Destinations::provinces() : [],
            'province' => $province,
            'no_delivery' => $province !== ''
                ? t('We cannot deliver to {place}.', ['place' => Destinations::provinces()[$province]])
                : t('We cannot deliver to this destination'),
            'options' => $options,
            'problems' => $problems,
            'blocked' => $problems !== [] || (int) $cart['count'] < 1,
            'coupons_enabled' => $app->has('coupons'),
            'checkout_url' => route('checkout'),
            'shop_url' => url('/'),
        ];
    }

    /**
     * ¿Se sabe ya a dónde va el paquete? En España hace falta la provincia; en los demás países basta el país.
     *
     * @param array<string,mixed> $destination
     */
    public static function destinationKnown(array $destination): bool
    {
        $country = isset($destination['country']) ? (string) $destination['country'] : '';

        return $country === 'ES' ? self::province($destination) !== '' : $country !== '';
    }

    /**
     * La provincia española del destino (prefijo postal): la del código postal si se reconoce y, si no, la elegida.
     *
     * @param array<string,mixed> $destination
     */
    private static function province(array $destination): string
    {
        if (!isset($destination['country']) || (string) $destination['country'] !== 'ES') {
            return '';
        }
        $region = Destinations::provinceOf(isset($destination['postcode']) ? trim((string) $destination['postcode']) : '');
        if ($region === '') {
            $region = isset($destination['region']) ? (string) $destination['region'] : '';
        }

        return isset(Destinations::provinces()[$region]) ? $region : '';
    }
}
