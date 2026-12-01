<?php
/**
 * AIFEC — PrestaShop sync: precios y datos de los productos que ya están.
 *
 * De cada producto importado se guarda una firma de sus datos comerciales en la tienda de origen: precio, coste, ofertas,
 * referencias, códigos de barras, medidas, marca, impuesto, categorías, fotos y combinaciones. Cuando la firma cambia, el
 * producto se vuelve a leer y se escribe con «data_only», que no toca nombres, descripciones, textos para buscadores,
 * direcciones, estado ni existencias.
 *
 * La firma se calcula aquí y no en la base de datos del origen: no depende de la fecha de modificación, que en PrestaShop no
 * cambia con una oferta nueva o una foto.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\PrestashopSync;

use Aifec\Kernel\App;
use Aifec\Modules\Import\Context;
use Aifec\Modules\Import\Neutral;
use Aifec\Modules\Import\Readers\PrestaShop\Database;
use Aifec\Modules\Import\Redactor;

final class DataSync
{
    /** Segundos que puede durar una pasada: las existencias esperan mientras tanto. Lo que quede sale en la siguiente. */
    private const BUDGET = 45;

    /** Intentos de un producto que falla antes de dejarlo para el día siguiente. */
    private const ATTEMPTS = 3;

    private const CHUNK = 500;

    private const PRODUCT = ['price', 'wholesale_price', 'id_tax_rules_group', 'id_category_default', 'on_sale', 'reference', 'ean13', 'upc', 'isbn', 'mpn',
        'weight', 'width', 'height', 'depth', 'id_manufacturer', 'ecotax', 'unit_price', 'unit_price_ratio', 'unity'];

    private const COMBINATION = ['id_product_attribute', 'reference', 'ean13', 'upc', 'isbn', 'mpn', 'price', 'wholesale_price', 'weight', 'ecotax'];

    private const OFFER = ['id_product_attribute', 'id_group', 'id_country', 'id_currency', 'id_customer', 'from_quantity', 'price', 'reduction',
        'reduction_type', 'reduction_tax', 'from', 'to'];

    public static function task(App $app): ?string
    {
        return (new self())->run($app);
    }

    public function run(App $app, bool $force = false): string
    {
        // El mismo cerrojo que las existencias y las novedades: dos escrituras del catálogo a la vez no.
        $note = Lock::run($app, 'catalog', function () use ($app, $force): string {
            return $this->apply($app, $force);
        });

        return $note ?? 'Another pass is still running';
    }

    private function apply(App $app, bool $force): string
    {
        $source = new Source($app);
        if (!$force && !$source->on('data')) {
            return 'Data sync is off';
        }
        if (!$source->configured()) {
            return 'The source database is not set up';
        }
        if ($source->importRunning()) {
            return 'Waiting for the migration to finish';
        }
        $mapped = $source->mapped('products');
        if ($mapped === []) {
            return 'Waiting for the first import';
        }
        $changed = $this->changed($app, $source, $mapped);
        if ($changed === []) {
            return 'No data changes';
        }

        return $this->bring($app, $source, $changed);
    }

    /**
     * Los productos cuya firma no es la guardada.
     *
     * @param array<string,int> $mapped origen => aquí
     *
     * @return array<int,string> producto del origen => firma nueva
     */
    private function changed(App $app, Source $source, array $mapped): array
    {
        // Lo que aquí ya no existe no se vuelve a crear.
        $here = array_flip(array_map('intval', $app->db()->column('SELECT id FROM {products}')));
        $known = [];
        foreach ($app->db()->select('SELECT source_product, signature, attempts, updated_at FROM {prestashop_sync_data}') as $row) {
            $known[(int) $row['source_product']] = $row;
        }
        $ids = [];
        foreach ($mapped as $sourceId => $localId) {
            if (isset($here[$localId])) {
                $ids[] = (int) $sourceId;
            }
        }
        sort($ids);

        $since = gmdate('Y-m-d H:i:s', $app->clock()->now() - 86400);
        $now = (new \DateTimeImmutable('@' . $app->clock()->now()))->setTimezone(new \DateTimeZone($app->site()->timezone()))->format('Y-m-d H:i:s');
        $db = $source->database();
        $changed = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach ($this->signatures($db, $source->shop(), $chunk, $now) as $id => $signature) {
                $row = $known[$id] ?? null;
                if ($row !== null && (string) $row['signature'] === $signature) {
                    continue;
                }
                if ($row !== null && (int) $row['attempts'] >= self::ATTEMPTS && (string) $row['updated_at'] >= $since) {
                    continue;
                }
                $changed[$id] = $signature;
            }
        }

        return $changed;
    }

    /**
     * @param int[] $ids
     *
     * @return array<int,string> solo los que siguen en la tienda de origen
     */
    private function signatures(Database $db, int $shop, array $ids, string $now): array
    {
        $in = $db->marks(count($ids));
        $data = [];
        $rows = $db->rows(
            'SELECT p.id_product AS pid, p.*, s.* FROM ' . Source::table($db, 'product') . ' p JOIN ' . Source::table($db, 'product_shop') . ' s'
            . ' ON s.id_product = p.id_product AND s.id_shop = ? WHERE p.id_product IN (' . $in . ')',
            array_merge([$shop], $ids)
        );
        foreach ($rows as $row) {
            $data[(int) $row['pid']] = [$this->pick($row, self::PRODUCT)];
        }

        if ($db->tableExists('product_attribute') && $db->tableExists('product_attribute_shop')) {
            $combinations = $db->rows(
                'SELECT a.id_product AS pid, a.*, s.* FROM ' . Source::table($db, 'product_attribute') . ' a JOIN ' . Source::table($db, 'product_attribute_shop') . ' s'
                . ' ON s.id_product_attribute = a.id_product_attribute AND s.id_shop = ? WHERE a.id_product IN (' . $in . ') ORDER BY a.id_product_attribute',
                array_merge([$shop], $ids)
            );
            $this->add($data, $combinations, 'combination', self::COMBINATION);
            foreach (['product_attribute_combination' => 'id_attribute', 'product_attribute_image' => 'id_image'] as $table => $column) {
                if ($db->tableExists($table)) {
                    $this->add($data, $db->rows(
                        'SELECT a.id_product AS pid, x.id_product_attribute, x.' . $column . ' FROM ' . Source::table($db, $table) . ' x JOIN ' . Source::table($db, 'product_attribute') . ' a'
                        . ' ON a.id_product_attribute = x.id_product_attribute WHERE a.id_product IN (' . $in . ') ORDER BY x.id_product_attribute, x.' . $column,
                        $ids
                    ), $table, ['id_product_attribute', $column]);
                }
            }
        }

        if ($db->tableExists('specific_price')) {
            $offers = $db->rows(
                'SELECT * FROM ' . Source::table($db, 'specific_price') . ' WHERE id_cart = 0 AND (id_shop = 0 OR id_shop = ?) AND id_product IN (' . $in . ')'
                . ' ORDER BY id_product, id_specific_price',
                array_merge([$shop], $ids)
            );
            foreach ($offers as $row) {
                $id = (int) $row['id_product'];
                if (!isset($data[$id])) {
                    continue;
                }
                // Al empezar o terminar una oferta la fila no cambia: se apunta en qué momento está.
                $from = (string) ($row['from'] ?? '');
                $to = (string) ($row['to'] ?? '');
                $data[$id][] = ['offer', $this->pick($row, self::OFFER), $from > $now, $to !== '' && strpos($to, '0000') !== 0 && $to < $now];
            }
        }

        if ($db->tableExists('category_product')) {
            $this->add($data, $db->rows(
                'SELECT id_product AS pid, id_category FROM ' . Source::table($db, 'category_product') . ' WHERE id_product IN (' . $in . ') ORDER BY id_product, id_category',
                $ids
            ), 'category', ['id_category']);
        }

        if ($db->tableExists('image')) {
            $this->add($data, $db->rows(
                'SELECT id_product AS pid, id_image, position, cover FROM ' . Source::table($db, 'image') . ' WHERE id_product IN (' . $in . ') ORDER BY id_product, id_image',
                $ids
            ), 'image', ['id_image', 'position', 'cover']);
            if ($db->tableExists('image_shop')) {
                $this->add($data, $db->rows(
                    'SELECT i.id_product AS pid, i.id_image, s.cover FROM ' . Source::table($db, 'image') . ' i JOIN ' . Source::table($db, 'image_shop') . ' s'
                    . ' ON s.id_image = i.id_image AND s.id_shop = ? WHERE i.id_product IN (' . $in . ') ORDER BY i.id_product, i.id_image',
                    array_merge([$shop], $ids)
                ), 'image_shop', ['id_image', 'cover']);
            }
        }

        $out = [];
        foreach ($data as $id => $parts) {
            $out[$id] = md5(serialize($parts));
        }

        return $out;
    }

    /**
     * @param array<int,array<int,mixed>>    $data
     * @param array<int,array<string,mixed>> $rows con el producto en «pid»
     * @param string[]                       $columns
     */
    private function add(array &$data, array $rows, string $kind, array $columns): void
    {
        foreach ($rows as $row) {
            $id = (int) $row['pid'];
            if (isset($data[$id])) {
                $data[$id][] = [$kind, $this->pick($row, $columns)];
            }
        }
    }

    /**
     * @param array<string,mixed> $row
     * @param string[]            $columns las que no existan en esta versión se saltan
     *
     * @return array<string,string>
     */
    private function pick(array $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            if (array_key_exists($column, $row)) {
                $out[$column] = (string) $row[$column];
            }
        }

        return $out;
    }

    /** @param array<int,string> $changed */
    private function bring(App $app, Source $source, array $changed): string
    {
        $import = $app->service('import');
        $reader = new \Aifec\Modules\Import\Readers\PrestaShop\DbReader(
            $import->connections()->openPdo($source->db()),
            $source->config()
        );
        $products = new NewProducts();
        $run = $products->importRun($app, $source);
        $run['options']['overwrite_local'] = true;
        $run['options']['data_only'] = true;
        $secrets = Redactor::connectionSecrets(['config' => $source->config(), 'db' => $source->db()]);
        $writer = $import->registry()->writer('products');
        $written = [];
        $same = 0;
        $errors = 0;

        $previous = $app->silence(true);
        try {
            $ctx = new Context($app, $import->runs(), $run, $secrets, '');
            $products->dependencies($app, $reader, $ctx);
            $deadline = time() + self::BUDGET;
            foreach ($changed as $id => $signature) {
                if (time() >= $deadline) {
                    break;
                }
                try {
                    $read = $reader->read('products', (string) ($id - 1), 1);
                    $record = $read['records'][0] ?? null;
                    if (!is_array($record) || (string) ($record['id'] ?? '') !== (string) $id) {
                        throw new \RuntimeException('The source did not give this product');
                    }
                    $ctx->guard(Redactor::secretsOf('products', $record));
                    if (Neutral::check('products', $record) !== []) {
                        throw new \RuntimeException('The source data is not valid');
                    }
                    $result = $writer->write($record, $ctx);
                    $localId = (int) ($result['id'] ?? 0);
                    if ($localId <= 0) {
                        throw new \RuntimeException((string) ($result['reason'] ?? '') !== '' ? (string) $result['reason'] : 'The product was not written');
                    }
                    if ($result['result'] === $writer::UNCHANGED) {
                        ++$same;
                    } else {
                        $written[] = $localId;
                    }
                    $this->remember($app, $id, $signature, 0);
                } catch (\Throwable $e) {
                    ++$errors;
                    // La firma vieja se queda: el producto sigue pendiente.
                    $row = $app->db()->row('SELECT signature, attempts FROM {prestashop_sync_data} WHERE source_product = ?', [$id]);
                    $this->remember($app, $id, (string) ($row['signature'] ?? ''), (int) ($row['attempts'] ?? 0) + 1);
                    $app->log()->exception(new \RuntimeException('Product ' . $id . ': ' . Redactor::scrub($e->getMessage(), $secrets, 191)), 'prestashop_sync:data');
                }
            }
        } finally {
            $app->silence($previous);
        }

        if ($written !== []) {
            // Escribir el producto devuelve la categoría de portada del origen: se ordena como con lo nuevo.
            if ($source->on('tidy')) {
                (new Tidy())->apply($app, $source);
            }
            foreach ($written as $localId) {
                $app->hooks()->fire('admin.resource.saved', 'products', $localId, [], null);
            }
            // Las combinaciones recién creadas traen las existencias del origen sin descontar lo vendido aquí.
            if ($source->on('stock')) {
                (new StockSync())->apply($app);
            }
        }

        return sprintf('%d updated, %d unchanged, %d errors, %d left', count($written), $same, $errors, count($changed) - count($written) - $same - $errors);
    }

    private function remember(App $app, int $id, string $signature, int $attempts): void
    {
        $app->db()->upsert('prestashop_sync_data', [
            'source_product' => $id, 'signature' => $signature, 'attempts' => $attempts, 'updated_at' => $app->clock()->sql(),
        ], ['source_product']);
    }
}
