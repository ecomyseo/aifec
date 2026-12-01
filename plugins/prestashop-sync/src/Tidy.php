<?php
/**
 * AIFEC — PrestaShop sync: ordena lo traído de la tienda de origen.
 *
 * Quita la categoría portada de PrestaShop («Inicio») del árbol, las direcciones y las migas, quita los enlaces de las
 * descripciones (el texto se queda) y el nombre de la tienda de origen de los textos para buscadores. Solo repasa lo que
 * la importación ha escrito desde la pasada anterior: lo que se corrija después en el panel no se vuelve a tocar.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Maintenance;

final class Tidy
{
    private const CHUNK = 300;

    public static function task(App $app): ?string
    {
        return (new self())->run($app);
    }

    public function run(App $app, bool $force = false, bool $all = false): string
    {
        // El mismo cerrojo que los productos nuevos: no se mueven categorías mientras se están escribiendo.
        $note = Lock::run($app, 'catalog', function () use ($app, $force, $all): string {
            $source = new Source($app);
            if (!$force && !$source->on('tidy')) {
                return 'Tidying is off';
            }
            if (!$source->configured()) {
                return 'The source database is not set up';
            }
            if ($source->importRunning()) {
                return 'Waiting for the migration to finish';
            }

            return $this->apply($app, $source, $all);
        });

        return $note === null ? 'Another pass is still running' : $note;
    }

    /** Sin cerrojo ni comprobaciones: para quien ya está dentro del cerrojo del catálogo. */
    public function apply(App $app, Source $source, bool $all = false): string
    {
        $since = $all ? '' : $source->setting('tidied_at');
        $started = $app->clock()->sql();
        $moved = $this->flatten($app, $source);
        $pattern = $source->namePattern();
        $categories = $this->clean($app, $source, 'categories', ['description'], $since, $pattern);
        $products = $this->clean($app, $source, 'products', ['summary', 'description'], $since, $pattern);
        $app->settings()->set('prestashop_sync.tidied_at', $started);
        if ($moved + $categories + $products > 0) {
            $app->invalidate(['catalog']);
        }

        return sprintf('%d categories moved to the top, %d category texts and %d product texts cleaned', $moved, $categories, $products);
    }

    /** Quita los enlaces y deja su texto. */
    public static function unlink(string $html): string
    {
        $clean = preg_replace('#</?a(?=[\s/>])(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>#i', '', $html);

        // Si la expresión falla no se pierde el texto.
        return $clean === null ? $html : $clean;
    }

    /**
     * Un texto para buscadores sin el nombre de la tienda de origen: se corta la coletilla («… | Tienda») y, si el nombre
     * va en medio de la frase, el texto se deja vacío y la tienda compone el suyo.
     */
    public static function meta(string $text, ?string $pattern): string
    {
        if ($pattern === null || preg_match('#' . $pattern . '#iu', $text) !== 1) {
            return $text;
        }
        $cut = preg_replace('#\s*(?:\||-|–|—|\sl)\s*' . $pattern . '(?:\.[a-z]{2,4})?\s*$#iu', '', $text);

        return $cut !== null && preg_match('#' . $pattern . '#iu', $cut) !== 1 ? trim($cut) : '';
    }

    /**
     * @param string[] $htmlFields
     */
    private function clean(App $app, Source $source, string $type, array $htmlFields, string $since, ?string $pattern): int
    {
        $db = $app->db();
        [$table, $column] = $type === 'products' ? ['product_i18n', 'product_id'] : ['category_i18n', 'category_id'];
        $ids = $db->column(
            "SELECT DISTINCT local_id FROM {import_map} WHERE source = 'prestashop' AND source_key = ? AND type = ? AND written_at >= ? ORDER BY local_id",
            [$source->sourceKey(), $type, $since === '' ? '1970-01-01 00:00:00' : $since]
        );
        $fields = array_merge($htmlFields, ['meta_title', 'meta_description']);
        $changed = 0;
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '?'));
            $rows = $db->select('SELECT ' . $column . ', lang, ' . implode(', ', $fields) . ' FROM {' . $table . '} WHERE ' . $column . ' IN (' . $marks . ')', array_values($chunk));
            foreach ($rows as $row) {
                $set = [];
                foreach ($fields as $field) {
                    $old = (string) $row[$field];
                    $new = in_array($field, $htmlFields, true) ? self::unlink($old) : self::meta($old, $pattern);
                    if ($new !== $old) {
                        $set[$field] = $new === '' ? null : $new;
                    }
                }
                if ($set !== []) {
                    $type === 'products'
                        ? Maintenance::productTexts($app, (int) $row[$column], (string) $row['lang'], $set)
                        : Maintenance::categoryTexts($app, (int) $row[$column], (string) $row['lang'], $set);
                    ++$changed;
                }
            }
        }

        return $changed;
    }

    /** Las categorías que cuelgan de la portada de PrestaShop pasan a ser las principales. */
    private function flatten(App $app, Source $source): int
    {
        $root = $source->rootCategory();

        return $root === null ? 0 : Maintenance::promoteChildren($app, $root);
    }
}
