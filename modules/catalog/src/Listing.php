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
use Aifec\Search\Tokenizer;

/**
 * El listado de productos con filtros, orden, paginación y facetas (catalog->listing() del contrato).
 *
 * Cuesta un número FIJO de consultas por página: una para contar, una para los identificadores de la página y las de
 * cargar las tarjetas (las mismas con 5 que con 40 productos), más las de las facetas. Con facetas, la de contar lee
 * de una vez los identificadores que casan, y las cuentas y el rango de precios salen de esa lista sin repetir los
 * filtros; quien no las pinta las salta con «facets» => false. Las facetas y el rango de las combinaciones habituales se
 * guardan en la caché (ver sidebarKey()). La rama de una categoría se resuelve una sola vez. Los precios y las
 * ofertas se comparan «tal como se escriben», sobre el precio vigente. Los filtros por atributo valen para los
 * atributos de lista (select, multiselect, color), tanto los del producto como los de sus variantes activas.
 */
final class Listing
{
    /** Segundos que se guardan las facetas y el rango de precios: acota lo que tarda en notarse una oferta que empieza o acaba. */
    private const FACETS_TTL = 300;

    /** Órdenes que el listado entiende pero la tienda no ofrece en su desplegable. */
    private const HOUSE_SORTS = ['oldest', 'id_asc', 'id_desc', 'name_desc'];

    /** @var int identificadores que van, como mucho, escritos en una consulta de cuentas; con más, se cuenta por tandas */
    private $chunk = 20000;

    /** @var App */
    private $app;

    /** @var Catalog */
    private $catalog;

    /** @var Attributes */
    private $attributes;

    public function __construct(App $app, Catalog $catalog, Attributes $attributes)
    {
        $this->app = $app;
        $this->catalog = $catalog;
        $this->attributes = $attributes;
    }

