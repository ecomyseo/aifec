<?php
/**
 * AIFEC — PrestaShop sync: existencias y publicación.
 *
 * El origen manda. Cada pasada deja aquí la cantidad del origen MENOS lo vendido aquí que el origen todavía no sabe
 * (pedidos que retienen existencias y no están apuntados allí).
 *
 * El orden de las lecturas importa y no se cambia: primero lo de aquí, después lo pendiente y por último el origen. Como el
 * ajuste es relativo (delta), lo que se venda entre medias se conserva, y cualquier cruce deja de menos, nunca de más.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Admin\ProductAdmin;
use Aifec\Modules\Catalog\Stock;
use Aifec\Modules\Orders\OrderLog;
use Aifec\Modules\Orders\OrderStock;

final class StockSync
{
    /** Los pedidos sin apuntar en el origen que se siguen descontando. */
    private const PENDING_DAYS = 60;

    /** Como mucho, estos productos se retiran por haber desaparecido del origen en una pasada. */
    private const MAX_GONE = 100;

    public static function task(App $app): ?string
    {
        return (new self())->run($app);
    }

    public function run(App $app, bool $force = false): string
    {
        $note = Lock::run($app, 'catalog', function () use ($app, $force): string {
            return $this->apply($app, $force);
        });

        return $note === null ? 'Another pass is still running' : $note;
    }

    /** La pasada en sí. Quien la llame tiene que tener puesto el cerrojo «catalog». */
    public function apply(App $app, bool $force = false): string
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
        $db = $app->db();

        // 1) Lo de aquí.
        $local = [];
        foreach ($db->select('SELECT id, stock, has_variants, status FROM {products}') as $row) {
            $local[(int) $row['id']] = $row;
        }
        $localVariants = [];
        foreach ($db->select('SELECT id, product_id, stock FROM {variants}') as $row) {
            $localVariants[(int) $row['id']] = $row;
        }
        // 2) Lo vendido que el origen no sabe.
        $pending = $this->pending($app);
        // 3) El origen.
        $rows = $this->sourceRows($source);
        if ($rows === []) {
            throw new \RuntimeException('The source returned no stock rows: check the shop number');
        }

        $snapshot = [];
        foreach ($db->select('SELECT source_product, source_variant, qty, active FROM {prestashop_sync_stock}') as $row) {
            $snapshot[$row['source_product'] . '-' . $row['source_variant']] = [(int) $row['qty'], (int) $row['active']];
        }
        $active = [];
        foreach ($rows as $row) {
            $active[(int) $row['id_product']] = (int) $row['active'];
        }

        $stock = new Stock($app);
        $now = $app->clock()->sql();
        $changed = 0;
        $refused = 0;
        $publish = [];
        $draft = [];
        foreach ($rows as $row) {
            $sourceProduct = (int) $row['id_product'];
            $sourceVariant = (int) $row['id_product_attribute'];
            $qty = (int) $row['quantity'];
            $isActive = (int) $row['active'];
            $productId = 0;
            $variantId = 0;
            $current = 0;
            if ($sourceVariant === 0) {
                $productId = $products[(string) $sourceProduct] ?? 0;
                if (!isset($local[$productId])) {
                    continue;
                }
                $before = $snapshot[$sourceProduct . '-0'] ?? null;
                $published = (string) $local[$productId]['status'] === 'published';
                // Solo se publica o retira cuando el origen cambia: lo que se retire aquí a mano no vuelve solo.
                if ($isActive === 0 && $published && ($before === null || $before[1] === 1)) {
                    $draft[] = $productId;
                } elseif ($isActive === 1 && !$published && $before !== null && $before[1] === 0) {
                    $publish[] = $productId;
                }
                if ((int) $local[$productId]['has_variants'] === 1) {
                    $this->remember($app, $snapshot, $sourceProduct, 0, $qty, $isActive, $now);
                    continue;
                }
                $current = (int) $local[$productId]['stock'];
            } else {
                $variantId = $variants[(string) $sourceVariant] ?? 0;
                if (!isset($localVariants[$variantId])) {
                    continue;
                }
                $productId = (int) $localVariants[$variantId]['product_id'];
                $current = (int) $localVariants[$variantId]['stock'];
            }
            $target = max(0, max(0, $qty) - ($pending[$productId . '-' . $variantId] ?? 0));
            if ($target !== $current) {
                if (!$stock->adjust($productId, $variantId, $target - $current, 'sync', 'prestashop:' . $sourceProduct)) {
                    ++$refused;
                    continue;
                }
                ++$changed;
            }
            $this->remember($app, $snapshot, $sourceProduct, $sourceVariant, $qty, $isActive, $now);
        }

        $gone = $this->gone($products, $local, $active);
        $draft = array_merge($draft, $gone);
        if ($publish !== []) {
            ProductAdmin::bulkPublish($publish, $app);
        }
        if ($draft !== []) {
            ProductAdmin::bulkDraft($draft, $app);
        }
        foreach (array_merge($publish, $draft) as $id) {
            $app->hooks()->fire('admin.resource.saved', 'products', $id, [], null);
        }
        if ($changed > 0) {
            $app->invalidate(['catalog']);
        }

        return sprintf('%d stock changes, %d published, %d withdrawn, %d refused', $changed, count($publish), count($draft), $refused);
    }

    /**
     * Las existencias del origen en la tienda elegida, con compartición por grupo si la hay.
     *
     * @return array<int,array<string,mixed>>
     */
    private function sourceRows(Source $source): array
    {
        $db = $source->database();
        $shop = $source->shop();
        $group = $db->row(
            'SELECT g.id_shop_group, g.share_stock FROM ' . Source::table($db, 'shop') . ' s JOIN ' . Source::table($db, 'shop_group') . ' g ON g.id_shop_group = s.id_shop_group WHERE s.id_shop = ?',
            [$shop]
        );
        if ($group === null) {
            throw new \RuntimeException('The source has no shop ' . $shop);
        }
        $shared = (int) $group['share_stock'] === 1;

        return $db->rows(
            'SELECT sa.id_product, sa.id_product_attribute, sa.quantity, ps.active FROM ' . Source::table($db, 'stock_available') . ' sa JOIN ' . Source::table($db, 'product_shop') . ' ps'
            . ' ON ps.id_product = sa.id_product AND ps.id_shop = ? WHERE sa.id_shop = ? AND sa.id_shop_group = ? ORDER BY sa.id_product, sa.id_product_attribute',
            [$shop, $shared ? 0 : $shop, $shared ? (int) $group['id_shop_group'] : 0]
        );
    }

    /**
     * Unidades vendidas aquí que la tienda de origen todavía no ha descontado.
     *
     * @return array<string,int> «producto-variante» => unidades
     */
    private function pending(App $app): array
    {
        $since = gmdate('Y-m-d H:i:s', $app->clock()->now() - self::PENDING_DAYS * 86400);
        $orders = $app->db()->column(
            'SELECT o.id FROM {orders} o LEFT JOIN {prestashop_sync_orders} s ON s.order_id = o.id'
            . " WHERE o.placed_at >= ? AND o.test = 0 AND o.status <> 'cancelled' AND o.source <> 'import'"
            . " AND (s.status IS NULL OR s.status NOT IN ('sent', 'cancel_pending', 'cancelled'))",
            [$since]
        );
        $held = new OrderStock($app, new OrderLog($app));
        $out = [];
        foreach ($orders as $orderId) {
            if (!$held->held((int) $orderId)) {
                continue;
            }
            $items = $app->db()->select("SELECT product_id, variant_id, qty FROM {order_items} WHERE order_id = ? AND kind = 'product'", [(int) $orderId]);
            foreach ($items as $item) {
                $key = (int) $item['product_id'] . '-' . (int) $item['variant_id'];
                $out[$key] = ($out[$key] ?? 0) + (int) $item['qty'];
            }
        }

        return $out;
    }

    /**
     * Productos importados que ya no están en la tienda de origen. Si faltan demasiados de golpe, no se toca ninguno: es
     * antes un error de lectura que un borrado de verdad.
     *
     * @param array<string,int>                  $products
     * @param array<int,array<string,mixed>>     $local
     * @param array<int,int>                     $active
     *
     * @return int[]
     */
    private function gone(array $products, array $local, array $active): array
    {
        $gone = [];
        foreach ($products as $sourceId => $localId) {
            if (!isset($active[(int) $sourceId]) && isset($local[$localId]) && (string) $local[$localId]['status'] === 'published') {
                $gone[] = $localId;
            }
        }

        return count($gone) > self::MAX_GONE ? [] : $gone;
    }

    /**
     * @param array<string,array{0:int,1:int}> $snapshot
     */
    private function remember(App $app, array $snapshot, int $product, int $variant, int $qty, int $active, string $now): void
    {
        $before = $snapshot[$product . '-' . $variant] ?? null;
        if ($before !== null && $before[0] === $qty && $before[1] === $active) {
            return;
        }
        $app->db()->upsert('prestashop_sync_stock', [
            'source_product' => $product, 'source_variant' => $variant, 'qty' => $qty, 'active' => $active, 'updated_at' => $now,
        ], ['source_product', 'source_variant']);
    }
}
