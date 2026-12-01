<?php
/**
 * AIFEC — PrestaShop sync: órdenes de consola.
 *
 *   php aifec prestashop:status                 qué está encendido y cómo va cada cosa
 *   php aifec prestashop:configure [...]        datos de la tienda de origen (las claves, por variables de entorno)
 *   php aifec prestashop:stock                  trae las existencias ahora
 *   php aifec prestashop:data                   trae ahora una tanda de precios y datos cambiados
 *   php aifec prestashop:products               trae lo nuevo ahora
 *   php aifec prestashop:texts [--seconds=50]   reescribe textos ahora
 *   php aifec prestashop:queue-texts            apunta los productos y categorías importados para reescribir
 *   php aifec prestashop:load-texts --file=F    publica textos ya escritos (JSON), sin usar la IA de la tienda
 *   php aifec prestashop:tidy [--all]           quita la categoría portada, los enlaces y el nombre del origen
 *   php aifec prestashop:orders                 envía ahora los pedidos pendientes
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Cli\Console;
use Aifec\Kernel\App;
use Plugins\PrestashopSync\DataSync;
use Plugins\PrestashopSync\Deleted;
use Plugins\PrestashopSync\NewProducts;
use Plugins\PrestashopSync\Orders;
use Plugins\PrestashopSync\Source;
use Plugins\PrestashopSync\StockSync;
use Plugins\PrestashopSync\Texts;
use Plugins\PrestashopSync\Tidy;

return [
    'prestashop:tidy' => ['help' => 'Tidies what was imported: prestashop:tidy [--all]', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new Tidy())->run($app, true, !empty($args['all'])));

        return 0;
    }],
    'prestashop:status' => ['help' => 'Shows what the PrestaShop sync is doing', 'run' => static function (App $app, array $args, Console $io): int {
        $source = new Source($app);
        foreach (['stock', 'data', 'new_products', 'tidy', 'rewrite', 'orders'] as $flag) {
            $io->line($flag . ': ' . ($source->on($flag) ? 'on' : 'off'));
        }
        $io->line('source: ' . ($source->configured() ? 'set up' : 'not set up'));
        $io->line('order key: ' . (strlen((string) $app->secret('prestashop_sync.order_key')) >= 32 ? 'set up' : 'not set up'));
        if ($source->configured()) {
            $io->line('imported products: ' . count($source->mapped('products')));
        }
        foreach (['texts' => '{prestashop_sync_texts}', 'orders' => '{prestashop_sync_orders}'] as $name => $table) {
            $parts = [];
            foreach ($app->db()->select('SELECT status, COUNT(*) AS n FROM ' . $table . ' GROUP BY status ORDER BY status') as $row) {
                $parts[] = $row['status'] . ' ' . (int) $row['n'];
            }
            $io->line($name . ': ' . ($parts === [] ? 'none' : implode(', ', $parts)));
        }
        $io->line('products that failed: ' . (int) $app->db()->value('SELECT COUNT(*) FROM {prestashop_sync_failed}'));

        return 0;
    }],
    'prestashop:configure' => [
        'help' => 'Sets the source shop: prestashop:configure [--db-host= --db-port= --db-name= --db-user= --prefix= --shop= --base-url=]; keys in AIFEC_PRESTASHOP_DB_PASSWORD and AIFEC_PRESTASHOP_ORDER_KEY',
        'run' => static function (App $app, array $args, Console $io): int {
            $saved = [];
            foreach (['db-host' => 'db_host', 'db-port' => 'db_port', 'db-name' => 'db_name', 'db-user' => 'db_user', 'prefix' => 'prefix', 'shop' => 'shop', 'base-url' => 'base_url'] as $option => $setting) {
                if (isset($args[$option]) && is_string($args[$option]) && $args[$option] !== '') {
                    $app->settings()->set('prestashop_sync.' . $setting, in_array($setting, ['db_port', 'shop'], true) ? (int) $args[$option] : $args[$option]);
                    $saved[] = $setting;
                }
            }
            $password = (string) getenv('AIFEC_PRESTASHOP_DB_PASSWORD');
            if ($password !== '') {
                $app->setSecret('prestashop_sync.db_password', $password);
                $saved[] = 'db_password';
            }
            $key = (string) getenv('AIFEC_PRESTASHOP_ORDER_KEY');
            if ($key !== '') {
                if (strlen($key) < 32) {
                    $io->error('The order key needs at least 32 characters');

                    return 1;
                }
                $app->setSecret('prestashop_sync.order_key', $key);
                $saved[] = 'order_key';
            }
            $io->line('saved: ' . ($saved === [] ? 'nothing' : implode(', ', $saved)));

            return 0;
        },
    ],
    'prestashop:stock' => ['help' => 'Brings the stock from the source shop now', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new StockSync())->run($app, true));

        return 0;
    }],
    'prestashop:data' => ['help' => 'Brings a batch of changed prices and data now', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new DataSync())->run($app, true));

        return 0;
    }],
    'prestashop:deleted' => ['help' => 'Withdraws now what has been deleted in the source shop', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new Deleted())->run($app, true));

        return 0;
    }],
    'prestashop:products' => ['help' => 'Brings the new products and combinations now', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new NewProducts())->run($app, true));

        return 0;
    }],
    'prestashop:texts' => ['help' => 'Rewrites product texts with AI now: prestashop:texts [--seconds=50]', 'run' => static function (App $app, array $args, Console $io): int {
        $seconds = isset($args['seconds']) && is_string($args['seconds']) && ctype_digit($args['seconds']) ? max(1, min(800, (int) $args['seconds'])) : 50;
        $io->line((new Texts())->run($app, true, $seconds));

        return 0;
    }],
    'prestashop:queue-texts' => ['help' => 'Queues every imported product and category for rewriting','run' => static function (App $app, array $args, Console $io): int {
        $texts = new Texts();
        $total = 0;
        do {
            $added = $texts->queueMissing($app, 1000);
            $total += $added;
        } while ($added > 0);
        $io->line('queued: ' . $total);

        return 0;
    }],
    'prestashop:load-texts' => ['help' => 'Publishes texts written elsewhere: prestashop:load-texts --file=texts.json', 'run' => static function (App $app, array $args, Console $io): int {
        $file = isset($args['file']) && is_string($args['file']) ? $args['file'] : '';
        $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($rows)) {
            $io->error('Give a readable JSON file with --file=');

            return 1;
        }
        $texts = new Texts();
        $loaded = $failed = 0;
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $entity = (string) ($row['entity'] ?? '');
            $id = (int) ($row['id'] ?? 0);
            try {
                $texts->load($app, $entity, $id, $row);
                ++$loaded;
            } catch (\Throwable $exception) {
                ++$failed;
                $io->error($entity . ' ' . $id . ': ' . $exception->getMessage());
            }
        }
        $io->line('loaded: ' . $loaded . ', failed: ' . $failed);

        return $failed === 0 ? 0 : 1;
    }],
    'prestashop:orders' => ['help' => 'Sends the pending orders to the source shop now', 'run' => static function (App $app, array $args, Console $io): int {
        $io->line((new Orders())->push($app, true));

        return 0;
    }],
];