    /**
     * @param array<string,mixed> $query ver el contrato de comercio § 4
     *
     * @return array<string,mixed>
     */
    public function run(array $query): array
    {
        $filtered = $this->app->hooks()->apply('listing.query', $query);
        $n = $this->normalize(is_array($filtered) ? $filtered : $query);
        $lang = $n['lang'];
        $db = $this->app->db();

        $sorts = $this->sorts($lang);
        // Los de HOUSE_SORTS no salen en el desplegable de la tienda: los piden las secciones de la portada.
        $sort = isset($sorts[$n['sort']]) || in_array($n['sort'], self::HOUSE_SORTS, true) ? $n['sort'] : 'relevance';

        $ctx = $this->context($n, $this->searchIds($n['q'], $lang, $n['require_all_terms']));

        $terms = $ctx['search_ids'] === null && $lang === 'es' ? (new Tokenizer('es'))->conversationalProductTerms($n['q']) : null;
        if ($terms !== null) {
            $ctx['n']['q'] = implode(' ', $terms);
        }
        // Con facetas hacen falta todos los que casan: se leen una vez y el total es cuántos son. Sin ellas basta contar.
        $found = $n['facets'] ? $this->matching($ctx, []) : null;
        $total = $found !== null ? count($found) : $this->count($ctx);
        if ($total === 0 && !$n['require_all_terms'] && $terms !== null && count($terms) > 1) {
            $ctx['n']['q'] = $terms[0];
            $found = $n['facets'] ? $this->matching($ctx, []) : null;
            $total = $found !== null ? count($found) : $this->count($ctx);
        }
        $perPage = $n['per_page'];
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($n['page'], $pages);
        $offset = ($page - 1) * $perPage;

        if ($ctx['search_ids'] !== null && $sort === 'relevance') {
            // El buscador manda: se leen los que casan (como mucho 200) y se ponen en el orden que él dio.
            $ordered = $found !== null ? $found : $this->matching($ctx, []);
            $position = array_flip($ctx['search_ids']);
            usort($ordered, static function (int $a, int $b) use ($position): int {
                return $position[$a] <=> $position[$b];
            });
            $pageIds = array_slice($ordered, $offset, $perPage);
        } else {
            $pageIds = $this->pageIds($sort, $ctx, $perPage, $offset);
        }

        $cards = $this->catalog->cards($pageIds, $lang);
        $items = [];
        foreach ($pageIds as $id) {
            if (isset($cards[$id])) {
                $items[] = $cards[$id];
            }
        }

        $sidebar = $found !== null ? $this->sidebar($ctx, $lang, $found) : ['facets' => [], 'price_range' => [0, 0]];

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
            'sort' => $sort,
            'sorts' => $sorts,
            'facets' => $sidebar['facets'],
            'price_range' => $sidebar['price_range'],
        ];
    }

    /**
     * Las facetas y el rango de precios de los productos que casan: de la caché si se pueden guardar.
     *
     * @param array<string,mixed> $c
     * @param int[]               $found
     *
     * @return array{facets:array<int,array<string,mixed>>,price_range:array{0:int,1:int}}
     */
    private function sidebar(array $c, string $lang, array $found): array
    {
        $key = $this->sidebarKey($c['n'], $lang, $found);
        if ($key !== null) {
            $hit = $this->app->cache()->get($key);
            if (is_array($hit) && isset($hit['facets'], $hit['price_range'])) {
                return $hit;
            }
        }
        $data = ['facets' => $this->facets($c, $lang, $found), 'price_range' => $this->priceRange($c, $found)];
        if ($key !== null) {
            $this->app->cache()->set($key, $data, self::FACETS_TTL, ['catalog', 'tax']);
        }

        return $data;
    }

    /**
     * La clave de la copia, o null si esta combinación no se guarda. Solo las que se repiten y no pueden crecer sin fin con
     * lo que escriba un visitante: sin búsqueda, etiqueta ni precios a medida, y como mucho un filtro con un valor que
     * exista escrito tal cual. Con «solo en existencias» más marca o atributo tampoco: sus cuentas cambian con cada venta.
     * La clave lleva los productos que casan, así que si cambia el conjunto cambia la clave.
     *
     * @param array<string,mixed> $n     consulta normalizada
     * @param int[]               $found
     */
    private function sidebarKey(array $n, string $lang, array $found): ?string
    {
        if ($found === [] || $n['q'] !== '' || $n['tag'] !== '' || $n['ids'] !== null || $n['price_min'] !== null
            || $n['price_max'] !== null || count($n['filters']) > 1 || ($n['in_stock'] && ($n['brand_id'] > 0 || $n['filters'] !== []))) {
            return null;
        }
        foreach ($n['filters'] as $code => $values) {
            if (count($values) !== 1 || !$this->knownValue((string) $code, $values[0], $lang)) {
                return null;
            }
        }
        sort($found);
        $query = [$lang, max(0, $n['category_id']), max(0, $n['brand_id']), $n['filters'], $n['on_sale'], $n['in_stock'], $n['featured']];

        return 'facets:' . md5(serialize($query) . implode(',', $found));
    }

    private function knownValue(string $code, string $value, string $lang): bool
    {
        foreach ($this->attributes->all($lang) as $attr) {
            if ($attr['code'] === $code) {
                return in_array($value, array_column($attr['values'], 'code'), true);
            }
        }

        return false;
    }

    /**
     * Solo los identificadores de una página del listado, con los mismos filtros y el mismo orden que run(), pero sin contar,
     * sin tarjetas, sin facetas ni rango de precios: para quien no pinta el listado. Con búsqueda («q») pasa por run().
     *
     * @param array<string,mixed> $query como en run()
     *
     * @return int[]
     */
    public function ids(array $query): array
    {
        $filtered = $this->app->hooks()->apply('listing.query', $query);
        $n = $this->normalize(is_array($filtered) ? $filtered : $query);
        if ($n['q'] !== '') {
            return array_map('intval', array_column($this->run(array_merge($query, ['facets' => false]))['items'], 'id'));
        }
        $sorts = $this->sorts($n['lang']);
        $sort = isset($sorts[$n['sort']]) || in_array($n['sort'], self::HOUSE_SORTS, true) ? $n['sort'] : 'relevance';

        return $this->pageIds($sort, $this->context($n, null), $n['per_page'], ($n['page'] - 1) * $n['per_page']);
    }

    /**
     * Los órdenes que se pueden pedir, con su texto. El filtro listing.sorts (array $sorts) puede añadir más.
     *
     * @return array<string,string>
     */
    public function sorts(string $lang): array
    {
        $i18n = $this->app->i18n();
        $base = [
            'relevance' => $i18n->t('Relevance', [], $lang),
            'newest' => $i18n->t('Newest', [], $lang),
            'price_asc' => $i18n->t('Price: low to high', [], $lang),
            'price_desc' => $i18n->t('Price: high to low', [], $lang),
            'name' => $i18n->t('Name', [], $lang),
            'best' => $i18n->t('Best sellers', [], $lang),
        ];
        $filtered = $this->app->hooks()->apply('listing.sorts', $base);

        return is_array($filtered) && $filtered !== [] ? $filtered : $base;
    }

    /**
     * Lo que se pidió, limpio y con sus valores por defecto.
     *
     * @param array<string,mixed> $q
     *
     * @return array<string,mixed>
     */
    private function normalize(array $q): array
    {
        $perPage = isset($q['per_page']) && (int) $q['per_page'] > 0 ? (int) $q['per_page'] : $this->app->settings()->int('catalog.per_page', 24);
        $filters = [];
        foreach (isset($q['filters']) && is_array($q['filters']) ? $q['filters'] : [] as $code => $values) {
            $clean = [];
            foreach (is_array($values) ? $values : [$values] as $value) {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $clean[(string) $value] = (string) $value;
                }
            }
            if ($clean !== []) {
                $filters[(string) $code] = array_values($clean);
            }
        }
        $ids = null;
        if (isset($q['ids']) && is_array($q['ids'])) {
            $ids = [];
            foreach ($q['ids'] as $id) {
                if ((int) $id > 0) {
                    $ids[] = (int) $id;
                }
            }
        }

        return [
            'lang' => $this->catalog->lang(isset($q['lang']) && is_string($q['lang']) ? $q['lang'] : null),
            'category_id' => isset($q['category_id']) ? (int) $q['category_id'] : 0,
            'brand_id' => isset($q['brand_id']) ? (int) $q['brand_id'] : 0,
            'tag' => isset($q['tag']) && is_scalar($q['tag']) ? trim((string) $q['tag']) : '',
            'ids' => $ids,
            'q' => isset($q['q']) && is_scalar($q['q']) ? trim((string) $q['q']) : '',
            'require_all_terms' => !empty($q['require_all_terms']),
            'filters' => $filters,
            'price_min' => $this->cents($q, 'price_min'),
            'price_max' => $this->cents($q, 'price_max'),
            'on_sale' => !empty($q['on_sale']),
            'in_stock' => !empty($q['in_stock']),
            'featured' => !empty($q['featured']),
            'facets' => !isset($q['facets']) || !empty($q['facets']),
            'sort' => isset($q['sort']) && is_scalar($q['sort']) ? (string) $q['sort'] : 'relevance',
            'page' => max(1, isset($q['page']) ? (int) $q['page'] : 1),
            'per_page' => max(1, min(96, $perPage)),
        ];
    }

    /**
     * @param array<string,mixed> $q
     */
    private function cents(array $q, string $key): ?int
    {
        return isset($q[$key]) && $q[$key] !== '' && is_numeric($q[$key]) ? max(0, (int) $q[$key]) : null;
    }

    /**
     * Los identificadores que da el servicio «search» (ya ordenados), o null si no hay buscador, no se buscó nada o falló.
     *
     * @return int[]|null
     */
    private function searchIds(string $q, string $lang, bool $requireAllTerms): ?array
    {
        if ($q === '' || !$this->app->has('search')) {
            return null;
        }
        try {
            $search = $this->app->service('search');
            $result = is_callable([$search, 'query'])
                ? $search->query($q, ['lang' => $lang, 'limit' => 200, 'require_all_terms' => $requireAllTerms])
                : null;
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_array($result) || !isset($result['ids']) || !is_array($result['ids'])) {
            return null;
        }
        $ids = [];
        foreach ($result['ids'] as $id) {
            $ids[] = (int) $id;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Lo que comparten las consultas de una petición. La categoría se resuelve aquí una sola vez: category_path es null sin
     * categoría y false si no existe o está apagada; branches son las categorías activas de su rama.
     *
     * @param array<string,mixed> $n         lo pedido, ya normalizado
     * @param int[]|null          $searchIds
     *
     * @return array<string,mixed>
     */
    private function context(array $n, ?array $searchIds): array
    {
        $ctx = ['n' => $n, 'now' => $this->app->clock()->sql(), 'search_ids' => $searchIds, 'category_path' => null, 'branches' => []];
        if ($n['category_id'] > 0) {
            $db = $this->app->db();
            $row = $db->row('SELECT id, path FROM {categories} WHERE id = ? AND active = 1', [$n['category_id']]);
            $ctx['category_path'] = $row !== null ? Categories::pathOf($row) : false;
            if (is_string($ctx['category_path'])) {
                $params = [];
                $sql = $this->subtree($n['category_id'], $ctx['category_path'], $params);
                $ctx['branches'] = array_map('intval', $db->column($sql, $params));
            }
        }

        return $ctx;
    }

    /**
     * @param array<string,mixed> $c
     */
    private function count(array $c): int
    {
        $params = [];
        $sql = 'SELECT COUNT(*) FROM {products} p WHERE ' . $this->where($c, [], $params);

        return (int) $this->app->db()->value($sql, $params);
    }

    /**
     * Los identificadores de todos los que casan, sin orden.
     *
     * @param array<string,mixed> $c
     * @param string[]            $skip
     *
     * @return int[]
     */
    private function matching(array $c, array $skip): array
    {
        $params = [];
        $sql = 'SELECT p.id FROM {products} p WHERE ' . $this->where($c, $skip, $params);

        return array_map('intval', $this->app->db()->column($sql, $params));
    }

    /**
     * Los identificadores de una página, en su orden.
     *
     * @param array<string,mixed> $c
     *
     * @return int[]
     */
    private function pageIds(string $sort, array $c, int $limit, int $offset): array
    {
        $orderParams = [];
        [$join, $order] = $this->order($sort, $c, $orderParams);
        $params = [];
        // Cuando el orden ya une con los productos de la categoría, el WHERE no la repite.
        $where = $this->where($c, $join !== '' ? ['category'] : [], $params);
        $params = array_merge($params, $orderParams, [$limit, $offset]);

        return array_map('intval', $this->app->db()->column('SELECT p.id FROM {products} p' . $join . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?', $params));
    }

    // ------------------------------------------------------------------ SQL
    // Los parámetros se añaden a $params en el mismo orden en que sus «?» quedan en el texto de la consulta.

    /**
     * El WHERE completo del listado. $skip nombra los filtros que no se aplican (para contar las facetas):
     * «brand», «price» o «attr:<código>»; «category», cuando ya la aplica la unión del orden.
     *
     * @param array<string,mixed>     $c
     * @param string[]                $skip
     * @param array<int|string,mixed> $params
     */
    private function where(array $c, array $skip, array &$params): string
    {
        $n = $c['n'];
        $parts = ["p.status = 'published'"];
        $parts[] = '(p.published_at IS NULL OR p.published_at <= ?)';
        $params[] = $c['now'];
        $parts[] = $n['q'] !== '' ? "p.visibility IN ('everywhere', 'search')" : "p.visibility IN ('everywhere', 'catalog')";

        if ($n['in_stock'] || !$this->app->settings()->bool('catalog.show_out_of_stock', true)) {
            $parts[] = $this->stockSql();
        }
        if ($n['featured']) {
            $parts[] = 'p.featured = 1';
        }
        if ($n['ids'] !== null) {
            $parts[] = $this->idsSql('p.id', $n['ids'], $params);
        }
        if ($n['q'] !== '') {
            $parts[] = $c['search_ids'] !== null ? $this->idsSql('p.id', $c['search_ids'], $params) : $this->likeSql($n['q'], $n['lang'], $params);
        }
        if ($c['category_path'] !== null && !in_array('category', $skip, true)) {
            $parts[] = $c['branches'] === [] ? '1 = 0'
                : 'p.id IN (SELECT pc.product_id FROM {product_categories} pc WHERE pc.category_id IN (' . $this->numbers($c['branches']) . '))';
        }
        if ($n['brand_id'] > 0 && !in_array('brand', $skip, true)) {
            $parts[] = 'p.brand_id = ?';
            $params[] = $n['brand_id'];
        }
        if ($n['tag'] !== '') {
            $parts[] = 'EXISTS (SELECT 1 FROM {product_tags} pt JOIN {tags} t ON t.id = pt.tag_id WHERE pt.product_id = p.id AND t.name = ?)';
            $params[] = $n['tag'];
        }
        foreach ($n['filters'] as $code => $values) {
            if (!in_array('attr:' . $code, $skip, true)) {
                $parts[] = $this->attributeSql($code, $values, $params);
            }
        }
        if (($n['price_min'] !== null || $n['price_max'] !== null) && !in_array('price', $skip, true)) {
            $parts[] = $this->priceSql($n['price_min'], $n['price_max'], $c['now'], $params);
        }
        if ($n['on_sale']) {
            $parts[] = $this->onSaleSql($c['now'], $params);
        }

        return implode(' AND ', $parts);
    }

    /**
     * Las categorías activas que enseñan algún producto en su página (suyo o de una rama que cuelga de ella).
     *
     * @return array<int,true> identificador => true
     */
    public function listedCategoryIds(): array
    {
        $params = [];
        $sql = 'SELECT c.id, c.path FROM {categories} c WHERE c.active = 1 AND EXISTS (SELECT 1 FROM {product_categories} pc'
            . ' JOIN {products} p ON p.id = pc.product_id WHERE pc.category_id = c.id AND ' . $this->listedSql($params) . ')';
        $ids = [];
        foreach ($this->app->db()->select($sql, $params) as $row) {
            foreach (explode('/', Categories::pathOf($row)) as $id) {
                $ids[(int) $id] = true;
            }
        }

        return $ids;
    }

    /**
     * Las marcas que enseñan algún producto en su página.
     *
     * @return array<int,true> identificador => true
     */
    public function listedBrandIds(): array
    {
        $params = [];
        $sql = 'SELECT DISTINCT p.brand_id FROM {products} p WHERE p.brand_id IS NOT NULL AND ' . $this->listedSql($params);
        $ids = [];
        foreach ($this->app->db()->column($sql, $params) as $id) {
            $ids[(int) $id] = true;
        }

        return $ids;
    }

    /**
     * Lo que sale en la página de una categoría o de una marca sin filtros: lo mismo que where() sin nada pedido.
     *
     * @param array<int|string,mixed> $params
     */
    private function listedSql(array &$params): string
    {
        $sql = "p.status = 'published' AND (p.published_at IS NULL OR p.published_at <= ?) AND p.visibility IN ('everywhere', 'catalog')";
        $params[] = $this->app->clock()->sql();

        return $this->app->settings()->bool('catalog.show_out_of_stock', true) ? $sql : $sql . ' AND ' . $this->stockSql();
    }

    /** Hay existencias para vender: sin control, con pedidos sin existencias o con unidades (en el producto o en una variante activa). */
    private function stockSql(): string
    {
        return "((p.has_variants = 0 AND (p.manage_stock = 0 OR p.backorders = 'yes' OR p.stock > 0))"
            . " OR (p.has_variants = 1 AND EXISTS (SELECT 1 FROM {variants} v WHERE v.product_id = p.id AND v.active = 1"
            . " AND (p.manage_stock = 0 OR p.backorders = 'yes' OR v.stock > 0))))";
    }

    /**
     * @param int[]                   $ids
     * @param array<int|string,mixed> $params
     */
    private function idsSql(string $column, array $ids, array &$params): string
    {
        if ($ids === []) {
            return '1 = 0';
        }
        foreach ($ids as $id) {
            $params[] = (int) $id;
        }

        return $column . ' IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
    }

    /**
     * Sin buscador propio: cada palabra tiene que estar en el nombre (en el idioma pedido o el principal), la referencia
     * o el código de barras.
     *
     * @param array<int|string,mixed> $params
     */
    private function likeSql(string $q, string $lang, array &$params): string
    {
        $words = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
        $words = is_array($words) ? array_slice($words, 0, 6) : [];
        $parts = [];
        $default = $this->app->defaultLang();
        foreach ($words as $word) {
            $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word) . '%';
            $parts[] = "(EXISTS (SELECT 1 FROM {product_i18n} i WHERE i.product_id = p.id AND i.lang IN (?, ?) AND i.name LIKE ? ESCAPE '!')"
                . " OR p.sku LIKE ? ESCAPE '!' OR p.gtin LIKE ? ESCAPE '!')";
            array_push($params, $lang, $default, $like, $like, $like);
        }

        return $parts === [] ? '1 = 1' : implode(' AND ', $parts);
    }

    /**
     * Identificadores escritos tal cual en la consulta: son enteros leídos de la base de datos.
     *
     * @param int[] $ids
     */
    private function numbers(array $ids): string
    {
        return implode(', ', array_map('intval', $ids));
    }

    /**
     * Las categorías de la rama: la propia y todas las que cuelgan de ella.
     *
     * @param array<int|string,mixed> $params
     */
    private function subtree(int $id, string $path, array &$params): string
    {
        array_push($params, $id, $path, $path . '/%');

        return 'SELECT c.id FROM {categories} c WHERE c.active = 1 AND (c.id = ? OR c.path = ? OR c.path LIKE ?)';
    }

    /**
     * Los productos que tienen alguno de esos valores del atributo, en el producto o en una variante activa.
     *
     * @param string[]                $values
     * @param array<int|string,mixed> $params
     */
    private function attributeSql(string $code, array $values, array &$params): string
    {
        $sql = '(EXISTS (SELECT 1 FROM {product_attributes} pa JOIN {attributes} a ON a.id = pa.attribute_id'
            . ' JOIN {attribute_values} av ON av.id = pa.value_id WHERE pa.product_id = p.id AND a.code = ? AND av.code IN (';
        $params[] = $code;
        $sql .= $this->marks($values, $params) . ')) OR EXISTS (SELECT 1 FROM {variants} v JOIN {variant_values} vv ON vv.variant_id = v.id'
            . ' JOIN {attributes} a ON a.id = vv.attribute_id JOIN {attribute_values} av ON av.id = vv.value_id'
            . ' WHERE v.product_id = p.id AND v.active = 1 AND a.code = ? AND av.code IN (';
        $params[] = $code;
        $sql .= $this->marks($values, $params) . ')))';

        return $sql;
    }

    /**
     * @param array<int,mixed>        $values
     * @param array<int|string,mixed> $params
     */
    private function marks(array $values, array &$params): string
    {
        foreach ($values as $value) {
            $params[] = $value;
        }

        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * El precio vigente del producto sin variantes: el de oferta si está en marcha, si no el normal.
     *
     * @param array<int|string,mixed> $params
     */
    private function effProduct(string $now, array &$params): string
    {
        $params[] = $now;
        $params[] = $now;

        return '(CASE WHEN p.sale_price IS NOT NULL AND p.sale_price < p.price AND (p.sale_from IS NULL OR p.sale_from <= ?)'
            . ' AND (p.sale_to IS NULL OR p.sale_to >= ?) THEN p.sale_price ELSE p.price END)';
    }

    /**
     * El precio vigente de una variante (alias «v»): el suyo o, si no tiene, el del producto.
     *
     * @param array<int|string,mixed> $params
     */
    private function effVariant(string $now, array &$params): string
    {
        return '(CASE WHEN v.price IS NULL THEN ' . $this->effProduct($now, $params) . ' ELSE v.price END)';
    }

    /**
     * El precio más bajo (MIN) o más alto (MAX) de un producto: el de sus variantes activas si las tiene, si no el suyo.
     *
     * @param array<int|string,mixed> $params
     */
    private function edgeSql(string $function, string $now, array &$params): string
    {
        $sql = 'CASE WHEN p.has_variants = 1 AND EXISTS (SELECT 1 FROM {variants} v WHERE v.product_id = p.id AND v.active = 1)'
            . ' THEN (SELECT ' . $function . '(';
        $sql .= $this->effVariant($now, $params);
        $sql .= ') FROM {variants} v WHERE v.product_id = p.id AND v.active = 1) ELSE ';
        $sql .= $this->effProduct($now, $params) . ' END';

        return $sql;
    }

    /**
     * Algún precio vigente (el del producto, o el de alguna variante activa) dentro del rango.
     *
     * @param array<int|string,mixed> $params
     */
    private function priceSql(?int $min, ?int $max, string $now, array &$params): string
    {
        $range = function (bool $variant) use ($min, $max, $now, &$params): string {
            $parts = [];
            if ($min !== null) {
                $expr = $variant ? $this->effVariant($now, $params) : $this->effProduct($now, $params);
                $params[] = $min;
                $parts[] = $expr . ' >= ?';
            }
            if ($max !== null) {
                $expr = $variant ? $this->effVariant($now, $params) : $this->effProduct($now, $params);
                $params[] = $max;
                $parts[] = $expr . ' <= ?';
            }

            return '(' . implode(' AND ', $parts) . ')';
        };
        $sql = '((p.has_variants = 0 AND ' . $range(false) . ')';
        $sql .= ' OR (p.has_variants = 1 AND EXISTS (SELECT 1 FROM {variants} v WHERE v.product_id = p.id AND v.active = 1 AND ' . $range(true) . ')))';

        return $sql;
    }

    /**
     * En oferta: tiene un precio de comparación mayor que el vigente (oferta en marcha o compare_price), en el producto
     * o en alguna variante activa.
     *
     * @param array<int|string,mixed> $params
     */
    private function onSaleSql(string $now, array &$params): string
    {
        $product = function () use ($now, &$params): string {
            $params[] = $now;
            $params[] = $now;

            return '((p.sale_price IS NOT NULL AND p.sale_price < p.price AND (p.sale_from IS NULL OR p.sale_from <= ?)'
                . ' AND (p.sale_to IS NULL OR p.sale_to >= ?)) OR (p.compare_price IS NOT NULL AND p.compare_price > p.price))';
        };
        $sql = '((p.has_variants = 0 AND ' . $product() . ')';
        $sql .= ' OR (p.has_variants = 1 AND EXISTS (SELECT 1 FROM {variants} v WHERE v.product_id = p.id AND v.active = 1 AND ((v.price IS NULL AND ';
        $sql .= $product() . ') OR (v.price IS NOT NULL AND v.compare_price IS NOT NULL AND v.compare_price > v.price)))))';

        return $sql;
    }

    /**
     * El ORDER BY de cada orden, con desempate por identificador para que sea estable, y la unión que necesite ('' casi siempre).
     *
     * @param array<string,mixed>     $c
     * @param array<int|string,mixed> $params se le añaden los del ORDER BY; la unión no lleva ninguno
     *
     * @return array{0:string,1:string} unión, orden
     */
    private function order(string $sort, array $c, array &$params): array
    {
        $now = $c['now'];
        if ($sort === 'newest') {
            return ['', 'COALESCE(p.published_at, p.created_at) DESC, p.id DESC'];
        }
        if ($sort === 'best') {
            return ['', 'p.sales_count DESC, p.id ASC'];
        }
        if ($sort === 'oldest') {
            return ['', 'COALESCE(p.published_at, p.created_at) ASC, p.id ASC'];
        }
        if ($sort === 'id_asc' || $sort === 'id_desc') {
            return ['', $sort === 'id_asc' ? 'p.id ASC' : 'p.id DESC'];
        }
        if ($sort === 'price_asc' || $sort === 'price_desc') {
            $sql = $this->edgeSql('MIN', $now, $params);

            return ['', $sql . ($sort === 'price_asc' ? ' ASC' : ' DESC') . ', p.id ASC'];
        }
        if ($sort === 'name' || $sort === 'name_desc') {
            array_push($params, $c['n']['lang'], $this->app->defaultLang());

            return ['', 'LOWER(COALESCE((SELECT i.name FROM {product_i18n} i WHERE i.product_id = p.id AND i.lang = ?),'
                . ' (SELECT i.name FROM {product_i18n} i WHERE i.product_id = p.id AND i.lang = ?))) ' . ($sort === 'name' ? 'ASC' : 'DESC') . ', p.id ASC'];
        }
        // Relevancia: la posición en la categoría (la menor de las de la rama), después la del producto. Las posiciones se
        // calculan una vez para toda la rama, no producto a producto.
        if ($c['branches'] !== []) {
            return [
                ' JOIN (SELECT pc.product_id, MIN(pc.position) AS pos FROM {product_categories} pc WHERE pc.category_id IN ('
                    . $this->numbers($c['branches']) . ') GROUP BY pc.product_id) cp ON cp.product_id = p.id',
                'cp.pos ASC, p.position ASC, p.id ASC',
            ];
        }

        return ['', 'p.position ASC, p.id ASC'];
    }

    // ------------------------------------------------------------------ facetas

    /**
     * Marcas y atributos filtrables con el número de productos de cada valor, contando con todos los demás filtros
     * aplicados (el filtro de la propia faceta no se aplica, para poder ver las alternativas) y marcando los elegidos.
     *
     * @param array<string,mixed> $c
     * @param int[]               $found los que casan con todos los filtros
     *
     * @return array<int,array<string,mixed>>
     */
    private function facets(array $c, string $lang, array $found): array
    {
        $db = $this->app->db();
        $n = $c['n'];
        $facets = [];

        // Marcas. Sin marca elegida, los que casan ya están leídos.
        $counts = $this->brandCounts($c, $n['brand_id'] > 0 ? null : $found);
        $wanted = array_keys($counts);
        if ($n['brand_id'] > 0 && !isset($counts[$n['brand_id']])) {
            $wanted[] = $n['brand_id'];
        }
        if ($wanted !== []) {
            $brandParams = [];
            $marks = $db->in($wanted, $brandParams);
            $values = [];
            foreach ($db->select('SELECT id, name FROM {brands} WHERE active = 1 AND id IN (' . $marks . ') ORDER BY position, name, id', $brandParams) as $row) {
                $id = (int) $row['id'];
                $values[] = [
                    'code' => (string) $id,
                    'label' => (string) $row['name'],
                    'count' => isset($counts[$id]) ? $counts[$id] : 0,
                    'selected' => $id === $n['brand_id'],
                ];
            }
            if ($values !== []) {
                $facets[] = ['code' => 'brand', 'name' => $this->app->i18n()->t('Brand', [], $lang), 'type' => 'brand', 'values' => $values];
            }
        }

        // Atributos filtrables de lista.
        $attrs = $this->attributes->all($lang);
        $candidates = [];
        $byCode = [];
        foreach ($attrs as $id => $attr) {
            if ($attr['filterable'] && in_array($attr['type'], ['select', 'multiselect', 'color'], true) && $attr['values'] !== []) {
                $candidates[] = $id;
                $byCode[$attr['code']] = $id;
            }
        }
        if ($candidates !== []) {
            $counts = $this->attributeCounts($found, null);
            foreach ($n['filters'] as $code => $selectedCodes) {
                if (isset($byCode[$code])) {
                    $own = $this->attributeCounts($this->matching($c, ['attr:' . $code]), $byCode[$code]);
                    $counts[$byCode[$code]] = isset($own[$byCode[$code]]) ? $own[$byCode[$code]] : [];
                }
            }
            foreach ($candidates as $attributeId) {
                $attr = $attrs[$attributeId];
                $selected = isset($n['filters'][$attr['code']]) ? $n['filters'][$attr['code']] : [];
                $values = [];
                foreach ($attr['values'] as $valueId => $value) {
                    $count = isset($counts[$attributeId][$valueId]) ? $counts[$attributeId][$valueId] : 0;
                    $isSelected = in_array($value['code'], $selected, true);
                    if ($count === 0 && !$isSelected) {
                        continue;
                    }
                    $item = ['code' => $value['code'], 'label' => $value['label'], 'count' => $count, 'selected' => $isSelected];
                    if ($attr['type'] === 'color') {
                        $item['color'] = $value['color'];
                    }
                    $values[] = $item;
                }
                if ($values !== []) {
                    $facets[] = ['code' => $attr['code'], 'name' => $attr['name'], 'type' => $attr['type'], 'values' => $values];
                }
            }
        }

        return $facets;
    }

    /**
     * Cuántos productos tiene cada marca, sin aplicar el filtro de marca. $found, si ese filtro no está puesto.
     *
     * @param array<string,mixed> $c
     * @param int[]|null          $found
     *
     * @return array<int,int> marca => productos
     */
    private function brandCounts(array $c, ?array $found): array
    {
        $queries = [];
        if ($found === null) {
            $params = [];
            $queries[] = [$this->where($c, ['brand'], $params), $params];
        } else {
            foreach (array_chunk($found, $this->chunk) as $ids) {
                $queries[] = ['p.id IN (' . $this->numbers($ids) . ')', []];
            }
        }
        $counts = [];
        foreach ($queries as [$where, $params]) {
            foreach ($this->app->db()->select('SELECT p.brand_id AS id, COUNT(*) AS n FROM {products} p WHERE ' . $where . ' AND p.brand_id IS NOT NULL GROUP BY p.brand_id', $params) as $row) {
                $id = (int) $row['id'];
                $counts[$id] = (isset($counts[$id]) ? $counts[$id] : 0) + (int) $row['n'];
            }
        }

        return $counts;
    }

    /**
     * Cuántos productos tiene cada valor de cada atributo (o solo de uno), contando los del producto y los de sus
     * variantes activas, entre los productos dados. Se dan escritos: repetir dentro los filtros del listado costaba
     * varias veces más. Por tandas, cada producto cae en una sola y las cuentas se suman.
     *
     * @param int[] $found
     *
     * @return array<int,array<int,int>> atributo => valor => productos
     */
    private function attributeCounts(array $found, ?int $only): array
    {
        $out = [];
        foreach (array_chunk($found, $this->chunk) as $ids) {
            $list = $this->numbers($ids);
            $sql = 'SELECT x.attribute_id AS attribute_id, x.value_id AS value_id, COUNT(DISTINCT x.product_id) AS n FROM ('
                . 'SELECT pa.attribute_id AS attribute_id, pa.value_id AS value_id, pa.product_id AS product_id FROM {product_attributes} pa'
                . ' WHERE pa.value_id IS NOT NULL AND pa.product_id IN (' . $list . ')'
                . ' UNION ALL '
                . 'SELECT vv.attribute_id, vv.value_id, v.product_id FROM {variant_values} vv JOIN {variants} v ON v.id = vv.variant_id AND v.active = 1'
                . ' WHERE v.product_id IN (' . $list . ')) x';
            $params = [];
            if ($only !== null) {
                $sql .= ' WHERE x.attribute_id = ?';
                $params[] = $only;
            }
            $sql .= ' GROUP BY x.attribute_id, x.value_id';
            foreach ($this->app->db()->select($sql, $params) as $row) {
                $attribute = (int) $row['attribute_id'];
                $value = (int) $row['value_id'];
                $out[$attribute][$value] = (isset($out[$attribute][$value]) ? $out[$attribute][$value] : 0) + (int) $row['n'];
            }
        }

        return $out;
    }

    /**
     * El precio vigente más bajo y más alto del conjunto (sin aplicar el propio filtro de precio, para que el control
     * pueda ensancharse). [0, 0] si no hay productos.
     *
     * @param array<string,mixed> $c
     * @param int[]               $found los que casan con todos los filtros
     *
     * @return array{0:int,1:int}
     */
    private function priceRange(array $c, array $found): array
    {
        // Con filtro de precio el conjunto es otro; sin él, es el que ya está leído.
        $sets = $c['n']['price_min'] !== null || $c['n']['price_max'] !== null ? [null] : array_chunk($found, $this->chunk);
        $range = null;
        foreach ($sets as $ids) {
            $params = [];
            $low = $this->edgeSql('MIN', $c['now'], $params);
            $high = $this->edgeSql('MAX', $c['now'], $params);
            $where = $ids === null ? $this->where($c, ['price'], $params) : 'p.id IN (' . $this->numbers($ids) . ')';
            $row = $this->app->db()->row('SELECT MIN(t.lo) AS lo, MAX(t.hi) AS hi FROM (SELECT ' . $low . ' AS lo, ' . $high . ' AS hi FROM {products} p WHERE ' . $where . ') t', $params);
            if ($row === null || $row['lo'] === null) {
                continue;
            }
            $range = $range === null ? [(int) $row['lo'], (int) $row['hi']] : [min($range[0], (int) $row['lo']), max($range[1], (int) $row['hi'])];
        }

        return $range === null ? [0, 0] : $range;
    }
}
