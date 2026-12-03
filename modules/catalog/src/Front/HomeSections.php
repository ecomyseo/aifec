<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Catalog\Front;

use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Catalog;

/**
 * Lo que el catálogo aporta a la portada, por el filtro «home.sections»: Destacados (orden 20), Categorías (30), Novedades (40) y
 * Ofertas (50). La portada entera va a la caché de página y se renueva con la etiqueta «catalog».
 *
 * El comerciante puede cambiar de cada sección (Diseño → Portada → Modificar; ajuste «home.config») el título por idioma, cuántos
 * se ven, cuáles salen (elegidos a mano) y en qué orden. Sin cambios, cada sección se comporta como siempre. Una sección sin nada
 * que enseñar se entrega con el HTML vacío: la tienda no la pinta, y el panel la sigue listando para poder modificarla.
 */
final class HomeSections
{
    /** Productos por sección, si no se pide otra cosa. */
    public const ITEMS = 8;

    /** Categorías de primer nivel que se enseñan, si no se pide otra cosa. */
    public const CATEGORIES = 12;

    /** Como mucho se enseñan, o se eligen a mano, estos por sección. */
    public const MAX = 48;

    /** El ajuste con lo que el comerciante cambió: [identificador => ['title', 'limit', 'sort', 'pick']]. */
    public const SETTING = 'home.config';

    /** Las secciones del catálogo (sin el prefijo «catalog.»). */
    public const SECTIONS = ['featured', 'categories', 'new', 'sale'];

    /**
     * El filtro «home.sections».
     *
     * @param mixed $sections lo que ya hay: [['id', 'order', 'html']]
     * @param mixed $app
     *
     * @return array<int,array<string,mixed>>
     */
    public static function add($sections, $app): array
    {
        $sections = is_array($sections) ? array_values($sections) : [];
        if (!($app instanceof App) || !$app->has('catalog')) {
            return $sections;
        }
        /** @var Catalog $catalog */
        $catalog = $app->service('catalog');

        $config = self::config($app, 'categories');
        // El mosaico, de la caché del sitio (etiqueta «catalog»): se pide en cada portada y casi nunca cambia.
        $categories = $app->cache()->remember('home:categories:' . $app->lang() . self::stamp($config), 600, static function () use ($app, $catalog, $config): array {
            return self::categories($app, $catalog, $config);
        }, ['catalog']);
        $categories = is_array($categories) ? $categories : [];
        $sections[] = self::section($app, 'categories', 30, $config, $categories === [] ? null : static function (string $title, bool $custom) use ($app, $categories): string {
            return $app->view()->render('catalog::front/home/categories', ['title' => $title, 'custom' => $custom, 'categories' => $categories]);
        });

        $products = [
            'featured' => ['order' => 20, 'query' => ['featured' => true]],
            'new' => ['order' => 40, 'query' => ['sort' => 'newest']],
            'sale' => ['order' => 50, 'query' => ['on_sale' => true]],
        ];
        foreach ($products as $name => $section) {
            $config = self::config($app, $name);
            // Qué productos van en cada sección, de la caché del sitio (etiqueta «catalog»): se piden sin facetas, que la
            // portada no enseña. Las tarjetas salen de la caché de tarjetas.
            $query = $section['query'];
            $ids = $app->cache()->remember('home:section:catalog.' . $name . ':' . $app->lang() . self::stamp($config), 600, static function () use ($catalog, $query, $config): array {
                return self::productIds($catalog, $query, $config);
            }, ['catalog']);
            $cards = is_array($ids) && $ids !== [] ? $catalog->cards(array_map('intval', $ids)) : [];
            $items = [];
            foreach (is_array($ids) ? $ids : [] as $id) {
                if (isset($cards[(int) $id])) {
                    $items[] = $cards[(int) $id];
                }
            }
            $sections[] = self::section($app, $name, $section['order'], $config, $items === [] ? null : static function (string $title, bool $custom) use ($app, $name, $items): string {
                return $app->view()->render('catalog::front/home/products', ['id' => 'catalog.' . $name, 'title' => $title, 'custom' => $custom, 'items' => $items]);
            });
        }

        return $sections;
    }

    /** El título de serie de una sección, en el idioma de la petición. */
    public static function title(string $section): string
    {
        if ($section === 'categories') {
            return t('Shop by category');
        }
        if ($section === 'new') {
            return t('New arrivals');
        }
        if ($section === 'sale') {
            return t('On sale');
        }

        return t('Featured products');
    }

