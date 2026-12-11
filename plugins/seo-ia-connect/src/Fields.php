<?php
/**
 * AIFEC — SEO IA Connect: leer, validar y escribir un campo. Los textos se escriben con el filtro `ai.apply` de la tienda
 * (que sanea y avisa a buscador y cachés) y las direcciones con el servicio de direcciones, que deja la antigua redirigiendo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Fields
{
    /** Campos de texto plano y su largo máximo (el de la columna de AIFEC). */
    private const PLAIN = ['meta_title' => 191, 'meta_description' => 320, 'name' => 191, 'legend' => 300, 'link_rewrite' => 180];

    private const PRODUCT_COLUMNS = [
        'meta_title' => 'meta_title', 'meta_description' => 'meta_description', 'name' => 'name',
        'description_short' => 'summary', 'description' => 'description',
    ];

    private const MAX_HTML = 200000;

    public static function normalize(string $field, string $value): string
    {
        if (isset(self::PLAIN[$field])) {
            return trim((string) preg_replace('/\s+/u', ' ', $value));
        }

        return trim($value);
    }

    /** '' = vale; si no, el motivo. */
    public static function validate(string $field, string $value): string
    {
        if (isset(self::PLAIN[$field])) {
            if (strip_tags($value) !== $value || strpbrk($value, '<>') !== false) {
                return 'html';
            }
            if (mb_strlen($value, 'UTF-8') > self::PLAIN[$field]) {
                return 'largo';
            }
            if ($field === 'name' && $value === '') {
                return 'vacio';
            }
            if ($field === 'link_rewrite' && preg_match('/^[a-z0-9_]+(?:-+[a-z0-9_]+)*$/D', $value) !== 1) {
                return 'url';
            }

            return '';
        }
        if (strlen($value) > self::MAX_HTML) {
            return 'largo';
        }
        if (preg_match('#<\s*(script|iframe|object|embed|form|style|link|meta)\b#i', $value) === 1
            || preg_match('#[\s/"\']on[a-z]+\s*=#i', $value) === 1
            || preg_match('#javascript\s*:#i', $value) === 1) {
            return 'html_peligroso';
        }

        return '';
    }

    /** El valor guardado ahora mismo, o null si no existe el elemento o el campo. */
    public static function read(App $app, string $type, string $field, int $id, string $lang, int $subId = 0): ?string
    {
        if (!Config::writable($type, $field)) {
            return null;
        }
        $db = $app->db();
        if ($field === 'link_rewrite') {
            $path = $app->slugs()->path($type === 'producto' ? 'product' : 'category', $id, $lang);

            return $path === null ? null : Catalog::segment($path);
        }
        if ($type === 'producto') {
            if ($db->value('SELECT id FROM {products} WHERE id = ?', [$id]) === null) {
                return null;
            }
            if ($field === 'legend') {
                if (!self::imageOfProduct($app, $id, $subId)) {
                    return null;
                }

                return (string) $db->value('SELECT alt FROM {media} WHERE id = ?', [$subId]);
            }
            $column = self::PRODUCT_COLUMNS[$field];

            return (string) $db->value('SELECT ' . $db->ident($column) . ' FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$id, $lang]);
        }
        if ($type === 'cms') {
            $isPost = $id >= Catalog::POST_OFFSET;
            $row = $db->row(
                $isPost ? 'SELECT meta_title, meta_description FROM {post_i18n} WHERE post_id = ? AND lang = ?' : 'SELECT meta_title, meta_description FROM {page_i18n} WHERE page_id = ? AND lang = ?',
                [$isPost ? $id - Catalog::POST_OFFSET : $id, $lang]
            );

            return $row === null ? null : (string) ($row[$field] ?? '');
        }

        return null;
    }

    public static function write(App $app, string $type, string $field, int $id, string $lang, int $subId, string $value): bool
    {
        if (!Config::writable($type, $field)) {
            return false;
        }
        if ($field === 'link_rewrite') {
            return self::writeSlug($app, $type === 'producto' ? 'product' : 'category', $id, $lang, $value);
        }
        $proposal = ['lang' => $lang, 'proposed_text' => $value];
        if ($type === 'producto' && $field === 'legend') {
            if (!self::imageOfProduct($app, $id, $subId)) {
                return false;
            }
            $proposal += ['entity' => 'media', 'entity_id' => $subId, 'field' => 'alt'];
        } elseif ($type === 'producto') {
            $proposal += ['entity' => 'product', 'entity_id' => $id, 'field' => self::PRODUCT_COLUMNS[$field]];
        } else {
            $isPost = $id >= Catalog::POST_OFFSET;
            $proposal += ['entity' => $isPost ? 'post' : 'page', 'entity_id' => $isPost ? $id - Catalog::POST_OFFSET : $id, 'field' => $field];
        }
        if ($app->hooks()->apply('ai.apply', false, $proposal) !== true) {
            return false;
        }
        $stored = self::read($app, $type, $field, $id, $lang, $subId);

        // El HTML lo sanea la tienda, así que puede quedar distinto de lo recibido; el texto plano tiene que ser exacto.
        return $stored !== null && (!isset(self::PLAIN[$field]) || $stored === $value);
    }

    private static function imageOfProduct(App $app, int $productId, int $mediaId): bool
    {
        if ($mediaId <= 0) {
            return false;
        }
        $db = $app->db();

        return $db->value('SELECT media_id FROM {product_media} WHERE product_id = ? AND media_id = ?', [$productId, $mediaId]) !== null
            || $db->value('SELECT id FROM {products} WHERE id = ? AND main_media_id = ?', [$productId, $mediaId]) !== null;
    }

    private static function writeSlug(App $app, string $entity, int $id, string $lang, string $value): bool
    {
        $slugs = $app->slugs();
        $old = $slugs->path($entity, $id, $lang);
        if ($old === null || $value === '') {
            return false;
        }
        $parts = explode('/', $old);
        $last = (string) array_pop($parts);
        $dot = strrpos($last, '.');
        $parts[] = $value . ($dot !== false && $dot > 0 ? substr($last, $dot) : '');
        $path = implode('/', $parts);
        if (strlen($path) > 191) {
            return false;
        }
        $taken = $slugs->resolve($lang, $path);
        if ($taken !== null && ($taken['type'] !== $entity || $taken['entity_id'] !== $id)) {
            return false;
        }
        $slugs->set($entity, $id, $lang, $path);
        $tags = [$entity . ':' . $id, 'catalog'];
        if ($entity === 'category') {
            foreach (self::descendants($app, $id) as $child) {
                $current = $slugs->path('category', $child, $lang);
                if ($current !== null && strpos($current, $old . '/') === 0) {
                    $slugs->set('category', $child, $lang, $path . substr($current, strlen($old)));
                    $tags[] = 'category:' . $child;
                }
            }
        }
        $app->invalidate($tags);
        $app->hooks()->fire('admin.resource.saved', $entity === 'product' ? 'products' : 'categories', $id, ['slug' => $value], null);

        return true;
    }

    /** @return int[] */
    private static function descendants(App $app, int $id): array
    {
        $db = $app->db();
        $path = (string) $db->value('SELECT path FROM {categories} WHERE id = ?', [$id]);
        if ($path === '') {
            return [];
        }

        return array_map('intval', $db->column('SELECT id FROM {categories} WHERE path LIKE ? ORDER BY depth, id', [$path . '/%']));
    }
}
