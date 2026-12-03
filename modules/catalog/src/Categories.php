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
use Aifec\Util\Str;

/**
 * Categorías: la ficha de una (con sus migas y sus hijas) y el árbol entero de las activas.
 *
 * La columna path guarda los identificadores desde la raíz hasta la propia categoría («3/12/40»); si algún escritor
 * no incluye el identificador propio, aquí se añade. Una categoría desactivada no sale en ningún sitio.
 * La ficha de cada una se guarda con «category:<id>», «catalog.shared» y «catalog.counts» (cambian sus recuentos de
 * productos); el árbol, solo con «catalog.shared». Guardar un producto sin mover recuentos no tira ninguna.
 */
final class Categories
{
    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /**
     * La ficha de una categoría activa; null si no existe o está desactivada.
     *
     * @return array<string,mixed>|null
     */
    public function category(int $id, string $lang): ?array
    {
        $found = $this->many([$id], $lang);

        return isset($found[$id]) ? $found[$id] : null;
    }

    /**
     * Las fichas de varias categorías a la vez (solo las activas): id => ficha, en el orden pedido. Las que no están en la
     * caché se cargan juntas, con las mismas consultas que costaría una sola.
     *
     * @param int[] $ids
     *
     * @return array<int,array<string,mixed>>
     */
    public function many(array $ids, string $lang): array
    {
        $cache = $this->app->cache();
        $found = [];
        $missing = [];
        $wanted = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0 || isset($wanted[$id])) {
                continue;
            }
            $wanted[$id] = true;
            $hit = $cache->get('category:' . $id . ':' . $lang);
            if (is_array($hit)) {
                $found[$id] = $hit;
            } else {
                $missing[] = $id;
            }
        }
        if ($missing !== []) {
            foreach ($this->build($missing, $lang) as $id => $data) {
                $cache->set('category:' . $id . ':' . $lang, $data, 3600, ['category:' . $id, 'catalog.shared', 'catalog.counts']);
                $found[$id] = $data;
            }
        }
        $out = [];
        foreach ($wanted as $id => $unused) {
            if (isset($found[$id])) {
                $out[$id] = $found[$id];
            }
        }

        return $out;
    }

    /**
     * Las categorías activas anidadas: [['id','name','url','children' => […]]]. Una categoría cuya madre está desactivada no sale.
     *
     * @return array<int,array<string,mixed>>
     */
    public function tree(string $lang): array
    {
        $cache = $this->app->cache();
        $key = 'tree:' . $lang;
        $hit = $cache->get($key);
        if (is_array($hit)) {
            return $hit;
        }
        $db = $this->app->db();
        $rows = $db->select('SELECT id, parent_id FROM {categories} WHERE active = 1 ORDER BY position, id');
        $names = $this->names(array_map(static function (array $r): int {
            return (int) $r['id'];
        }, $rows), $lang);
        $ids = [];
        $children = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $ids[] = $id;
            $parent = isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : 0;
            $children[$parent][] = $id;
        }
        $this->preload($ids, $lang);
        $url = $this->app->url();
        $build = function (int $parent) use (&$build, $children, $names, $url, $lang): array {
            $out = [];
            foreach (isset($children[$parent]) ? $children[$parent] : [] as $id) {
                $out[] = [
                    'id' => $id,
                    'name' => isset($names[$id]) ? $names[$id]['name'] : '',
                    'url' => $url->entity('category', $id, $lang),
                    'children' => $build($id),
                ];
            }

            return $out;
        };
        $tree = $build(0);
        $cache->set($key, $tree, 3600, ['catalog.shared']);

        return $tree;
    }

    /**
     * Las fichas de las categorías activas que haya entre las pedidas, con un número fijo de consultas.
     *
     * @param int[] $ids
     *
     * @return array<int,array<string,mixed>>
     */
    private function build(array $ids, string $lang): array
    {
        $db = $this->app->db();
        $params = [];
        $marks = $db->in($ids, $params);
        $rows = $db->select('SELECT * FROM {categories} WHERE active = 1 AND id IN (' . $marks . ')', $params);
        if ($rows === []) {
            return [];
        }
        $found = [];
        $paths = [];
        $needed = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $found[$id] = $row;
            $paths[$id] = array_map('intval', explode('/', self::pathOf($row)));
            foreach ($paths[$id] as $ancestorId) {
                $needed[$ancestorId] = true;
            }
            $needed[$id] = true;
        }
        $params = [];
        $marks = $db->in(array_keys($found), $params);
        $children = [];
        $mediaIds = [];
        foreach ($db->select('SELECT * FROM {categories} WHERE parent_id IN (' . $marks . ') AND active = 1 ORDER BY position, id', $params) as $child) {
            $children[(int) $child['parent_id']][] = $child;
            $needed[(int) $child['id']] = true;
            if (self::mediaId($child) > 0) {
                $mediaIds[self::mediaId($child)] = true;
            }
        }
        foreach ($found as $row) {
            if (self::mediaId($row) > 0) {
                $mediaIds[self::mediaId($row)] = true;
            }
        }
        $names = $this->names(array_keys($needed), $lang);
        $this->preload(array_keys($needed), $lang);
        $images = Images::many($this->app, array_keys($mediaIds));
        $out = [];
        foreach ($found as $id => $row) {
            $out[$id] = $this->shape($row, $paths[$id], isset($children[$id]) ? $children[$id] : [], $names, $images, $lang);
        }

        return $out;
    }

    /**
     * @param array<string,mixed>                $row
     * @param int[]                              $ancestorIds
     * @param array<int,array<string,mixed>>     $children
     * @param array<int,array<string,string>>    $names
     * @param array<int,array<string,mixed>>     $images
     *
     * @return array<string,mixed>
     */
    private function shape(array $row, array $ancestorIds, array $children, array $names, array $images, string $lang): array
    {
        $id = (int) $row['id'];
        $url = $this->app->url();

        $crumbs = [];
        foreach ($ancestorIds as $ancestorId) {
            if (isset($names[$ancestorId])) {
                $crumbs[] = ['name' => $names[$ancestorId]['name'], 'url' => $url->entity('category', $ancestorId, $lang)];
            }
        }

        $childList = [];
        foreach ($children as $child) {
            $childId = (int) $child['id'];
            $mediaId = self::mediaId($child);
            $childList[] = [
                'id' => $childId,
                'name' => isset($names[$childId]) ? $names[$childId]['name'] : '',
                'url' => $url->entity('category', $childId, $lang),
                'image' => isset($images[$mediaId]) ? $images[$mediaId] : null,
                'product_count' => (int) $child['product_count'],
            ];
        }

        $text = isset($names[$id]) ? $names[$id] : ['name' => '', 'description' => '', 'facts' => '', 'meta_title' => '', 'meta_description' => ''];
        $mediaId = self::mediaId($row);
        $description = $text['description'];
        $plain = Texts::plain($description);

        return [
            'id' => $id,
            'name' => $text['name'],
            'description' => $description,
            'url' => $url->entity('category', $id, $lang),
            'parent_id' => isset($row['parent_id']) && $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'crumbs' => $crumbs,
            'children' => $childList,
            'image' => isset($images[$mediaId]) ? $images[$mediaId] : null,
            'facts' => Texts::facts($text['facts']),
            'seo' => [
                'title' => $text['meta_title'] !== '' ? $text['meta_title'] : $text['name'],
                'description' => $text['meta_description'] !== '' ? $text['meta_description'] : Str::limit($plain, 154),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $row fila de categories
     */
    private static function mediaId(array $row): int
    {
        return isset($row['media_id']) && $row['media_id'] !== null && (int) $row['media_id'] > 0 ? (int) $row['media_id'] : 0;
    }

    /**
     * Los textos de varias categorías en el idioma pedido (o el principal, o el que haya): id => name, description,
     * facts, meta_title, meta_description. Una consulta.
     *
     * @param int[] $ids
     *
     * @return array<int,array<string,string>>
     */
    private function names(array $ids, string $lang): array
    {
        if ($ids === []) {
            return [];
        }
        $db = $this->app->db();
        $params = [];
        $marks = $db->in($ids, $params);
        $byId = [];
        foreach ($db->select('SELECT * FROM {category_i18n} WHERE category_id IN (' . $marks . ')', $params) as $row) {
            $byId[(int) $row['category_id']][(string) $row['lang']] = $row;
        }
        $out = [];
        $default = $this->app->defaultLang();
        foreach ($byId as $id => $byLang) {
            $picked = Texts::pick($byLang, $lang, $default);
            if ($picked === null) {
                continue;
            }
            $out[$id] = [
                'name' => (string) $picked['name'],
                'description' => isset($picked['description']) ? (string) $picked['description'] : '',
                'facts' => isset($picked['facts']) ? (string) $picked['facts'] : '',
                'meta_title' => isset($picked['meta_title']) ? (string) $picked['meta_title'] : '',
                'meta_description' => isset($picked['meta_description']) ? (string) $picked['meta_description'] : '',
            ];
        }

        return $out;
    }

    /**
     * @param int[] $ids
     */
    private function preload(array $ids, string $lang): void
    {
        $slugs = $this->app->slugs();
        foreach (array_values(array_unique([$lang, $this->app->defaultLang()])) as $l) {
            $slugs->preload('category', $ids, $l);
        }
    }

    /**
     * La ruta de una categoría con su propio identificador al final («3/12/40»).
     *
     * @param array<string,mixed> $row fila de categories
     */
    public static function pathOf(array $row): string
    {
        $id = (int) $row['id'];
        $path = trim(isset($row['path']) ? (string) $row['path'] : '', '/');
        if ($path === '') {
            return (string) $id;
        }
        $parts = explode('/', $path);

        return (int) end($parts) === $id ? $path : $path . '/' . $id;
    }
}
