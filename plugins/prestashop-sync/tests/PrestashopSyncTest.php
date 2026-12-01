<?php
/**
 * AIFEC — PrestaShop sync: pruebas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/modules/orders/tests/FrontKit.php';
require_once dirname(__DIR__, 3) . '/modules/import/tests/fixtures/E2eKit.php';

use Aifec\Ai\AiResult;
use Aifec\Ai\FakeProvider;
use Aifec\Http\FakeHttpClient;
use Aifec\Http\HttpRequest;
use Aifec\Http\HttpResponse;
use Aifec\Kernel\App;
use Plugins\PrestashopSync\DataSync;
use Plugins\PrestashopSync\Deleted;
use Plugins\PrestashopSync\Lock;
use Plugins\PrestashopSync\NewProducts;
use Plugins\PrestashopSync\Orders;
use Plugins\PrestashopSync\Source;
use Plugins\PrestashopSync\StockSync;
use Plugins\PrestashopSync\Texts;
use Plugins\PrestashopSync\Tidy;

const PSS_KEY = 'clave-de-pedidos-de-mentira-0123456789';

if (!function_exists('pssApp')) {
    /** @return array{0:App,1:FakeHttpClient} */
    function pssApp(array $settings = []): array
    {
        $app = aifecOrderApp([
            'settings' => $settings + ['modules.active' => ['plugins', 'orders', 'mail', 'media', 'jobs', 'import', 'ai', 'prestashop-sync']],
            'modules' => ['plugins', 'import', 'ai', 'prestashop-sync'],
        ]);
        $app->migrate(true);
        $app->setSecret('prestashop_sync.order_key', PSS_KEY);
        // La pasarela de pruebas nace en modo de prueba y esos pedidos no se envían: aquí cobra de verdad.
        aifecOrderPayment($app)->test = false;

        // El cliente HTTP de mentira es el que ya trae la aplicación de pruebas.
        return [$app, $app->http()];
    }

    function pssAccept(FakeHttpClient $http): void
    {
        $http->when('POST', 'ecom_aifecpedidos', static function (HttpRequest $request): HttpResponse {
            return new HttpResponse(200, ['content-type' => 'application/json'], '{"ok":true,"ps_order_id":91,"ps_reference":"AIFECREF1"}');
        });
    }

    function pssMap(App $app, string $type, int $source, int $local): void
    {
        $app->db()->insert('import_map', [
            'source' => 'prestashop', 'source_key' => (new Source($app))->sourceKey(), 'type' => $type, 'source_id' => (string) $source,
            'local_id' => $local, 'source_hash' => '', 'run_id' => 0, 'written_at' => $app->clock()->sql(),
        ]);
    }

    function pssOrderRow(App $app, int $orderId): ?array
    {
        return $app->db()->row('SELECT * FROM {prestashop_sync_orders} WHERE order_id = ?', [$orderId]);
    }

    /** Una tienda de origen mínima: la tienda 1 comparte existencias con su grupo. */
    function pssSourcePdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('CREATE TABLE ps_shop (id_shop INTEGER, id_shop_group INTEGER, id_category INTEGER)');
        $pdo->exec('CREATE TABLE ps_shop_group (id_shop_group INTEGER, share_stock INTEGER)');
        $pdo->exec('CREATE TABLE ps_product_shop (id_product INTEGER, id_shop INTEGER, active INTEGER)');
        $pdo->exec('CREATE TABLE ps_stock_available (id_product INTEGER, id_product_attribute INTEGER, id_shop INTEGER, id_shop_group INTEGER, quantity INTEGER)');
        $pdo->exec('INSERT INTO ps_shop VALUES (1, 1, 2)');
        $pdo->exec('INSERT INTO ps_shop_group VALUES (1, 1)');

        return $pdo;
    }

    function pssConnect(App $app, PDO $pdo): void
    {
        $app->service('import')->connections()->setPdoFactory(static function () use ($pdo): PDO {
            return $pdo;
        });
        $app->settings()->set('prestashop_sync.db_name', 'tienda_vieja');
        $app->settings()->set('prestashop_sync.db_user', 'usuario');
        $app->setSecret('prestashop_sync.db_password', 'clave-de-bd-de-mentira');
        $app->settings()->set('prestashop_sync.base_url', 'https://vieja.test');
    }
}

test('Con los interruptores apagados no se hace ni se apunta nada', function (): void {
    [$app, $http] = pssApp();
    $source = new Source($app);
    foreach (['stock', 'data', 'new_products', 'tidy', 'rewrite', 'orders'] as $flag) {
        check(!$source->on($flag), $flag . ' nace apagado');
    }
    same('Stock sync is off', (new StockSync())->run($app), 'existencias apagadas');
    same('Data sync is off', (new DataSync())->run($app), 'precios y datos apagados');
    same('New products are off', (new NewProducts())->run($app), 'novedades apagadas');
    same('Rewriting is off', (new Texts())->run($app), 'textos apagados');
    same('Tidying is off', (new Tidy())->run($app), 'limpieza apagada');
    same('Order registration is off', (new Orders())->push($app), 'pedidos apagados');

    $web = new TestClient($app);
    $product = aifecProduct($app, ['name' => 'Balón', 'price' => 1000, 'stock' => 5, 'status' => 'published']);
    $id = aifecOrderPaid($app, $web, [[$product, 0, 1]]);
    same(null, pssOrderRow($app, $id), 'un pago con la función apagada no se apunta');
    same([], $http->requests, 'no sale nada de la tienda');
});

test('El cerrojo impide dos pasadas a la vez y se suelta aunque falle', function (): void {
    [$app] = pssApp();
    $outer = Lock::run($app, 'catalog', static function () use ($app): string {
        same(null, Lock::run($app, 'catalog', static function (): string {
            return 'no debería';
        }), 'la segunda pasada no entra');

        return 'hecho';
    });
    same('hecho', $outer, 'la primera pasada termina');
    try {
        Lock::run($app, 'catalog', static function (): string {
            throw new RuntimeException('fallo de mentira');
        });
        check(false, 'la excepción sale');
    } catch (RuntimeException $e) {
        same('fallo de mentira', $e->getMessage(), 'sale la excepción del trabajo');
    }
    same('otra', Lock::run($app, 'catalog', static function (): string {
        return 'otra';
    }), 'el cerrojo quedó suelto');
});

