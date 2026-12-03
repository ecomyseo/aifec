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

/**
 * Qué hay que tirar de la caché cuando cambian unos productos concretos: los listados y las páginas («catalog»), esos
 * productos y los que los enseñan como relacionados. Las fichas y tarjetas de los demás, el árbol de categorías y las
 * categorías se quedan (si cambian los recuentos lo dice CategoryAdmin::recount()). Después se vuelve a calentar.
 *
 * Quien cambia muchas cosas a la vez (importar, copiar catálogos, traducir) sigue usando App::invalidate(['catalog']),
 * que lo tira todo.
 */
final class ProductChange
{
    /**
     * @param int[] $ids productos guardados
     */
    public static function saved(App $app, array $ids): void
    {
        $clean = [];
        foreach ($ids as $id) {
            if ((int) $id > 0) {
                $clean[(int) $id] = (int) $id;
            }
        }
        $tags = ['catalog'];
        if ($clean !== []) {
            $params = [];
            $marks = $app->db()->in(array_values($clean), $params);
            $dependents = $app->db()->column('SELECT DISTINCT product_id FROM {product_relations} WHERE related_id IN (' . $marks . ')', $params);
            foreach (array_merge(array_values($clean), array_map('intval', $dependents)) as $id) {
                $tags[] = 'product:' . $id;
            }
        }
        $app->invalidateOnly($tags);
        Warmup::queue($app, array_values($clean));
    }
}
