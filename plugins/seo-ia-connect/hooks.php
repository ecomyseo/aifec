<?php
/**
 * AIFEC — SEO IA Connect: apunta lo que cambia en el catálogo y en el contenido para reenviarlo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Plugins\SeoIaConnect\Catalog;
use Plugins\SeoIaConnect\Client;
use Plugins\SeoIaConnect\Sync;

return static function (App $app): void {
    $hooks = $app->hooks();

    $changed = static function ($resource = '', $id = null) use ($app): void {
        $id = (int) $id;
        $types = ['products' => 'producto', 'product' => 'producto', 'categories' => 'categoria', 'category' => 'categoria', 'brands' => 'marca', 'brand' => 'marca'];
        if (isset($types[(string) $resource])) {
            Sync::queue($app, $types[(string) $resource], $id);

            return;
        }
        // El texto alternativo de una imagen viaja con sus productos.
        if ((string) $resource === 'media' && $id > 0 && Client::connected($app)) {
            foreach ($app->db()->column('SELECT product_id FROM {product_media} WHERE media_id = ? LIMIT 50', [$id]) as $productId) {
                Sync::queue($app, 'producto', (int) $productId);
            }
        }
    };
    $hooks->on('admin.resource.saved', $changed);
    $hooks->on('admin.resource.deleted', $changed);

    $hooks->on('stock.changed', static function ($productId = 0) use ($app): void {
        Sync::queue($app, 'producto', (int) $productId);
    });

    $hooks->on('content.saved', static function ($type = '', $id = 0) use ($app): void {
        if ((string) $type === 'page') {
            Sync::queue($app, 'cms', (int) $id);
        } elseif ((string) $type === 'post' && (int) $id > 0) {
            Sync::queue($app, 'cms', (int) $id + Catalog::POST_OFFSET);
        }
    });
};
