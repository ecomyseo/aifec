<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Catalog;

use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Admin\CategoryAdmin;
use Aifec\Modules\Catalog\Admin\TaxonomySlugs;

/**
 * Cambios de mantenimiento del catálogo que piden otros procesos (por ejemplo una sincronización con la tienda de origen).
 * Las tablas del catálogo las escribe su módulo: quien necesite uno de estos cambios lo pide aquí. No toca precios,
 * existencias ni estados de los productos. La caché la vacía quien llama, una vez al acabar.
 */
final class Maintenance
{
    private const PRODUCT_TEXTS = ['summary', 'description', 'meta_title', 'meta_description'];
    private const CATEGORY_TEXTS = ['description', 'meta_title', 'meta_description'];

    /**
     * @param array<string,string|null> $texts
     */
    public static function productTexts(App $app, int $productId, string $lang, array $texts): void
    {
        $texts = array_intersect_key($texts, array_flip(self::PRODUCT_TEXTS));
        if ($texts !== []) {
            $app->db()->update('product_i18n', $texts, ['product_id' => $productId, 'lang' => $lang]);
        }
    }

    /**
     * El nombre y la dirección no se cambian: son los del menú.
     *
     * @param array<string,string|null> $texts
     */
    public static function categoryTexts(App $app, int $categoryId, string $lang, array $texts): void
    {
        $texts = array_intersect_key($texts, array_flip(self::CATEGORY_TEXTS));
        if ($texts !== []) {
            $app->db()->update('category_i18n', $texts, ['category_id' => $categoryId, 'lang' => $lang]);
        }
    }

    /**
     * Quita del árbol una categoría que solo hace de portada: sus hijas pasan a ser las principales, ella queda apagada y los
     * productos que además están en otra categoría dejan de estar en ella.
     *
     * @return int cuántas categorías han subido
     */
    public static function promoteChildren(App $app, int $root): int
    {
        $db = $app->db();
        $children = $db->column('SELECT id FROM {categories} WHERE parent_id = ?', [$root]);
        foreach ($children as $child) {
            $db->update('categories', ['parent_id' => null], ['id' => (int) $child]);
        }
        $db->update('categories', ['active' => 0, 'in_menu' => 0], ['id' => $root]);
        self::unassign($app, $root);
        if ($children !== []) {
            self::paths($app);
            TaxonomySlugs::rebuild($app, 'category');
            CategoryAdmin::recount($app);
        }

        return count($children);
    }

    /** Los productos que además están en la portada dejan de estarlo, y su categoría principal pasa a ser una de verdad. */
    private static function unassign(App $app, int $root): void
    {
        $db = $app->db();
        foreach ($db->select('SELECT product_id, is_main FROM {product_categories} WHERE category_id = ?', [$root]) as $row) {
            $product = (int) $row['product_id'];
            $other = $db->value(
                'SELECT pc.category_id FROM {product_categories} pc JOIN {categories} c ON c.id = pc.category_id WHERE pc.product_id = ? AND pc.category_id <> ?'
                . ' ORDER BY c.active DESC, c.depth DESC, pc.position, pc.category_id LIMIT 1',
                [$product, $root]
            );
            // El que solo está en la portada se queda: si no, no tendría ninguna.
            if (!$other) {
                continue;
            }
            $db->delete('product_categories', ['product_id' => $product, 'category_id' => $root]);
            if ((int) $row['is_main'] === 1) {
                $db->update('product_categories', ['is_main' => 1], ['product_id' => $product, 'category_id' => (int) $other]);
            }
        }
    }

    private static function paths(App $app): void
    {
        $db = $app->db();
        $rows = $db->select('SELECT id, parent_id, path, depth FROM {categories}');
        $parents = [];
        foreach ($rows as $row) {
            $parents[(int) $row['id']] = (int) ($row['parent_id'] ?? 0);
        }
        foreach ($rows as $row) {
            $chain = [];
            $current = (int) $row['id'];
            while (isset($parents[$current]) && !in_array($current, $chain, true)) {
                array_unshift($chain, $current);
                $current = $parents[$current];
            }
            $path = implode('/', $chain);
            $depth = count($chain) - 1;
            if ($path !== (string) $row['path'] || $depth !== (int) $row['depth']) {
                $db->update('categories', ['path' => $path, 'depth' => $depth], ['id' => (int) $row['id']]);
            }
        }
    }
}
