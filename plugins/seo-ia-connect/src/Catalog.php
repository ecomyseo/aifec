<?php
/**
 * AIFEC — SEO IA Connect: lo que se envía de cada producto, categoría, marca y página. Los textos se leen TAL CUAL están
 * guardados en cada idioma (sin rellenos), porque la plataforma calcula con ellos la huella que luego se comprueba al aplicar.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Catalog
{
    public const TYPES = ['producto', 'categoria', 'marca', 'cms'];

    /** Las entradas comparten el tipo «cms» con las páginas: sus identificadores van desplazados para no chocar. */
    public const POST_OFFSET = 1000000000;

    private const VISIBILITY = ['everywhere' => 'both', 'catalog' => 'catalog', 'search' => 'search', 'hidden' => 'none'];

    public static function count(App $app, string $type): int
    {
        $db = $app->db();
        switch ($type) {
            case 'producto':
                return (int) $db->value("SELECT COUNT(*) FROM {products} WHERE status <> 'archived'");
            case 'categoria':
                return (int) $db->value('SELECT COUNT(*) FROM {categories}');
            case 'marca':
                return (int) $db->value('SELECT COUNT(*) FROM {brands}');
            default:
                return (int) $db->value('SELECT COUNT(*) FROM {pages}') + (int) $db->value('SELECT COUNT(*) FROM {posts}');
        }
    }

    /** @return int[] los identificadores mayores que $after, en orden */
    public static function ids(App $app, string $type, int $after, int $limit): array
    {
        $db = $app->db();
        $limit = max(1, $limit);
        switch ($type) {
            case 'producto':
                $ids = $db->column("SELECT id FROM {products} WHERE id > ? AND status <> 'archived' ORDER BY id LIMIT " . $limit, [$after]);
                break;
            case 'categoria':
                $ids = $db->column('SELECT id FROM {categories} WHERE id > ? ORDER BY id LIMIT ' . $limit, [$after]);
                break;
            case 'marca':
                $ids = $db->column('SELECT id FROM {brands} WHERE id > ? ORDER BY id LIMIT ' . $limit, [$after]);
                break;
            default:
                $ids = [];
                if ($after < self::POST_OFFSET) {
                    $ids = $db->column('SELECT id FROM {pages} WHERE id > ? ORDER BY id LIMIT ' . $limit, [$after]);
                }
                if (count($ids) < $limit) {
                    foreach ($db->column('SELECT id FROM {posts} WHERE id > ? ORDER BY id LIMIT ' . ($limit - count($ids)), [max(0, $after - self::POST_OFFSET)]) as $id) {
                        $ids[] = (int) $id + self::POST_OFFSET;
                    }
                }
        }

        return array_map('intval', $ids);
    }

    /** @return array<string,mixed>|null null = ya no existe */
    public static function element(App $app, string $type, int $id): ?array
    {
        switch ($type) {
            case 'producto':
                return self::product($app, $id);
            case 'categoria':
                return self::category($app, $id);
            case 'marca':
                return self::brand($app, $id);
            case 'cms':
                return self::content($app, $id);
            default:
                return null;
        }
    }

    /** El último tramo de la dirección, sin extensión. */
    public static function segment(?string $path): string
    {
        if ($path === null || $path === '') {
            return '';
        }
        $parts = explode('/', trim($path, '/'));
        $last = (string) end($parts);
        $dot = strrpos($last, '.');

        return $dot !== false && $dot > 0 ? substr($last, 0, $dot) : $last;
    }

    private static function product(App $app, int $id): ?array
    {
        $db = $app->db();
        $row = $db->row('SELECT * FROM {products} WHERE id = ?', [$id]);
        if ($row === null || (string) $row['status'] === 'archived') {
            return null;
        }
        $default = $app->defaultLang();
        $texts = self::byLang($app, $db->select('SELECT * FROM {product_i18n} WHERE product_id = ?', [$id]));
        if ($texts === []) {
            return null;
        }
        $main = isset($texts[$default]) ? $texts[$default] : reset($texts);

        $category = $db->row('SELECT category_id FROM {product_categories} WHERE product_id = ? ORDER BY is_main DESC, position, category_id LIMIT 1', [$id]);
        $categoryId = $category !== null ? (int) $category['category_id'] : 0;
        $images = $db->select("SELECT m.id, m.alt FROM {product_media} pm JOIN {media} m ON m.id = pm.media_id WHERE pm.product_id = ? AND m.kind = 'image' ORDER BY pm.position, m.id", [$id]);
        if ($images === [] && (int) ($row['main_media_id'] ?? 0) > 0) {
            $images = $db->select("SELECT id, alt FROM {media} WHERE id = ? AND kind = 'image'", [(int) $row['main_media_id']]);
        }
        $legends = [];
        foreach ($images as $image) {
            $legends[(string) (int) $image['id']] = (string) ($image['alt'] ?? '');
        }
        $features = self::features($app, $id, $main);

        $stock = (int) ($row['stock'] ?? 0);
        $price = self::price($app, $row);
        if ((int) ($row['has_variants'] ?? 0) === 1) {
            $variants = $db->row('SELECT SUM(stock) AS stock, MIN(price) AS price FROM {variants} WHERE product_id = ? AND active = 1', [$id]);
            $stock = (int) ($variants['stock'] ?? 0);
            if ($price === 0) {
                $price = (int) ($variants['price'] ?? 0);
            }
        }

        $comun = [
            'precio' => round($price / 100, 2),
            'stock' => (int) ($row['manage_stock'] ?? 0) === 1 ? $stock : 1,
            'pedir_sin_stock' => (string) ($row['backorders'] ?? 'no') !== 'no',
            'imagenes' => count($images),
            'caracteristicas' => count($features),
            'caracteristicas_texto' => implode('; ', $features),
        ];
        $visibility = (string) ($row['visibility'] ?? '');
        if (isset(self::VISIBILITY[$visibility])) {
            $comun['visibilidad'] = self::VISIBILITY[$visibility];
        }
        if ((int) ($row['brand_id'] ?? 0) > 0) {
            $comun['marca'] = (string) $db->value('SELECT name FROM {brands} WHERE id = ?', [(int) $row['brand_id']]);
        }
        if ($categoryId > 0) {
            $comun['id_categoria'] = $categoryId;
            $comun['categoria'] = self::categoryName($app, $categoryId);
        }
        foreach (['referencia' => 'sku', 'ean13' => 'gtin', 'mpn' => 'mpn'] as $key => $column) {
            if ((string) ($row[$column] ?? '') !== '') {
                $comun[$key] = (string) $row[$column];
            }
        }
        if ((int) ($row['weight'] ?? 0) > 0) {
            $comun['peso'] = round((int) $row['weight'] / 1000, 3);
        }

        $languages = [];
        foreach ($texts as $lang => $text) {
            $tags = $db->column('SELECT t.name FROM {product_tags} pt JOIN {tags} t ON t.id = pt.tag_id WHERE pt.product_id = ? AND t.lang = ? ORDER BY t.name', [$id, $lang]);
            $languages[$lang] = [
                'name' => (string) ($text['name'] ?? ''),
                'meta_title' => (string) ($text['meta_title'] ?? ''),
                'meta_description' => (string) ($text['meta_description'] ?? ''),
                'description_short' => (string) ($text['summary'] ?? ''),
                'description' => (string) ($text['description'] ?? ''),
                'link_rewrite' => self::segment($app->slugs()->path('product', $id, $lang)),
                'tags' => implode(', ', array_map('strval', $tags)),
                'leyendas' => $legends,
                'url' => $app->url()->entityAbs('product', $id, $lang),
            ];
        }

        return ['tipo' => 'producto', 'id' => $id, 'activo' => (string) $row['status'] === 'published' ? 1 : 0, 'comun' => $comun, 'idiomas' => $languages];
    }

    /** @param array<string,mixed> $row */
    private static function price(App $app, array $row): int
    {
        $now = $app->clock()->sql();
        if (isset($row['sale_price']) && $row['sale_price'] !== null && $row['sale_price'] !== ''
            && (empty($row['sale_from']) || (string) $row['sale_from'] <= $now)
            && (empty($row['sale_to']) || (string) $row['sale_to'] >= $now)) {
            return (int) $row['sale_price'];
        }

        return (int) ($row['price'] ?? 0);
    }

    /**
     * @param array<string,mixed> $text fila del idioma principal
     *
     * @return string[] «Etiqueta: valor»
     */
    private static function features(App $app, int $id, array $text): array
    {
        $db = $app->db();
        $lang = $app->defaultLang();
        $list = [];
        $rows = $db->select(
            'SELECT a.name, v.label, pa.value_text, pa.value_number FROM {product_attributes} pa
             JOIN {attribute_i18n} a ON a.attribute_id = pa.attribute_id AND a.lang = ?
             LEFT JOIN {attribute_value_i18n} v ON v.value_id = pa.value_id AND v.lang = ?
             WHERE pa.product_id = ? AND (pa.lang = ? OR pa.lang = ? OR pa.lang IS NULL)',
            [$lang, $lang, $id, $lang, '']
        );
        foreach ($rows as $row) {
            $value = (string) ($row['label'] ?? '');
            if ($value === '') {
                $value = (string) ($row['value_text'] ?? '');
            }
            if ($value === '' && $row['value_number'] !== null) {
                $value = (string) (float) $row['value_number'];
            }
            if ($value !== '') {
                $list[] = $row['name'] . ': ' . $value;
            }
        }
        $facts = json_decode((string) ($text['facts'] ?? ''), true);
        foreach (is_array($facts) ? $facts : [] as $fact) {
            if (is_array($fact) && !empty($fact['label']) && isset($fact['value']) && is_scalar($fact['value'])) {
                $list[] = $fact['label'] . ': ' . $fact['value'];
            }
        }

        return array_values(array_unique($list));
    }

    private static function category(App $app, int $id): ?array
    {
        $db = $app->db();
        $row = $db->row('SELECT * FROM {categories} WHERE id = ?', [$id]);
        if ($row === null) {
            return null;
        }
        $texts = self::byLang($app, $db->select('SELECT * FROM {category_i18n} WHERE category_id = ?', [$id]));
        if ($texts === []) {
            return null;
        }
        $examples = $db->column(
            "SELECT i.name FROM {product_categories} pc JOIN {products} p ON p.id = pc.product_id AND p.status = 'published'
             JOIN {product_i18n} i ON i.product_id = p.id AND i.lang = ? WHERE pc.category_id = ? ORDER BY pc.position, p.id LIMIT 10",
            [$app->defaultLang(), $id]
        );
        $languages = [];
        foreach ($texts as $lang => $text) {
            $languages[$lang] = [
                'name' => (string) ($text['name'] ?? ''),
                'meta_title' => (string) ($text['meta_title'] ?? ''),
                'meta_description' => (string) ($text['meta_description'] ?? ''),
                'description' => (string) ($text['description'] ?? ''),
                'link_rewrite' => self::segment($app->slugs()->path('category', $id, $lang)),
                'productos_ejemplo' => array_map('strval', $examples),
                'url' => $app->url()->entityAbs('category', $id, $lang),
            ];
        }

        return ['tipo' => 'categoria', 'id' => $id, 'activo' => (int) ($row['active'] ?? 0) === 1 ? 1 : 0, 'comun' => [
            'productos' => (int) ($row['product_count'] ?? 0),
            'es_raiz' => 0,
            'id_padre' => (int) ($row['parent_id'] ?? 0),
        ], 'idiomas' => $languages];
    }

    private static function brand(App $app, int $id): ?array
    {
        $db = $app->db();
        $row = $db->row('SELECT * FROM {brands} WHERE id = ?', [$id]);
        if ($row === null) {
            return null;
        }
        $lang = $app->defaultLang();
        $examples = $db->column(
            "SELECT i.name FROM {products} p JOIN {product_i18n} i ON i.product_id = p.id AND i.lang = ?
             WHERE p.brand_id = ? AND p.status = 'published' ORDER BY p.id LIMIT 10",
            [$lang, $id]
        );

        // Las marcas de AIFEC no tienen idiomas ni metaetiquetas propias: no se inventan.
        return ['tipo' => 'marca', 'id' => $id, 'activo' => (int) ($row['active'] ?? 0) === 1 ? 1 : 0, 'comun' => [
            'productos' => (int) $db->value("SELECT COUNT(*) FROM {products} WHERE brand_id = ? AND status = 'published'", [$id]),
        ], 'idiomas' => [$lang => [
            'name' => (string) $row['name'],
            'description' => (string) ($row['description'] ?? ''),
            'link_rewrite' => self::segment($app->slugs()->path('brand', $id, $lang)),
            'productos_ejemplo' => array_map('strval', $examples),
            'url' => $app->url()->entityAbs('brand', $id, $lang),
        ]]];
    }

    private static function content(App $app, int $id): ?array
    {
        $isPost = $id >= self::POST_OFFSET;
        $real = $isPost ? $id - self::POST_OFFSET : $id;
        $db = $app->db();
        $row = $db->row($isPost ? 'SELECT * FROM {posts} WHERE id = ?' : 'SELECT * FROM {pages} WHERE id = ?', [$real]);
        if ($row === null) {
            return null;
        }
        $texts = self::byLang($app, $db->select($isPost ? 'SELECT * FROM {post_i18n} WHERE post_id = ?' : 'SELECT * FROM {page_i18n} WHERE page_id = ?', [$real]));
        $cms = $app->service('cms');
        $languages = [];
        $indexable = true;
        $images = 0;
        foreach ($texts as $lang => $text) {
            $view = $isPost ? $cms->post($real, $lang, true) : $cms->page($real, $lang, true);
            if ($view === null) {
                continue;
            }
            $html = (string) ($view['html'] ?? '');
            $indexable = $indexable && empty($view['seo']['noindex']);
            $images = max($images, (int) preg_match_all('/<img\b/i', $html));
            $languages[$lang] = [
                'name' => (string) ($text['title'] ?? ''),
                'meta_title' => (string) ($text['meta_title'] ?? ''),
                'meta_description' => (string) ($text['meta_description'] ?? ''),
                'content' => $html,
                'link_rewrite' => self::segment($app->slugs()->path($isPost ? 'post' : 'page', $real, $lang)),
                'url' => (string) ($view['url_abs'] ?? ''),
            ];
        }
        if ($languages === []) {
            return null;
        }

        return ['tipo' => 'cms', 'id' => $id, 'activo' => (string) ($row['status'] ?? '') === 'published' ? 1 : 0, 'comun' => [
            'indexar' => $indexable ? 1 : 0,
            'subtipo' => $isPost ? 'entrada' : 'pagina',
            'imagenes' => $images,
            // El contenido son bloques: la plataforma no debe reescribirlo como un texto suelto.
            'constructor' => 1,
        ], 'idiomas' => $languages];
    }

    private static function categoryName(App $app, int $id): string
    {
        return (string) $app->db()->value('SELECT name FROM {category_i18n} WHERE category_id = ? AND lang = ?', [$id, $app->defaultLang()]);
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     *
     * @return array<string,array<string,mixed>> idioma => fila, solo los idiomas encendidos
     */
    private static function byLang(App $app, array $rows): array
    {
        $found = [];
        foreach ($rows as $row) {
            $found[(string) $row['lang']] = $row;
        }
        $ordered = [];
        foreach ($app->languages() as $lang) {
            if (isset($found[$lang])) {
                $ordered[$lang] = $found[$lang];
            }
        }

        return $ordered;
    }

    /** Lo que la plataforma necesita saber de la tienda para sus comprobaciones. @return array<string,mixed> */
    public static function config(App $app): array
    {
        $settings = $app->settings();
        $modules = $app->modules();
        $origin = (string) $app->url()->trustedOrigin();

        return [
            'friendly_url' => true,
            'ssl_everywhere' => strpos($origin, 'https://') === 0,
            'canonical_redirect' => 2,
            'shop_enabled' => true,
            'sitemap' => $modules->isLoaded('seo'),
            'robots' => $modules->isLoaded('seo'),
            'llms' => $modules->isLoaded('semantic'),
            'smarty_cache' => true,
            'idioma_defecto' => $app->defaultLang(),
            'redirect_defecto' => '404',
            'url_producto_segura' => false,
            'url_categoria_segura' => false,
            'indexnow' => $settings->str('seo.indexnow_key') !== '',
            'nombre_tienda' => $settings->str('store.name', 'AIFEC'),
            'hreflang_tema' => true,
            'xdefault' => true,
            'jsonld_tema' => ['Product'],
            'jsonld_producto' => true,
            'robots_bloquea_todo' => $settings->bool('seo.noindex_site'),
            'robots_sitemap' => true,
            'gestor' => 'aifec',
        ];
    }
}