test('Un pedido pagado se apunta y se envía firmado, una sola vez', function (): void {
    [$app, $http] = pssApp(['prestashop_sync.orders' => true]);
    pssAccept($http);
    pssConnect($app, pssSourcePdo());
    $web = new TestClient($app);
    $product = aifecProduct($app, ['name' => 'Raqueta X200', 'sku' => 'RAQ-X200', 'price' => 4000, 'stock' => 5, 'status' => 'published']);
    pssMap($app, 'products', 321, $product);
    $id = aifecOrderPaid($app, $web, [[$product, 0, 2]]);

    same('pending', pssOrderRow($app, $id)['status'], 'queda pendiente');
    same([], $http->requests, 'dentro del pago no se llama a nadie');
    same('1 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'se envía');

    same(1, count($http->requests), 'una petición');
    $request = $http->requests[0];
    same(Orders::ENDPOINT, $request->url, 'a la tienda de origen');
    $time = $request->headers['X-Aifec-Timestamp'] ?? $request->headers['x-aifec-timestamp'] ?? '';
    $sign = $request->headers['X-Aifec-Signature'] ?? $request->headers['x-aifec-signature'] ?? '';
    same(hash_hmac('sha256', $time . '.' . $request->body, PSS_KEY), $sign, 'la firma cuadra');
    $payload = json_decode((string) $request->body, true);
    same('create', $payload['action'], 'es un alta');
    same('ana@cliente.test', $payload['customer']['email'], 'correo del cliente');
    same('Ana', $payload['customer']['first_name'], 'nombre');
    same('999345678', $payload['customer']['phone'], 'teléfono');
    same('Calle Mayor 1', $payload['shipping']['line1'], 'dirección de envío');
    $lines = array_values(array_filter($payload['lines'], static function (array $line): bool {
        return $line['kind'] === 'product';
    }));
    same(321, $lines[0]['ps_product'], 'el producto va con su número de la tienda de origen');
    same(2, $lines[0]['qty'], 'cantidad');
    same($payload['totals']['total'], $payload['totals']['net'] + $payload['totals']['tax'], 'los totales cuadran');

    $row = pssOrderRow($app, $id);
    same('sent', $row['status'], 'enviado');
    same(91, (int) $row['ps_order_id'], 'número en PrestaShop');
    same('AIFECREF1', $row['ps_reference'], 'referencia en PrestaShop');
    same('0 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'no se repite');
    same(1, count($http->requests), 'sigue habiendo una sola petición');
});

test('Un envío que falla se reintenta, caduca a las 24 horas y la anulación viaja detrás', function (): void {
    [$app, $http] = pssApp(['prestashop_sync.orders' => true]);
    $http->queue(new HttpResponse(500, [], 'caido'), new HttpResponse(200, [], '{"ok":false,"error":"Product not found"}'));
    pssConnect($app, pssSourcePdo());
    $web = new TestClient($app);
    $product = aifecProduct($app, ['name' => 'Casco', 'price' => 3000, 'stock' => 9, 'status' => 'published']);
    $id = aifecOrderPaid($app, $web, [[$product, 0, 1]]);

    same('0 orders registered, 1 errors, 0 expired', (new Orders())->push($app), 'el servidor falla');
    $row = pssOrderRow($app, $id);
    same('pending', $row['status'], 'sigue pendiente');
    same('The source shop answered 500', $row['error'], 'queda el motivo');
    check($row['next_try_at'] > $app->clock()->sql(), 'el siguiente intento es más tarde');
    same('0 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'antes de su hora no se reintenta');

    $app->db()->update('prestashop_sync_orders', ['next_try_at' => $app->clock()->sql()], ['order_id' => $id]);
    same('0 orders registered, 1 errors, 0 expired', (new Orders())->push($app), 'el origen dice que no');
    same('The source shop answered 200: Product not found', pssOrderRow($app, $id)['error'], 'queda lo que dijo');

    $app->db()->update('prestashop_sync_orders', ['event_at' => gmdate('Y-m-d H:i:s', $app->clock()->now() - 90000)], ['order_id' => $id]);
    same('0 orders registered, 0 errors, 1 expired', (new Orders())->push($app), 'a las 24 horas se deja');
    same('stale', pssOrderRow($app, $id)['status'], 'queda como no entregado');
    same(2, count($http->requests), 'no se insiste más');

    // Anulación de un pedido que sí llegó.
    $app->db()->update('prestashop_sync_orders', ['status' => 'sent', 'error' => null], ['order_id' => $id]);
    (new Orders())->cancelled($app, ['id' => $id]);
    same('cancel_pending', pssOrderRow($app, $id)['status'], 'la anulación queda por enviar');
    $http->queue(new HttpResponse(200, [], '{"ok":true}'));
    same('1 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'se envía la anulación');
    same('cancelled', pssOrderRow($app, $id)['status'], 'anulado en los dos sitios');
    $last = json_decode((string) $http->last()->body, true);
    same('cancel', $last['action'], 'es una anulación');
    check(!isset($last['customer']), 'la anulación no lleva datos personales');
});

test('Un pedido devuelto entero se anula en la tienda de origen; una devolución parcial no viaja', function (): void {
    [$app, $http] = pssApp(['prestashop_sync.orders' => true]);
    pssAccept($http);
    pssConnect($app, pssSourcePdo());
    $web = new TestClient($app);
    $product = aifecProduct($app, ['name' => 'Casco', 'price' => 3000, 'stock' => 9, 'status' => 'published']);
    $id = aifecOrderPaid($app, $web, [[$product, 0, 1]]);
    same('1 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'el pedido llega');
    $total = (int) $app->service('orders')->find($id)['total'];

    $app->service('orders')->refund($id, 100, [], 'parte', false, false);
    same('sent', pssOrderRow($app, $id)['status'], 'una devolución parcial no cambia nada');

    $app->service('orders')->refund($id, $total - 100, [], 'el resto', false, true);
    same('cancel_pending', pssOrderRow($app, $id)['status'], 'la devolución total deja la anulación por enviar');
    same('1 orders registered, 0 errors, 0 expired', (new Orders())->push($app), 'se envía');
    $last = json_decode((string) $http->last()->body, true);
    same('cancel', $last['action'], 'es una anulación');
    same('cancelled', pssOrderRow($app, $id)['status'], 'anulado en los dos sitios');
});

test('Un pedido anulado antes de enviarse no sale, ni los de prueba ni los importados', function (): void {
    [$app, $http] = pssApp(['prestashop_sync.orders' => true]);
    $orders = new Orders();
    $orders->paid($app, ['id' => 1001, 'number' => 'A-1001', 'test' => 0, 'source' => 'web']);
    $orders->cancelled($app, ['id' => 1001]);
    same('cancelled', pssOrderRow($app, 1001)['status'], 'se anula sin avisar fuera');
    $orders->paid($app, ['id' => 1002, 'number' => 'A-1002', 'test' => 1, 'source' => 'web']);
    $orders->paid($app, ['id' => 1003, 'number' => 'A-1003', 'test' => 0, 'source' => 'import']);
    same(null, pssOrderRow($app, 1002), 'un pago de prueba no se apunta');
    same(null, pssOrderRow($app, 1003), 'un pedido importado no se apunta');
    same('0 orders registered, 0 errors, 0 expired', $orders->push($app), 'nada que enviar');
    same([], $http->requests, 'no sale nada');
});

test('Las existencias del origen mandan, descontando lo vendido aquí que el origen no sabe', function (): void {
    [$app] = pssApp(['prestashop_sync.stock' => true]);
    $pdo = pssSourcePdo();
    pssConnect($app, $pdo);
    $web = new TestClient($app);
    $ball = aifecProduct($app, ['name' => 'Balón', 'price' => 1000, 'stock' => 5, 'status' => 'published']);
    $helmet = aifecProduct($app, ['name' => 'Casco', 'price' => 2000, 'stock' => 3, 'status' => 'published']);
    pssMap($app, 'products', 10, $ball);
    pssMap($app, 'products', 11, $helmet);
    $pdo->exec('INSERT INTO ps_product_shop VALUES (10, 1, 1), (11, 1, 1)');
    $pdo->exec('INSERT INTO ps_stock_available VALUES (10, 0, 0, 1, 20), (11, 0, 0, 1, 3)');

    // Dos unidades pagadas aquí y todavía sin apuntar en el origen.
    aifecOrderPaid($app, $web, [[$ball, 0, 2]]);
    same(3, aifecOrderStock($app, $ball), 'la venta descuenta aquí');
    same('1 stock changes, 0 published, 0 withdrawn, 0 refused', (new StockSync())->run($app), 'primera pasada');
    same(18, aifecOrderStock($app, $ball), 'origen menos lo pendiente');
    same(3, aifecOrderStock($app, $helmet), 'lo que no cambia no se toca');
    same('0 stock changes, 0 published, 0 withdrawn, 0 refused', (new StockSync())->run($app), 'repetir no suma dos veces');

    $pdo->exec('UPDATE ps_stock_available SET quantity = 7 WHERE id_product = 11');
    $pdo->exec('UPDATE ps_product_shop SET active = 0 WHERE id_product = 10');
    same('1 stock changes, 0 published, 1 withdrawn, 0 refused', (new StockSync())->run($app), 'cambio y baja');
    same(7, aifecOrderStock($app, $helmet), 'cantidad nueva');
    same('draft', $app->db()->value('SELECT status FROM {products} WHERE id = ?', [$ball]), 'desactivado en el origen: se retira');

    $pdo->exec('UPDATE ps_product_shop SET active = 1 WHERE id_product = 10');
    same('0 stock changes, 1 published, 0 withdrawn, 0 refused', (new StockSync())->run($app), 'vuelve');
    same('published', $app->db()->value('SELECT status FROM {products} WHERE id = ?', [$ball]), 'activado en el origen: se publica');

    $pdo->exec('DELETE FROM ps_stock_available');
    try {
        (new StockSync())->run($app);
        check(false, 'un origen vacío es un error');
    } catch (RuntimeException $e) {
        check(strpos($e->getMessage(), 'no stock rows') !== false, 'lo dice: ' . $e->getMessage());
    }
    same(7, aifecOrderStock($app, $helmet), 'y no pone nada a cero');
});

test('La IA reescribe los textos, y lo que pierde el modelo o nombra la tienda de origen se descarta', function (): void {
    [$app] = pssApp(['prestashop_sync.rewrite' => true, 'ai.enabled' => true, 'ai.economy.provider' => 'fake']);
    $fake = new FakeProvider();
    $app->bind('ai.provider.economy', static function () use ($fake): FakeProvider {
        return $fake;
    });
    pssConnect($app, pssSourcePdo());
    $app->settings()->set('prestashop_sync.base_url', 'https://www.todo-deporte.com');
    $product = aifecProduct($app, ['name' => 'Raqueta Pro X200', 'price' => 4000, 'stock' => 5, 'status' => 'published']);
    pssMap($app, 'products', 321, $product);
    $json = [
        'name' => 'Raqueta de pádel Pro X200', 'summary' => 'Raqueta ligera.', 'description' => ['Primer párrafo.', 'Segundo párrafo.'],
        'meta_title' => 'Raqueta Pro X200', 'meta_description' => 'Raqueta de pádel Pro X200 para jugar a gusto.',
    ];
    $fake->script(new AiResult('', [], $json, 100, 50, 'stop', 'fake-model'));

    same('1 texts rewritten, 0 errors', (new Texts())->run($app), 'se reescribe');
    $text = $app->db()->row('SELECT name, summary, description, meta_title, meta_description FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$product, 'es']);
    same('Raqueta de pádel Pro X200', $text['name'], 'nombre nuevo');
    check(strpos((string) $text['description'], 'Segundo párrafo.') !== false, 'descripción nueva');
    same($json['meta_description'], $text['meta_description'], 'texto para buscadores');
    same('done', $app->db()->value("SELECT status FROM {prestashop_sync_texts} WHERE entity = 'product' AND entity_id = ?", [$product]), 'queda hecho');

    foreach (['Raqueta de pádel' => 'The AI lost a code of the name: X200', 'Raqueta Pro X200 de Todo Deporte' => 'The AI mentioned an address or the source shop'] as $name => $error) {
        $other = aifecProduct($app, ['name' => 'Raqueta Pro X200', 'price' => 4000, 'stock' => 1, 'status' => 'published']);
        pssMap($app, 'products', 1000 + $other, $other);
        $fake->script(new AiResult('', [], ['name' => $name] + $json, 100, 50, 'stop', 'fake-model'));
        same('0 texts rewritten, 1 errors', (new Texts())->run($app), 'respuesta mala');
        same($error, $app->db()->value("SELECT error FROM {prestashop_sync_texts} WHERE entity = 'product' AND entity_id = ?", [$other]), 'motivo');
        same('Raqueta Pro X200', $app->db()->value('SELECT name FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$other, 'es']), 'no se publica');
    }
});

test('Lo nuevo de la tienda de origen entra solo y queda en cola para la IA', function (): void {
    [$app] = e2eApp([], ['modules' => ['import', 'jobs', 'mail', 'customers', 'coupons', 'orders', 'ai', 'cms', 'media', 'catalog', 'tax', 'shipping', 'seo', 'search', 'plugins', 'prestashop-sync'], 'settings' => [
        'modules.active' => ['import', 'jobs', 'mail', 'customers', 'coupons', 'orders', 'ai', 'cms', 'media', 'catalog', 'tax', 'shipping', 'seo', 'search', 'plugins', 'prestashop-sync'],
        'mail.mode' => 'live', 'mail.from_email' => 'tienda@tienda.test', 'prestashop_sync.new_products' => true,
    ]]);
    $app->migrate(true);
    $pdo = e2ePsPdo();
    $pdo->exec('CREATE TABLE ps_shop_group (id_shop_group INTEGER, share_stock INTEGER)');
    $pdo->exec('INSERT INTO ps_shop_group VALUES (1, 0)');
    // El producto 6 llega después de la primera importación.
    $held = [];
    foreach (['product', 'product_shop', 'product_lang'] as $table) {
        $held[$table] = $pdo->query('SELECT * FROM ps_' . $table . ' WHERE id_product = 6')->fetchAll(PDO::FETCH_ASSOC);
        $pdo->exec('DELETE FROM ps_' . $table . ' WHERE id_product = 6');
    }
    $draft = e2ePsDraft($app, $pdo, ['import_images' => false]);
    same('done', e2eRun($app, $draft)['status'], 'primera importación');
    pssConnect($app, $pdo);
    $source = new Source($app);
    check(!isset($source->mapped('products')['6']), 'el producto 6 no está todavía');
    same('Nothing new', (new NewProducts())->run($app), 'sin novedades no hace nada');

    foreach ($held as $table => $rows) {
        foreach ($rows as $row) {
            psInsert($pdo, $table, $row);
        }
    }
    $pdo->exec('UPDATE ps_product_shop SET active = 1 WHERE id_product = 6');
    $pdo->exec('UPDATE ps_product SET active = 1 WHERE id_product = 6');

    same('1 new, 0 with new combinations, 0 errors', (new NewProducts())->run($app), 'entra el nuevo');
    $local = (int) ($source->mapped('products')['6'] ?? 0);
    check($local > 0, 'queda enlazado con el origen');
    same('pending', $app->db()->value("SELECT status FROM {prestashop_sync_texts} WHERE entity = 'product' AND entity_id = ?", [$local]), 'en cola para la IA');
    same('Nothing new', (new NewProducts())->run($app), 'no se trae dos veces');
});

if (!function_exists('pssImported')) {
    /** Una tienda con el catálogo de PrestaShop de las pruebas ya importado. @return array{0:App,1:PDO} */
    function pssImported(array $settings): array
    {
        $modules = ['import', 'jobs', 'mail', 'customers', 'coupons', 'orders', 'ai', 'cms', 'media', 'catalog', 'tax', 'shipping', 'seo', 'search', 'plugins', 'prestashop-sync'];
        [$app] = e2eApp([], ['modules' => $modules, 'settings' => $settings + ['modules.active' => $modules, 'mail.mode' => 'live', 'mail.from_email' => 'tienda@tienda.test']]);
        $app->migrate(true);
        $pdo = e2ePsPdo();
        $pdo->exec('CREATE TABLE ps_shop_group (id_shop_group INTEGER, share_stock INTEGER)');
        $pdo->exec('INSERT INTO ps_shop_group VALUES (1, 0)');
        same('done', e2eRun($app, e2ePsDraft($app, $pdo, ['import_images' => false]))['status'], 'primera importación');
        pssConnect($app, $pdo);

        return [$app, $pdo];
    }

    /** @return array<string,mixed> */
    function pssProduct(App $app, int $id): array
    {
        return [
            'product' => $app->db()->row('SELECT sku, price, compare_price, sale_price, weight, stock, status FROM {products} WHERE id = ?', [$id]),
            'texts' => $app->db()->select('SELECT * FROM {product_i18n} WHERE product_id = ? ORDER BY lang', [$id]),
        ];
    }
}

test('Los precios y datos que cambian en el origen llegan sin tocar textos ni existencias', function (): void {
    [$app, $pdo] = pssImported(['prestashop_sync.data' => true]);
    $source = new Source($app);
    $local = (int) $source->mapped('products')['1'];
    // La primera pasada solo apunta cómo está cada uno.
    $first = (new DataSync())->run($app);
    check(strpos($first, ' 0 errors, 0 left') !== false, 'la primera pasada recorre todo: ' . $first);
    same('No data changes', (new DataSync())->run($app), 'sin cambios no hace nada');

    // Textos propios (los de la IA) y existencias de aquí.
    $app->db()->update('product_i18n', ['name' => 'Nombre escrito aquí', 'description' => '<p>Descripción propia</p>'], ['product_id' => $local]);
    $app->db()->update('products', ['stock' => 77], ['id' => $local]);
    $before = pssProduct($app, $local);
    same('No data changes', (new DataSync())->run($app), 'lo que se cambia aquí no lo despierta');

    // Un nombre o unas existencias nuevas en el origen no cuentan.
    $pdo->exec("UPDATE ps_product_lang SET name = 'Otro nombre del origen' WHERE id_product = 1");
    $pdo->exec('UPDATE ps_stock_available SET quantity = 1234 WHERE id_product = 1');
    same('No data changes', (new DataSync())->run($app), 'ni los textos ni las existencias del origen');

    foreach (['ps_product', 'ps_product_shop'] as $table) {
        $pdo->exec('UPDATE ' . $table . " SET price = '123.450000' WHERE id_product = 1");
    }
    $pdo->exec("UPDATE ps_product SET reference = 'REF-NUEVA' WHERE id_product = 1");
    same('1 updated, 0 unchanged, 0 errors, 0 left', (new DataSync())->run($app), 'precio y referencia cambiados');
    $after = pssProduct($app, $local);
    check($after['product']['price'] !== $before['product']['price'], 'el precio cambia: ' . $after['product']['price']);
    same('REF-NUEVA', $after['product']['sku'], 'la referencia cambia');
    same($before['texts'], $after['texts'], 'nombres, descripciones y direcciones siguen como estaban aquí');
    same($before['product']['stock'], $after['product']['stock'], 'las existencias no se tocan');
    same($before['product']['status'], $after['product']['status'], 'ni el estado');
    same('No data changes', (new DataSync())->run($app), 'no se escribe dos veces');

    // Una oferta no cambia la fecha del producto: se ve igual.
    $columns = $pdo->query('SELECT * FROM ps_specific_price WHERE id_specific_price = 1')->fetch(PDO::FETCH_ASSOC);
    psInsert($pdo, 'specific_price', array_merge($columns, ['id_specific_price' => 90, 'id_product' => 1, 'reduction' => '0.100000']));
    same('1 updated, 0 unchanged, 0 errors, 0 left', (new DataSync())->run($app), 'la oferta nueva');
    check((string) pssProduct($app, $local)['product']['sale_price'] !== (string) $after['product']['sale_price'], 'queda la oferta puesta');
    same($before['texts'], pssProduct($app, $local)['texts'], 'los textos siguen');
});

test('Una combinación nueva del origen entra sin pisar los textos de aquí', function (): void {
    [$app, $pdo] = pssImported(['prestashop_sync.new_products' => true]);
    $source = new Source($app);
    $row = $pdo->query('SELECT * FROM ps_product_attribute ORDER BY id_product_attribute LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $local = (int) $source->mapped('products')[(string) $row['id_product']];
    $app->db()->update('product_i18n', ['name' => 'Nombre escrito aquí', 'description' => '<p>Descripción propia</p>'], ['product_id' => $local]);
    $before = pssProduct($app, $local);
    $count = (int) $app->db()->value('SELECT COUNT(*) FROM {variants} WHERE product_id = ?', [$local]);

    $copy = array_merge($row, ['id_product_attribute' => 900, 'reference' => 'COMB-900', 'default_on' => null]);
    psInsert($pdo, 'product_attribute', $copy);
    $shop = $pdo->query('SELECT * FROM ps_product_attribute_shop WHERE id_product_attribute = ' . (int) $row['id_product_attribute'] . ' AND id_shop = 1')->fetch(PDO::FETCH_ASSOC);
    psInsert($pdo, 'product_attribute_shop', array_merge($shop, ['id_product_attribute' => 900, 'reference' => 'COMB-900', 'default_on' => null]));
    // Otra mezcla de valores: dos combinaciones iguales serían la misma.
    $other = (int) $pdo->query('SELECT MAX(id_attribute) FROM ps_attribute')->fetchColumn();
    psInsert($pdo, 'product_attribute_combination', ['id_attribute' => $other, 'id_product_attribute' => 900]);

    same('0 new, 1 with new combinations, 0 errors', (new NewProducts())->run($app), 'entra la combinación');
    same($count + 1, (int) $app->db()->value('SELECT COUNT(*) FROM {variants} WHERE product_id = ?', [$local]), 'una más');
    same($before['texts'], pssProduct($app, $local)['texts'], 'los textos de aquí no se pisan');
});

test('Los enlaces se quitan dejando su texto, y el nombre del origen sale de los textos para buscadores', function (): void {
    [$app] = pssApp();
    $app->settings()->set('prestashop_sync.base_url', 'https://www.todo-deporte.com');
    $shop = (new Source($app))->namePattern();
    same(
        'los <strong>Magnussen M10</strong>, un',
        Tidy::unlink('los <strong><a href="https://www.todo-deporte.com/auriculares/m10">Magnussen M10</a></strong>, un'),
        'enlace fuera, texto dentro'
    );
    same('uno dos <abbr title="a">tres</abbr>', Tidy::unlink('<A title="x > y" href=\'#\'>uno</A> dos <abbr title="a">tres</abbr>'), 'con comillas dentro y sin tocar otras etiquetas');
    same('<img src="https://www.todo-deporte.com/img/1.jpg">', Tidy::unlink('<img src="https://www.todo-deporte.com/img/1.jpg">'), 'las fotos se quedan');
    foreach (['Electrónica | Todo Deporte', 'Electrónica - todo-deporte.com', 'Electrónica l Todo Deporte', 'Electrónica | TodoDeporte.es'] as $meta) {
        same('Electrónica', Tidy::meta($meta, $shop), 'coletilla fuera: ' . $meta);
    }
    same('', Tidy::meta('Compra en Todo Deporte los mejores auriculares', $shop), 'en medio de la frase: se deja vacío');
    same('Todo para el deporte', Tidy::meta('Todo para el deporte', $shop), 'lo que no nombra la tienda no se toca');
});

test('La portada del origen sale del árbol y de las migas, y se limpia solo lo recién importado', function (): void {
    [$app] = pssApp(['prestashop_sync.tidy' => true]);
    pssConnect($app, pssSourcePdo());
    $app->settings()->set('prestashop_sync.base_url', 'https://www.todo-deporte.com');
    $link = '<p>Los <a href="https://www.todo-deporte.com/x">auriculares</a> de siempre</p>';
    $root = aifecCategory($app, 'Inicio');
    $child = aifecCategory($app, 'Electrónica', $root, ['description' => $link]);
    $grand = aifecCategory($app, 'Auriculares', $child);
    pssMap($app, 'categories', 2, $root);
    pssMap($app, 'categories', 11, $child);
    pssMap($app, 'categories', 12, $grand);
    $product = aifecProduct($app, ['name' => 'Auriculares M10', 'price' => 1000, 'stock' => 5, 'status' => 'published', 'categories' => [$root, $child]]);
    $alone = aifecProduct($app, ['name' => 'Cinta', 'price' => 500, 'stock' => 5, 'status' => 'published', 'categories' => [$root]]);
    $own = aifecProduct($app, ['name' => 'Propio', 'price' => 500, 'stock' => 5, 'status' => 'published', 'categories' => [$child]]);
    pssMap($app, 'products', 10, $product);
    pssMap($app, 'products', 11, $alone);
    $db = $app->db();
    $db->update('product_i18n', ['description' => $link, 'meta_title' => 'Auriculares M10 | todo-deporte.com', 'meta_description' => 'Compra en Todo Deporte tus auriculares'], ['product_id' => $product]);
    $db->update('product_i18n', ['description' => $link], ['product_id' => $own]);
    $db->update('category_i18n', ['meta_title' => 'Electrónica | Todo Deporte'], ['category_id' => $child]);

    same('1 categories moved to the top, 1 category texts and 1 product texts cleaned', (new Tidy())->run($app), 'primera pasada');

    $moved = $db->row('SELECT parent_id, path, depth FROM {categories} WHERE id = ?', [$child]);
    check($moved['parent_id'] === null, 'la hija pasa a ser principal');
    same((string) $child, $moved['path'], 'su ruta ya no pasa por la portada');
    same(0, (int) $moved['depth'], 'profundidad de la hija');
    $deep = $db->row('SELECT path, depth FROM {categories} WHERE id = ?', [$grand]);
    same($child . '/' . $grand, $deep['path'], 'ruta de la nieta');
    same(1, (int) $deep['depth'], 'profundidad de la nieta');
    $old = $db->row('SELECT active, in_menu FROM {categories} WHERE id = ?', [$root]);
    same([0, 0], [(int) $old['active'], (int) $old['in_menu']], 'la portada se apaga');
    foreach ([$child, $grand] as $id) {
        check(strpos((string) $app->slugs()->path('category', $id, $app->defaultLang()), 'inicio') === false, 'la dirección ya no lleva la portada');
    }
    $rows = $db->select('SELECT category_id, is_main FROM {product_categories} WHERE product_id = ?', [$product]);
    same([[$child, 1]], array_map(static function (array $row): array {
        return [(int) $row['category_id'], (int) $row['is_main']];
    }, $rows), 'la categoría principal es una de verdad');
    same($root, (int) $db->value('SELECT category_id FROM {product_categories} WHERE product_id = ?', [$alone]), 'el que solo estaba en la portada la conserva');

    $clean = '<p>Los auriculares de siempre</p>';
    $text = $db->row('SELECT description, meta_title, meta_description FROM {product_i18n} WHERE product_id = ?', [$product]);
    same($clean, $text['description'], 'descripción sin enlaces');
    same('Auriculares M10', $text['meta_title'], 'título sin el nombre del origen');
    check($text['meta_description'] === null, 'la frase que nombra la tienda se deja vacía');
    $category = $db->row('SELECT description, meta_title FROM {category_i18n} WHERE category_id = ?', [$child]);
    same($clean, $category['description'], 'categoría sin enlaces');
    same('Electrónica', $category['meta_title'], 'título de categoría');
    same($link, $db->value('SELECT description FROM {product_i18n} WHERE product_id = ?', [$own]), 'lo que no vino del origen no se toca');

    // Lo que no se ha vuelto a importar no se repasa: un enlace puesto a mano en el panel se queda.
    $db->run("UPDATE {import_map} SET written_at = '2000-01-01 00:00:00'");
    $db->update('product_i18n', ['description' => $link], ['product_id' => $product]);
    same('0 categories moved to the top, 0 category texts and 0 product texts cleaned', (new Tidy())->run($app), 'segunda pasada');
    same($link, $db->value('SELECT description FROM {product_i18n} WHERE product_id = ?', [$product]), 'el cambio a mano se respeta');
    same('0 categories moved to the top, 0 category texts and 1 product texts cleaned', (new Tidy())->run($app, true, true), 'con --all sí se repasa');
});

test('La IA reescribe la descripción de las categorías y descarta la que mete una dirección', function (): void {
    [$app] = pssApp(['prestashop_sync.rewrite' => true, 'ai.enabled' => true, 'ai.economy.provider' => 'fake']);
    $fake = new FakeProvider();
    $app->bind('ai.provider.economy', static function () use ($fake): FakeProvider {
        return $fake;
    });
    pssConnect($app, pssSourcePdo());
    $app->settings()->set('prestashop_sync.base_url', 'https://www.todo-deporte.com');
    $json = ['description' => ['Auriculares para entrenar.', 'Fíjate en el ajuste.'], 'meta_title' => 'Auriculares deportivos', 'meta_description' => 'Auriculares para hacer deporte.'];
    $category = aifecCategory($app, 'Auriculares', null, ['description' => '<p>Texto copiado.</p>']);
    pssMap($app, 'categories', 12, $category);
    $fake->script(new AiResult('', [], $json, 100, 50, 'stop', 'fake-model'));

    same('1 texts rewritten, 0 errors', (new Texts())->run($app), 'se reescribe');
    $text = $app->db()->row('SELECT name, description, meta_title FROM {category_i18n} WHERE category_id = ?', [$category]);
    same('<p>Auriculares para entrenar.</p><p>Fíjate en el ajuste.</p>', $text['description'], 'descripción nueva');
    same('Auriculares deportivos', $text['meta_title'], 'título para buscadores');
    same('Auriculares', $text['name'], 'el nombre no cambia');
    same('done', $app->db()->value("SELECT status FROM {prestashop_sync_texts} WHERE entity = 'category' AND entity_id = ?", [$category]), 'queda hecha');

    $other = aifecCategory($app, 'Balones', null, ['description' => '<p>Texto copiado.</p>']);
    pssMap($app, 'categories', 13, $other);
    $fake->script(new AiResult('', [], ['description' => ['Mira www.otra-tienda.com']] + $json, 100, 50, 'stop', 'fake-model'));
    same('0 texts rewritten, 1 errors', (new Texts())->run($app), 'respuesta mala');
    same('The AI mentioned an address or the source shop', $app->db()->value("SELECT error FROM {prestashop_sync_texts} WHERE entity = 'category' AND entity_id = ?", [$other]), 'motivo');
    same('<p>Texto copiado.</p>', $app->db()->value('SELECT description FROM {category_i18n} WHERE category_id = ?', [$other]), 'no se publica');
});

test('Una combinación que no se puede traer cuenta como fallo y el producto descansa', function (): void {
    [$app] = e2eApp([], ['modules' => ['import', 'jobs', 'mail', 'customers', 'coupons', 'orders', 'ai', 'cms', 'media', 'catalog', 'tax', 'shipping', 'seo', 'search', 'plugins', 'prestashop-sync'], 'settings' => [
        'modules.active' => ['import', 'jobs', 'mail', 'customers', 'coupons', 'orders', 'ai', 'cms', 'media', 'catalog', 'tax', 'shipping', 'seo', 'search', 'plugins', 'prestashop-sync'],
        'mail.mode' => 'live', 'mail.from_email' => 'tienda@tienda.test', 'prestashop_sync.new_products' => true,
    ]]);
    $app->migrate(true);
    $pdo = e2ePsPdo();
    $pdo->exec('CREATE TABLE ps_shop_group (id_shop_group INTEGER, share_stock INTEGER)');
    $pdo->exec('INSERT INTO ps_shop_group VALUES (1, 0)');
    $draft = e2ePsDraft($app, $pdo, ['import_images' => false]);
    same('done', e2eRun($app, $draft)['status'], 'primera importación');
    pssConnect($app, $pdo);
    same('Nothing new', (new NewProducts())->run($app), 'todo traído');

    // Una combinación sin valores de atributo: el escritor la deja fuera y nunca queda enlazada.
    foreach (['product_attribute', 'product_attribute_shop'] as $table) {
        $row = $pdo->query('SELECT * FROM ps_' . $table . ' WHERE id_product = 2 ORDER BY id_product_attribute LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        psInsert($pdo, $table, ['id_product_attribute' => 999, 'reference' => 'SIN-VALORES', 'default_on' => null] + $row);
    }

    foreach ([1, 2, 3] as $attempt) {
        same('0 new, 1 with new combinations, 1 errors', (new NewProducts())->run($app), 'intento ' . $attempt);
    }
    same(3, (int) $app->db()->value('SELECT attempts FROM {prestashop_sync_failed} WHERE source_product = 2'), 'tres intentos apuntados');
    same('Nothing new', (new NewProducts())->run($app), 'descansa un día: no se reescribe sin parar');
});

test('Los textos escritos fuera se publican sin llamar a la IA y con las mismas comprobaciones', function (): void {
    [$app] = pssApp();
    pssConnect($app, pssSourcePdo());
    $app->settings()->set('prestashop_sync.base_url', 'https://www.todo-deporte.com');
    $category = aifecCategory($app, 'Auriculares', null, ['description' => '<p>Texto copiado.</p>']);
    $product = aifecProduct($app, ['name' => 'Raqueta Pro X200', 'price' => 4000, 'stock' => 5, 'status' => 'published']);
    $meta = ['meta_title' => 'Título', 'meta_description' => 'Descripción para buscadores.'];
    $texts = new Texts();

    $texts->load($app, 'category', $category, ['description' => ['Primero.', 'Segundo.']] + $meta);
    same('<p>Primero.</p><p>Segundo.</p>', $app->db()->value('SELECT description FROM {category_i18n} WHERE category_id = ?', [$category]), 'categoría publicada');

    $texts->load($app, 'product', $product, ['name' => 'Raqueta de pádel Pro X200', 'summary' => 'Ligera.', 'description' => ['Uno.']] + $meta);
    $row = $app->db()->row('SELECT name, description FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$product, 'es']);
    same('Raqueta de pádel Pro X200', $row['name'], 'nombre publicado');
    same('<p>Uno.</p>', $row['description'], 'descripción publicada');
    same(2, (int) $app->db()->value("SELECT COUNT(*) FROM {prestashop_sync_texts} WHERE status = 'done'"), 'quedan hechos');

    foreach ([['category', $category, ['description' => ['Mira www.otra-tienda.com']] + $meta], ['product', $product, ['name' => 'Raqueta', 'summary' => 'x', 'description' => ['y']] + $meta]] as [$entity, $id, $bad]) {
        $message = '';
        try {
            $texts->load($app, $entity, $id, $bad);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }
        check($message !== '', 'se rechaza: ' . $entity);
    }
    same('<p>Primero.</p><p>Segundo.</p>', $app->db()->value('SELECT description FROM {category_i18n} WHERE category_id = ?', [$category]), 'lo rechazado no pisa');
    same('Raqueta de pádel Pro X200', $app->db()->value('SELECT name FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$product, 'es']), 'ni en el producto');
});

test('La revisión nocturna retira los productos borrados en el origen y desactiva las combinaciones borradas', function (): void {
    [$app] = pssApp(['prestashop_sync.stock' => true]);
    $pdo = pssSourcePdo();
    $pdo->exec('CREATE TABLE ps_product_attribute (id_product_attribute INTEGER, id_product INTEGER)');
    $pdo->exec('CREATE TABLE ps_product_attribute_shop (id_product_attribute INTEGER, id_shop INTEGER)');
    pssConnect($app, $pdo);
    $ball = aifecProduct($app, ['name' => 'Balón', 'price' => 1000, 'stock' => 5, 'status' => 'published']);
    $shirt = aifecProduct($app, ['name' => 'Camiseta', 'price' => 2000, 'status' => 'published', 'variants' => [['sku' => 'CAM-M', 'stock' => 4], ['sku' => 'CAM-L', 'stock' => 6]]]);
    $socks = aifecProduct($app, ['name' => 'Medias', 'price' => 500, 'status' => 'published', 'variants' => [['sku' => 'MED-1', 'stock' => 2]]]);
    $ids = static function (int $product) use ($app): array {
        return array_map('intval', $app->db()->column('SELECT id FROM {variants} WHERE product_id = ? ORDER BY id', [$product]));
    };
    [$medium, $large] = $ids($shirt);
    [$old] = $ids($socks);
    pssMap($app, 'products', 10, $ball);
    pssMap($app, 'products', 11, $shirt);
    pssMap($app, 'products', 12, $socks);
    pssMap($app, 'variants', 101, $medium);
    pssMap($app, 'variants', 102, $large);
    pssMap($app, 'variants', 103, $old);
    // El balón y la talla L ya no existen; las medias cambiaron su combinación por otra que aún no ha llegado.
    $pdo->exec('INSERT INTO ps_product_shop VALUES (11, 1, 1), (12, 1, 1)');
    $pdo->exec('INSERT INTO ps_product_attribute VALUES (101, 11), (104, 12)');
    $pdo->exec('INSERT INTO ps_product_attribute_shop VALUES (101, 1), (104, 1)');
    $pdo->exec('INSERT INTO ps_stock_available VALUES (11, 0, 0, 1, 4), (11, 101, 0, 1, 4), (12, 0, 0, 1, 9), (12, 104, 0, 1, 9)');

    same('1 deleted products withdrawn, 2 deleted combinations switched off', (new Deleted())->run($app), 'primera noche');
    $value = static function (string $sql, int $id) use ($app) {
        return $app->db()->value($sql, [$id]);
    };
    same('draft', $value('SELECT status FROM {products} WHERE id = ?', $ball), 'el borrado se retira');
    same('published', $value('SELECT status FROM {products} WHERE id = ?', $shirt), 'el que sigue no se toca');
    same(1, (int) $value('SELECT active FROM {variants} WHERE id = ?', $medium), 'la talla que sigue');
    same(0, (int) $value('SELECT active FROM {variants} WHERE id = ?', $large), 'la talla borrada se desactiva');
    same(0, (int) $value('SELECT active FROM {variants} WHERE id = ?', $old), 'la combinación sustituida se desactiva');
    same(1, (int) $value('SELECT has_variants FROM {products} WHERE id = ?', $socks), 'sin las nuevas no pasa a venderse sin elegir');
    same('0 deleted products withdrawn, 0 deleted combinations switched off', (new Deleted())->run($app), 'repetir no cambia nada');

    $pdo->exec('DELETE FROM ps_product_shop');
    try {
        (new Deleted())->run($app);
        check(false, 'un origen vacío es un error');
    } catch (RuntimeException $e) {
        check(strpos($e->getMessage(), 'no products') !== false, 'lo dice: ' . $e->getMessage());
    }
    same('published', $value('SELECT status FROM {products} WHERE id = ?', $shirt), 'y no retira nada');
});

test('La revisión de borrados trabaja una vez por noche y reintenta si el catálogo está ocupado', function (): void {
    [$app] = pssApp(['prestashop_sync.stock' => true]);
    pssConnect($app, pssSourcePdo());
    // Las 12:00 en la tienda (Europe/Madrid, horario de invierno).
    $app->clock()->set((int) strtotime('2026-12-02 11:00:00 UTC'));
    same(null, Deleted::task($app), 'de día no trabaja');
    $app->clock()->set((int) strtotime('2026-12-02 02:10:00 UTC'));
    $app->db()->insert('prestashop_sync_locks', ['name' => 'catalog', 'until_at' => '2026-12-02 02:20:00']);
    same('Another pass is still running', Deleted::task($app), 'ocupado');
    $app->clock()->advance(900);
    same('Waiting for the first import', Deleted::task($app), 'al quedar libre lo hace');
    $app->clock()->advance(600);
    same(null, Deleted::task($app), 'y no repite esa noche');
    $app->clock()->advance(86400);
    same('Waiting for the first import', Deleted::task($app), 'la noche siguiente sí');
});

test('el plugin pasa el contrato de AIFEC y no le faltan traducciones', function (): void {
    [$app] = pssApp();
    $report = $app->service('plugins')->validate('prestashop-sync');
    $errors = [];
    foreach ($report['checks'] as $check) {
        if (!$check['ok']) {
            $errors[] = $check['rule'] . ' ' . $check['message'] . ' (' . $check['file'] . ':' . $check['line'] . ')';
        }
    }
    same([], $errors, 'sin fallos del contrato (se activa aunque «import» venga apagado)');
    same(true, $report['dynamic'], 'las comprobaciones de ejecución han corrido');
    same([], \Aifec\Cli\I18nCheck::run($app->root(), 'plugins/prestashop-sync', 'es')['missing'], 'todo traducido');
});
