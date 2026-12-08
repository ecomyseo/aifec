<?php
/**
 * AIFEC — GM Google Merchant Center: las categorías de la tienda que tienen productos, con su ruta de nombres.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Kernel\App;

final class Categories
{
    /**
     * Las que tienen productos publicados, ellas o sus subcategorías. «products» cuenta solo los suyos.
     *
     * @return array<int,array{id:int,path:string,name:string,products:int}> ordenadas por su ruta
     */
    public static function used(App $app, Mapping $mapping): array
    {
        $db = $app->db();
        $own = [];
        foreach ($db->select("SELECT pc.category_id, COUNT(*) AS n FROM {product_categories} pc INNER JOIN {products} p ON p.id = pc.product_id WHERE p.status = 'published' GROUP BY pc.category_id") as $row) {
            $own[(int) $row['category_id']] = (int) $row['n'];
        }
        $names = [];
        foreach ($db->select('SELECT category_id, name FROM {category_i18n} WHERE lang = ?', [$app->defaultLang()]) as $row) {
            $names[(int) $row['category_id']] = (string) $row['name'];
        }
        $out = [];
        foreach (array_keys($own) as $category) {
            foreach ($mapping->chain($category) as $id) {
                if (isset($out[$id])) {
                    continue;
                }
                $path = [];
                foreach (array_reverse($mapping->chain($id)) as $step) {
                    $path[] = $names[$step] ?? ('#' . $step);
                }
                $out[$id] = ['id' => $id, 'path' => implode(' > ', $path), 'name' => $names[$id] ?? '', 'products' => $own[$id] ?? 0];
            }
        }
        uasort($out, static function (array $a, array $b): int {
            return strcasecmp($a['path'], $b['path']);
        });

        return $out;
    }

    /** Unos nombres de producto de la categoría, para saber de qué es. @return string[] */
    public static function samples(App $app, int $category): array
    {
        $names = $app->db()->column(
            "SELECT i.name FROM {product_categories} pc INNER JOIN {products} p ON p.id = pc.product_id
             INNER JOIN {product_i18n} i ON i.product_id = p.id AND i.lang = ?
             WHERE pc.category_id = ? AND p.status = 'published' ORDER BY pc.is_main DESC, p.id DESC LIMIT 4",
            [$app->defaultLang(), $category]
        );

        return array_map('strval', $names);
    }
}
