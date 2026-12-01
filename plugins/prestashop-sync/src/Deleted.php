<?php
/**
 * AIFEC — PrestaShop sync: revisión nocturna de lo borrado en la tienda de origen.
 *
 * La pasada de existencias ya retira un producto que desaparece, pero no ve las combinaciones borradas (se quedarían a la
 * venta con la última cantidad) y no toca nada si faltan más de 100 productos de golpe. Esta revisión mira las dos cosas
 * contra las tablas de productos y combinaciones del origen. Nada se borra aquí: se retira o se desactiva.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Admin\ProductAdmin;
use Aifec\Modules\Catalog\Admin\VariantAdmin;

final class Deleted
{
    /** Faltar más de esto Y más de la mitad de lo importado es un error de lectura, no un borrado. */
    private const SUSPICIOUS = 100;

    /** Hora de la tienda desde la que toca la revisión y hora en la que se deja para la noche siguiente. */
    private const FROM_HOUR = 3;
    private const TO_HOUR = 7;

    private const BUSY = 'Another pass is still running';

    /**
     * La tarea se llama cada diez minutos: revisa una vez por noche y, si otra pasada tiene el cerrojo o el origen
     * falla, lo vuelve a intentar a los diez minutos.
     */
    public static function task(App $app): ?string
    {
        $now = (new \DateTimeImmutable('@' . $app->clock()->now()))->setTimezone(new \DateTimeZone($app->site()->timezone()));
        $hour = (int) $now->format('G');
        $today = $now->format('Y-m-d');
        if ($hour < self::FROM_HOUR || $hour >= self::TO_HOUR || $app->settings()->str('prestashop_sync.deleted_on') === $today) {
            return null;
        }
        $note = (new self())->run($app);
        if ($note !== self::BUSY) {
            $app->settings()->set('prestashop_sync.deleted_on', $today);
        }

        return $note;
    }

    public function run(App $app, bool $force = false): string
    {
        $note = Lock::run($app, 'catalog', function () use ($app, $force): string {
            return $this->apply($app, $force);
        });

        return $note ?? self::BUSY;
    }

    private function apply(App $app, bool $force): string
    {
        $source = new Source($app);
        if (!$force && !$source->on('stock')) {
            return 'Stock sync is off';
        }
        if (!$source->configured()) {
            return 'The source database is not set up';
        }
        if ($source->importRunning()) {
            return 'Waiting for the migration to finish';
        }
        $products = $source->mapped('products');
        if ($products === []) {
            return 'Waiting for the first import';
        }
        $variants = $source->mapped('variants');

        $db = $source->database();
        $shop = $source->shop();
        $alive = [];
        foreach ($db->rows('SELECT id_product FROM ' . Source::table($db, 'product_shop') . ' WHERE id_shop = ?', [$shop]) as $row) {
            $alive[(string) (int) $row['id_product']] = true;
        }
        if ($alive === []) {
            throw new \RuntimeException('The source returned no products: check the shop number');
        }
        $combinations = [];
        $combined = [];
        $rows = $db->rows(
            'SELECT a.id_product, a.id_product_attribute FROM ' . Source::table($db, 'product_attribute') . ' a JOIN ' . Source::table($db, 'product_attribute_shop') . ' s'
            . ' ON s.id_product_attribute = a.id_product_attribute AND s.id_shop = ?',
            [$shop]
        );
        foreach ($rows as $row) {
            $combinations[(string) (int) $row['id_product_attribute']] = true;
            $combined[(string) (int) $row['id_product']] = true;
        }

        $goneProducts = $this->gone($products, $alive);
        $goneVariants = $this->gone($variants, $combinations);

        $withdrawn = $this->withdraw($app, $goneProducts);
        $off = $this->switchOff($app, $goneVariants, $goneProducts, $this->localProducts($products, $combined));
        if ($off > 0) {
            // Un producto que se queda sin combinaciones vuelve a tener existencias propias: se traen ya.
            (new StockSync())->apply($app, true);
        }

        return sprintf('%d deleted products withdrawn, %d deleted combinations switched off', $withdrawn, $off);
    }

    /**
     * Lo de aquí cuyos números del origen ya no existen. Con que quede uno, se conserva.
     *
     * @param array<string,int>  $mapped origen => aquí
     * @param array<string,bool> $alive
     *
     * @return array<int,bool> id de aquí => true
     */
    private function gone(array $mapped, array $alive): array
    {
        $gone = [];
        $kept = [];
        foreach ($mapped as $sourceId => $localId) {
            if (isset($alive[(string) $sourceId])) {
                $kept[$localId] = true;
            } else {
                $gone[$localId] = true;
            }
        }
        $gone = array_diff_key($gone, $kept);
        if (count($gone) > self::SUSPICIOUS && count($gone) * 2 > count($mapped)) {
            throw new \RuntimeException('Too much of the catalogue is missing in the source: nothing was changed');
        }

        return $gone;
    }

    /**
     * Los productos de aquí que en el origen siguen teniendo combinaciones.
     *
     * @param array<string,int>  $products
     * @param array<string,bool> $combined
     *
     * @return array<int,bool>
     */
    private function localProducts(array $products, array $combined): array
    {
        $out = [];
        foreach ($products as $sourceId => $localId) {
            if (isset($combined[(string) $sourceId])) {
                $out[$localId] = true;
            }
        }

        return $out;
    }

    /** @param array<int,bool> $gone */
    private function withdraw(App $app, array $gone): int
    {
        $ids = [];
        foreach ($app->db()->column("SELECT id FROM {products} WHERE status = 'published'") as $id) {
            if (isset($gone[(int) $id])) {
                $ids[] = (int) $id;
            }
        }
        if ($ids === []) {
            return 0;
        }
        ProductAdmin::bulkDraft($ids, $app);
        foreach ($ids as $id) {
            $app->hooks()->fire('admin.resource.saved', 'products', $id, [], null);
        }

        return count($ids);
    }

    /**
     * @param array<int,bool> $gone         combinaciones de aquí que ya no están
     * @param array<int,bool> $goneProducts a estos no se les tocan las combinaciones: ya están retirados
     * @param array<int,bool> $stillCombined
     */
    private function switchOff(App $app, array $gone, array $goneProducts, array $stillCombined): int
    {
        $off = 0;
        $touched = [];
        foreach ($app->db()->select('SELECT id, product_id FROM {variants} WHERE active = 1') as $row) {
            $id = (int) $row['id'];
            $productId = (int) $row['product_id'];
            if (!isset($gone[$id]) || isset($goneProducts[$productId])) {
                continue;
            }
            VariantAdmin::deactivate($app, $id);
            $touched[$productId] = true;
            ++$off;
        }
        foreach (array_keys($touched) as $productId) {
            // Si el origen sigue vendiéndolo por combinaciones (las nuevas aún no han llegado), no pasa a venderse sin elegir.
            if (isset($stillCombined[$productId])) {
                $app->invalidate(['product:' . $productId, 'catalog']);
            } else {
                VariantAdmin::refresh($app, $productId);
            }
            $app->hooks()->fire('admin.resource.saved', 'products', $productId, [], null);
        }

        return $off;
    }
}
