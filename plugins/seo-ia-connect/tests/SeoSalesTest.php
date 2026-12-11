<?php
/**
 * AIFEC — SEO IA Connect: las ventas que salen son totales por producto y día, sin un solo dato de nadie.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Plugins\SeoIaConnect\Client;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Sales;

require_once __DIR__ . '/helpers.php';

test('seo-ia-connect envía solo totales por producto y día de pedidos pagados de doce meses', function (): void {
    $modules = ['plugins', 'orders', 'mail', 'media', 'jobs', 'ai', 'cms', 'seo-ia-connect'];
    $app = aifecOrderApp(['modules' => ['plugins', 'ai', 'cms', 'seo-ia-connect'], 'settings' => ['modules.active' => $modules]]);
    $app->migrate(true);
    check(Client::connect($app, sicKey()), 'conecta');
    $product = aifecProduct($app, ['name' => 'Botella', 'price' => 1000, 'stock' => 50]);
    $web = new TestClient($app);
    $first = aifecOrderPaid($app, $web, [[$product, 0, 2]]);
    aifecOrderPaid($app, new TestClient($app), [[$product, 0, 1]]);
    $old = aifecOrderPaid($app, new TestClient($app), [[$product, 0, 5]]);
    $app->db()->update('orders', ['placed_at' => '2025-10-30 10:00:00'], ['id' => $old]);
    // La pasarela de las pruebas cobra «en modo de pruebas»: se marcan como reales todos menos uno, que no debe salir.
    $app->db()->update('orders', ['test' => 0], ['test' => 1]);
    aifecOrderPaid($app, new TestClient($app), [[$product, 0, 4]]);
    $unpaid = aifecOrderPlace($app, new TestClient($app), [[$product, 0, 7]]);
    check(!empty($unpaid['ok']), 'pedido sin pagar');
    $app->db()->update('orders', ['test' => 0], ['id' => (int) $unpaid['id']]);
    sicPlatform($app);

    same(false, Sales::step($app), 'cabe en una tanda');
    $sent = sicSent($app, 'ventas')[0];
    same('2025-11-01', $sent['desde']);
    same(1, $sent['fin']);
    same([[
        'producto' => $product, 'fecha' => '2026-11-12', 'moneda' => 'EUR', 'pedidos' => 2, 'unidades' => 3,
        'devoluciones' => 0, 'bruto' => '30.00', 'devuelto' => '0.00', 'neto' => '30.00',
    ]], $sent['ventas']);

    $body = '';
    foreach ($app->http()->requests as $request) {
        $body .= (string) $request->body;
    }
    $number = (string) $app->db()->value('SELECT number FROM {orders} WHERE id = ?', [$first]);
    check($number !== '', 'el pedido tiene número');
    foreach (['ana@cliente.test', 'Ruiz', 'Calle Mayor', '28001', '999345678', $number] as $private) {
        notContains($private, $body);
    }

    same(false, Sales::step($app), 'hasta mañana no se repite');
    same(1, count(sicSent($app, 'ventas')));
});

test('seo-ia-connect repite la tanda de ventas que no aceptan', function (): void {
    $app = sicApp();
    $platform = sicPlatform($app, ['ventas' => ['ok' => false]]);
    $modules = $app->modules()->isLoaded('orders');
    check($modules, 'el plugin arrastra los pedidos');
    same(false, Sales::step($app));
    same(1, Config::arr($app, 'sales')['active']);
    $platform['ventas'] = [];
    same(false, Sales::step($app));
    same(0, Config::arr($app, 'sales')['active']);
});