    /**
     * Los órdenes que se pueden elegir para una sección: valor => texto en inglés (se traduce al pintarlo).
     *
     * @return array<string,string>
     */
    public static function sorts(string $section): array
    {
        $sorts = [
            'newest' => 'Newest first',
            'oldest' => 'Oldest first',
            'id_desc' => 'ID: highest first',
            'id_asc' => 'ID: lowest first',
            'name' => 'Name: A to Z',
            'name_desc' => 'Name: Z to A',
        ];
        if ($section !== 'categories') {
            $sorts += ['price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'best' => 'Best sellers'];
        }

        return $sorts;
    }

    /**
     * Lo que el comerciante cambió en una sección, limpio. Sin cambios: sin título, 0 de límite, sin orden y sin elegidos.
     *
     * @return array{title:array<string,string>,limit:int,sort:string,pick:int[]}
     */
    public static function config(App $app, string $section): array
    {
        $all = $app->settings()->arr(self::SETTING);
        $raw = isset($all['catalog.' . $section]) && is_array($all['catalog.' . $section]) ? $all['catalog.' . $section] : [];
        $titles = [];
        foreach (isset($raw['title']) && is_array($raw['title']) ? $raw['title'] : [] as $lang => $title) {
            if (is_string($title) && trim($title) !== '') {
                $titles[(string) $lang] = trim($title);
            }
        }
        $sort = isset($raw['sort']) && is_string($raw['sort']) && isset(self::sorts($section)[$raw['sort']]) ? $raw['sort'] : '';
        $pick = isset($raw['pick']) && is_array($raw['pick']) ? $raw['pick'] : [];
        $pick = array_values(array_unique(array_filter(array_map('intval', $pick), static function (int $id): bool {
            return $id > 0;
        })));

        return [
            'title' => $titles,
            'limit' => max(0, min(self::MAX, isset($raw['limit']) ? (int) $raw['limit'] : 0)),
            'sort' => $sort,
            'pick' => array_slice($pick, 0, self::MAX),
        ];
    }

    /**
     * La entrada del filtro. El «title» solo se da si es del comerciante o si no hay nada pintado: en lo demás, el panel nombra la
     * sección con el encabezado que pone el tema.
     *
     * @param array{title:array<string,string>,limit:int,sort:string,pick:int[]} $config
     * @param (callable(string,bool):string)|null                               $render null = no hay nada que enseñar
     *
     * @return array<string,mixed>
     */
    private static function section(App $app, string $name, int $order, array $config, ?callable $render): array
    {
        $custom = isset($config['title'][$app->lang()]) ? $config['title'][$app->lang()] : '';
        $title = $custom !== '' ? $custom : self::title($name);
        $entry = [
            'id' => 'catalog.' . $name,
            'order' => $order,
            'html' => $render !== null ? $render($title, $custom !== '') : '',
            'edit' => $app->url()->plain('/admin/catalog/home/' . $name),
        ];
        if ($custom !== '' || $render === null) {
            $entry['title'] = $title;
        }

        return $entry;
    }

    /**
     * Parte de la clave de caché que cambia con lo que el comerciante cambió.
     *
     * @param array<string,mixed> $config
     */
    private static function stamp(array $config): string
    {
        return $config['limit'] === 0 && $config['sort'] === '' && $config['pick'] === [] ? '' : ':' . substr(md5((string) json_encode($config)), 0, 10);
    }

    /**
     * Los productos de una sección. Con elegidos a mano salen esos (los que se pueden ver), en su orden si no se pide otro.
     *
     * @param array<string,mixed>                                               $query  la de la sección
     * @param array{title:array<string,string>,limit:int,sort:string,pick:int[]} $config
     *
     * @return int[]
     */
    private static function productIds(Catalog $catalog, array $query, array $config): array
    {
        $pick = $config['pick'];
        $limit = $config['limit'] > 0 ? $config['limit'] : ($pick !== [] ? count($pick) : self::ITEMS);
        if ($pick !== []) {
            $query = ['ids' => $pick];
        }
        if ($config['sort'] !== '') {
            $query['sort'] = $config['sort'];
        }
        $query['per_page'] = $pick !== [] ? self::MAX : $limit;
        $query['facets'] = false;
        $result = $catalog->listing($query);
        $out = [];
        foreach (is_array($result['items']) ? $result['items'] : [] as $card) {
            if (is_array($card) && isset($card['id'])) {
                $out[] = (int) $card['id'];
            }
        }
        if ($pick !== [] && $config['sort'] === '') {
            $out = array_values(array_intersect($pick, $out));
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * Las categorías de primer nivel (o las hijas, si la tienda tiene UNA sola principal), o las elegidas a mano, con imagen: la
     * suya o, si no tiene, la del primer producto de ella que se puede comprar (P100: el mosaico no se queda vacío por falta de
     * fotos de categoría). Una categoría sin ninguna de las dos no sale.
     *
     * @param array{title:array<string,string>,limit:int,sort:string,pick:int[]} $config
     *
     * @return array<int,array<string,mixed>>
     */
    private static function categories(App $app, Catalog $catalog, array $config): array
    {
        $tree = $catalog->tree();
        if ($config['pick'] !== []) {
            $nodes = self::picked($tree, $config['pick']);
        } else {
            $nodes = $tree;
            if (count($nodes) === 1 && isset($nodes[0]['children']) && is_array($nodes[0]['children']) && $nodes[0]['children'] !== []) {
                $nodes = $nodes[0]['children'];
            }
            $nodes = array_values(array_filter($nodes, 'is_array'));
        }
        if ($config['sort'] !== '') {
            $nodes = self::sortCategories($app, $nodes, $config['sort']);
        }
        // Sin pedir nada, como siempre: las 12 primeras, y de ellas las que tienen foto. Con un número o elegidas a mano, el número
        // cuenta las que salen.
        $asked = $config['limit'] > 0 || $config['pick'] !== [];
        $limit = $config['limit'] > 0 ? $config['limit'] : ($config['pick'] !== [] ? count($config['pick']) : self::CATEGORIES);
        $nodes = array_slice($nodes, 0, $asked ? self::MAX : self::CATEGORIES);
        $chosen = [];
        $missing = [];
        $loaded = $catalog->categoriesById(array_map(static function (array $node): int {
            return (int) $node['id'];
        }, $nodes));
        foreach ($nodes as $root) {
            $category = isset($loaded[(int) $root['id']]) ? $loaded[(int) $root['id']] : null;
            if ($category === null) {
                continue;
            }
            $chosen[(int) $root['id']] = $category;
            if (!is_array($category['image']) || empty($category['image']['url'])) {
                $missing[(int) $root['id']] = $root;
            }
        }
        $photos = $missing !== [] ? self::productImages($app, $catalog, $missing) : [];
        $out = [];
        foreach ($chosen as $id => $category) {
            $image = is_array($category['image']) && !empty($category['image']['url']) ? $category['image'] : (isset($photos[$id]) ? $photos[$id] : null);
            if ($image !== null) {
                $out[] = ['name' => (string) $category['name'], 'url' => (string) $category['url'], 'image' => $image];
            }
        }

        return array_slice($out, 0, $limit);
    }

    /**
     * Los nodos del árbol (de cualquier nivel) de las categorías elegidas, en el orden en que se eligieron.
     *
     * @param array<int,array<string,mixed>> $tree
     * @param int[]                          $ids
     *
     * @return array<int,array<string,mixed>>
     */
    private static function picked(array $tree, array $ids): array
    {
        $found = [];
        $walk = static function (array $list) use (&$walk, &$found): void {
            foreach ($list as $node) {
                if (is_array($node) && isset($node['id'])) {
                    $found[(int) $node['id']] = $node;
                    $walk(isset($node['children']) && is_array($node['children']) ? $node['children'] : []);
                }
            }
        };
        $walk($tree);
        $out = [];
        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $out[] = $found[$id];
            }
        }

        return $out;
    }

    /**
     * @param array<int,array<string,mixed>> $nodes
     *
     * @return array<int,array<string,mixed>>
     */
    private static function sortCategories(App $app, array $nodes, string $sort): array
    {
        if ($nodes === []) {
            return $nodes;
        }
        $keys = [];
        if ($sort === 'newest' || $sort === 'oldest') {
            $params = [];
            $marks = $app->db()->in(array_map(static function (array $node): int {
                return (int) $node['id'];
            }, $nodes), $params);
            foreach ($app->db()->select('SELECT id, created_at FROM {categories} WHERE id IN (' . $marks . ')', $params) as $row) {
                $keys[(int) $row['id']] = (string) $row['created_at'];
            }
        } elseif ($sort === 'name' || $sort === 'name_desc') {
            // Sin tildes para comparar; la eñe, detrás de la ene.
            $plain = ['á' => 'a', 'à' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n~'];
            foreach ($nodes as $node) {
                $keys[(int) $node['id']] = strtr(mb_strtolower((string) $node['name'], 'UTF-8'), $plain);
            }
        }
        $down = in_array($sort, ['newest', 'id_desc', 'name_desc'], true);
        usort($nodes, static function (array $a, array $b) use ($keys, $down): int {
            $one = (int) $a['id'];
            $two = (int) $b['id'];
            $order = strcmp(isset($keys[$one]) ? $keys[$one] : '', isset($keys[$two]) ? $keys[$two] : '');
            $order = $order !== 0 ? $order : $one <=> $two;

            return $down ? -$order : $order;
        });

        return $nodes;
    }

    /**
     * La foto del primer producto que se puede comprar de cada una de estas categorías (o de sus hijas), con UNA consulta
     * agrupada para todas: los candidatos publicados y con foto, primero los que tienen existencias; después se miran sus
     * tarjetas (de la caché de tarjetas) y gana el primero que se puede comprar. Sin ninguno comprable, el primero con foto.
     *
     * @param array<int,array<string,mixed>> $nodes id de la categoría => nodo del árbol (con sus hijas)
     *
     * @return array<int,array<string,mixed>> id de la categoría => imagen
     */
    private static function productImages(App $app, Catalog $catalog, array $nodes): array
    {
        // Cada categoría del subárbol apunta a las pedidas que la contienen (elegidas a mano, pueden ser madre e hija).
        $owners = [];
        $walk = static function (array $list, int $top) use (&$walk, &$owners): void {
            foreach ($list as $node) {
                if (is_array($node) && isset($node['id'])) {
                    $owners[(int) $node['id']][$top] = $top;
                    $walk(isset($node['children']) && is_array($node['children']) ? $node['children'] : [], $top);
                }
            }
        };
        foreach ($nodes as $id => $node) {
            $owners[(int) $id][(int) $id] = (int) $id;
            $walk(isset($node['children']) && is_array($node['children']) ? $node['children'] : [], (int) $id);
        }
        $ids = array_keys($owners);
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $app->db()->select(
            'SELECT pc.category_id AS category_id, pc.product_id AS product_id FROM {product_categories} pc'
            . ' JOIN {products} p ON p.id = pc.product_id'
            . ' WHERE pc.category_id IN (' . $marks . ') AND p.status = ? AND p.visibility IN (?, ?)'
            . ' AND (p.published_at IS NULL OR p.published_at <= ?)'
            . ' AND EXISTS (SELECT 1 FROM {product_media} m WHERE m.product_id = p.id)'
            . ' ORDER BY CASE WHEN p.has_variants = 1 OR p.manage_stock = 0 OR p.stock > 0 THEN 0 ELSE 1 END, p.position, p.id LIMIT 200',
            array_merge($ids, ['published', 'everywhere', 'catalog', $app->clock()->sql()])
        );
        // Tres candidatos por categoría como mucho: lo justo para saltar los que un plugin deja sin comprar.
        $candidates = [];
        $all = [];
        foreach ($rows as $row) {
            $product = (int) $row['product_id'];
            foreach (isset($owners[(int) $row['category_id']]) ? $owners[(int) $row['category_id']] : [] as $top) {
                if ((!isset($candidates[$top]) || count($candidates[$top]) < 3) && !in_array($product, isset($candidates[$top]) ? $candidates[$top] : [], true)) {
                    $candidates[$top][] = $product;
                    $all[$product] = true;
                }
            }
        }
        $cards = $all !== [] ? $catalog->cards(array_keys($all)) : [];
        $out = [];
        foreach ($candidates as $top => $products) {
            $fallback = null;
            foreach ($products as $product) {
                $card = isset($cards[$product]) && is_array($cards[$product]) ? $cards[$product] : null;
                if ($card === null || !isset($card['image']) || !is_array($card['image']) || empty($card['image']['url'])) {
                    continue;
                }
                $image = $card['image'];
                $image['alt'] = '';
                $availability = isset($card['availability']) && is_array($card['availability']) ? $card['availability'] : [];
                $buyable = (!array_key_exists('purchasable', $availability) || !empty($availability['purchasable']))
                    && (!isset($availability['status']) || (string) $availability['status'] !== 'out_of_stock');
                if ($buyable) {
                    $out[$top] = $image;
                    break;
                }
                if ($fallback === null) {
                    $fallback = $image;
                }
            }
            if (!isset($out[$top]) && $fallback !== null) {
                $out[$top] = $fallback;
            }
        }

        return $out;
    }
}
