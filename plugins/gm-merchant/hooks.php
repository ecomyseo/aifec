<?php
/**
 * AIFEC — GM Google Merchant Center: lo que escucha de la tienda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Gm\Merchant\FeedFilter;
use Gm\Merchant\Mapping;

return static function (App $app): void {
    $app->bind('gm.merchant', static function (App $app): Mapping {
        return new Mapping($app);
    });

    $app->hooks()->filter('feed.item', static function ($item, $product = [], $key = '') use ($app) {
        if ($key !== 'google' || !is_array($item) || $item === [] || !is_array($product)) {
            return $item;
        }

        return FeedFilter::apply($app->service('gm.merchant'), $item, $product);
    });
};
