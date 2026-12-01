<?php
/**
 * AIFEC — PrestaShop sync: productos y combinaciones nuevos.
 *
 * Usa el lector y los escritores del importador, así que un producto nuevo queda igual que los de la primera importación.
 * Nunca trae el catálogo entero por su cuenta: si no hay una primera importación hecha, no hace nada.
 *
 * Una combinación nueva obliga a volver a escribir el producto con los datos del origen (precio incluido); los textos que
 * escribió la IA se vuelven a poner a continuación.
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
use Aifec\Modules\Import\Redactor;

final class NewProducts
{
    /** Segundos que puede durar una pasada; lo que quede sale en la siguiente. */
    private const BUDGET = 90;

    /** Intentos de un producto que falla antes de dejarlo para el día siguiente. */
    private const ATTEMPTS = 3;

    public static function task(App $app): ?string
    {
        return (new self())->run($app);
    }

    public function run(App $app, bool $force = false): string
    {
        // El mismo cerrojo que las existencias: escribir productos y ajustar existencias a la vez daría cantidades erróneas.
        $note = Lock::run($app, 'catalog', function () use ($app, $force): string {
            return $this->look($app, $force);
        });

        return $note === null ? 'Another pass is still running' : $note;
    }

    private function look(App $app, bool $force): string
    {
        $source = new Source($app);
        if (!$force && !$source->on('new_products')) {
            return 'New products are off';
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
        $failed = $this->resting($app);
        $new = [];
        foreach ($this->sourceProducts($source) as $id) {
            if (!isset($products[(string) $id]) && !isset($failed[$id])) {
                $new[] = $id;
            }
        }
        $changed = [];
        $variants = $source->mapped('variants');
        foreach ($this->sourceCombinations($source) as $row) {
            $product = (int) $row['id_product'];
            if (!isset($variants[(string) $row['id_product_attribute']]) && isset($products[(string) $product]) && !isset($failed[$product])) {
                $changed[$product][] = (string) $row['id_product_attribute'];
            }
        }
        if ($new === [] && $changed === []) {
            return 'Nothing new';
        }

        return $this->bring($app, $source, $new, $changed);
    }

    /**
     * @param int[]                $new
     * @param array<int,string[]>  $changed producto => combinaciones que faltan aquí
     */
    private function bring(App $app, Source $source, array $new, array $changed): string
    {
        $import = $app->service('import');
        $reader = new \Aifec\Modules\Import\Readers\PrestaShop\DbReader(
            $import->connections()->openPdo($source->db()),
            $source->config()
        );
        $run = $this->importRun($app, $source);
        $secrets = Redactor::connectionSecrets(['config' => $source->config(), 'db' => $source->db()]);
        $deadline = time() + self::BUDGET;
        $created = 0;
        $updated = 0;
        $errors = 0;

        $previous = $app->silence(true);
        $written = [];
        try {
            $ctx = new Context($app, $import->runs(), $run, $secrets, '');
            $this->dependencies($app, $reader, $ctx);
            $again = $run;
            $again['options']['overwrite_local'] = true;
            $overwrite = new Context($app, $import->runs(), $again, $secrets, '');
            $queue = [];
            foreach ($new as $id) {
                $queue[] = [$id, $ctx, true, []];
            }
            foreach ($changed as $id => $missing) {
                $queue[] = [$id, $overwrite, false, $missing];
            }
            foreach ($queue as [$id, $context, $isNew, $expected]) {
                if (time() >= $deadline) {
                    break;
                }
                try {
                    [$localId, $given] = $this->one($app, $reader, $context, (int) $id);
                    // Escrito queda: sus textos de IA se vuelven a poner aunque le falte alguna combinación.
                    $written[$localId] = $isNew;
                    $isNew ? ++$created : ++$updated;
                    // Una combinación que no llega se cuenta como fallo; si no, el producto se reescribiría sin parar.
                    foreach (array_merge($given, $expected) as $variant) {
                        if ($context->localId('variants', (string) $variant) === null) {
                            throw new \RuntimeException('A combination could not be brought');
                        }
                    }
                    $app->db()->delete('prestashop_sync_failed', ['source_product' => (int) $id]);
                } catch (\Throwable $e) {
                    ++$errors;
                    $this->fail($app, (int) $id, Redactor::scrub($e->getMessage(), $secrets, 191));
                }
            }
        } finally {
            $app->silence($previous);
        }

        // Lo recién escrito trae otra vez la portada, los enlaces y el nombre del origen: se quitan antes de tocar los textos.
        if ($written !== [] && $source->on('tidy')) {
            (new Tidy())->apply($app, $source);
        }
        $texts = new Texts();
        foreach ($written as $localId => $isNew) {
            if ($isNew) {
                $texts->queue($app, (int) $localId);
            } else {
                try {
                    $texts->reapply($app, (int) $localId);
                } catch (\Throwable $e) {
                    $app->log()->exception($e, 'prestashop_sync:texts');
                }
            }
            $app->hooks()->fire('admin.resource.saved', 'products', (int) $localId, [], null);
        }
        // Escribir un producto pone las existencias del origen sin descontar lo vendido aquí: se corrige al momento.
        if ($written !== [] && $source->on('stock')) {
            (new StockSync())->apply($app);
        }

        return sprintf('%d new, %d with new combinations, %d errors', $created, $updated, $errors);
    }

    /**
     * Trae un producto.
     *
     * @return array{0:int,1:string[]} su id de aquí y las combinaciones que dio el origen
     */
    private function one(App $app, \Aifec\Modules\Import\Readers\PrestaShop\DbReader $reader, Context $ctx, int $id): array
    {
        $read = $reader->read('products', (string) ($id - 1), 1);
        $record = $read['records'][0] ?? null;
        if (!is_array($record) || (string) ($record['id'] ?? '') !== (string) $id) {
            throw new \RuntimeException('The source did not give this product');
        }
        $writer = $app->service('import')->registry()->writer('products');
        $ctx->guard(Redactor::secretsOf('products', $record));
        $problems = Neutral::check('products', $record);
        if ($problems !== []) {
            throw new \RuntimeException('The source data is not valid');
        }
        $result = $writer->write($record, $ctx);
        $localId = (int) ($result['id'] ?? 0);
        if ($localId <= 0) {
            throw new \RuntimeException((string) ($result['reason'] ?? '') !== '' ? (string) $result['reason'] : 'The product was not written');
        }
        $writer->link($record, $ctx);
        $given = [];
        foreach (isset($record['variants']) && is_array($record['variants']) ? $record['variants'] : [] as $variant) {
            if (isset($variant['id'])) {
                $given[] = (string) $variant['id'];
            }
        }

        return [$localId, $given];
    }

    /** Las marcas, categorías y atributos que todavía no están. */
    private function dependencies(App $app, \Aifec\Modules\Import\Readers\PrestaShop\DbReader $reader, Context $ctx): void
    {
        foreach (['brands', 'categories', 'attributes'] as $type) {
            $writer = $app->service('import')->registry()->writer($type);
            if ($writer === null || !in_array($type, $reader->types(), true)) {
                continue;
            }
            $added = [];
            $cursor = '';
            do {
                $read = $reader->read($type, $cursor, 200);
                foreach ($read['records'] as $record) {
                    if ($ctx->localId($type, (string) ($record['id'] ?? '')) === null && Neutral::check($type, $record) === []) {
                        $writer->write($record, $ctx);
                        $added[] = $record;
                    }
                }
                $next = $read['next'];
                $more = $next !== null && (string) $next !== '' && (string) $next !== $cursor;
                $cursor = (string) $next;
            } while ($more);
            foreach ($added as $record) {
                $writer->link($record, $ctx);
            }
        }
    }

    /**
     * La ejecución de importación que usa el plugin: una sola, para que sus avisos queden juntos.
     *
     * @return array<string,mixed>
     */
    private function importRun(App $app, Source $source): array
    {
        $runs = $app->service('import')->runs();
        $options = ['keep_urls' => false, 'overwrite_local' => false, 'import_images' => true];
        $id = $app->settings()->int('prestashop_sync.run_id', 0);
        if ($id <= 0 || $runs->find($id) === null) {
            $id = $runs->create(['source' => 'prestashop', 'mode' => 'db', 'source_key' => $source->sourceKey(), 'label' => 'PrestaShop sync', 'options' => $options]);
            $app->settings()->set('prestashop_sync.run_id', $id);
        }

        return ['id' => $id, 'source' => 'prestashop', 'mode' => 'db', 'source_key' => $source->sourceKey(), 'dry_run' => 0, 'options' => $options, 'equivalences' => $this->equivalences($app, $source)];
    }

    /**
     * Las equivalencias que se eligieron en la última importación de este origen.
     *
     * @return array<string,mixed>
     */
    private function equivalences(App $app, Source $source): array
    {
        $json = $app->db()->value(
            "SELECT equivalences FROM {import_runs} WHERE source = 'prestashop' AND source_key = ? AND status = 'done' ORDER BY id DESC LIMIT 1",
            [$source->sourceKey()]
        );
        $decoded = is_string($json) ? json_decode($json, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Productos a la venta en la tienda de origen, los más nuevos primero.
     *
     * @return int[]
     */
    private function sourceProducts(Source $source): array
    {
        $db = $source->database();
        $rows = $db->rows('SELECT id_product FROM ' . Source::table($db, 'product_shop') . ' WHERE id_shop = ? AND active = 1 ORDER BY id_product DESC', [$source->shop()]);

        return array_map(static function (array $row): int {
            return (int) $row['id_product'];
        }, $rows);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function sourceCombinations(Source $source): array
    {
        $db = $source->database();

        return $db->rows(
            'SELECT a.id_product, a.id_product_attribute FROM ' . Source::table($db, 'product_attribute') . ' a JOIN ' . Source::table($db, 'product_attribute_shop') . ' s'
            . ' ON s.id_product_attribute = a.id_product_attribute AND s.id_shop = ? JOIN ' . Source::table($db, 'product_shop') . ' p ON p.id_product = a.id_product AND p.id_shop = ? AND p.active = 1',
            [$source->shop(), $source->shop()]
        );
    }

    /**
     * Lo que ya falló tres veces en el último día.
     *
     * @return array<int,bool>
     */
    private function resting(App $app): array
    {
        $since = gmdate('Y-m-d H:i:s', $app->clock()->now() - 86400);
        $app->db()->run('DELETE FROM {prestashop_sync_failed} WHERE updated_at < ?', [$since]);
        $out = [];
        foreach ($app->db()->column('SELECT source_product FROM {prestashop_sync_failed} WHERE attempts >= ?', [self::ATTEMPTS]) as $id) {
            $out[(int) $id] = true;
        }

        return $out;
    }

    private function fail(App $app, int $id, string $error): void
    {
        $attempts = (int) $app->db()->value('SELECT attempts FROM {prestashop_sync_failed} WHERE source_product = ?', [$id]);
        $app->db()->upsert('prestashop_sync_failed', [
            'source_product' => $id, 'attempts' => $attempts + 1, 'error' => mb_substr($error, 0, 191, 'UTF-8'), 'updated_at' => $app->clock()->sql(),
        ], ['source_product']);
    }
}
