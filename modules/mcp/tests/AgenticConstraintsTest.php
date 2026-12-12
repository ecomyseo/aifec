<?php
/** AIFEC — restricciones de compra y destino pendiente. */
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../orders/tests/helpers.php';

test('el presupuesto se aplica antes del límite y del recuento en MCP', function (): void {
    $app = mcpApp();
    foreach ([['Bolsa Lira', 9800], ['Bolsa Lira azul', 4200], ['Bolsa Lira verde', 4500]] as [$name, $price]) {
        aifecProduct($app, ['name' => $name, 'summary' => 'Bolsa Lira', 'price' => $price]);
    }
    searchService($app)->reindexNow();
    foreach ([1, 2, 8] as $limit) {
        $args = ['query' => 'Bolsa Lira', 'limit' => $limit, 'in_stock_only' => true];
        $found = mcpTool($app, 'search_products', $args + ['max_price_cents' => 5000])['structuredContent'];
        same(2, $found['total']);
        same(array_slice([4200, 4500], 0, $limit), array_column($found['items'], 'price_cents'));
    }
    same(3, mcpTool($app, 'search_products', $args)['structuredContent']['total']);
    same(1, mcpTool($app, 'search_products', $args + ['max_price_cents' => 4200])['structuredContent']['total']);
    same(0, mcpTool($app, 'search_products', $args + ['max_price_cents' => 4199])['structuredContent']['total']);
});

test('la falta de código postal se distingue de un destino sin transporte', function (): void {
    $app = aifecCartApp(['carrier' => false]);
    $id = aifecProduct($app, ['price' => 2400, 'weight' => 200, 'stock' => 3]);
    $web = new TestClient($app);
    $web->postJson('/carrito/add', ['product_id' => $id, 'qty' => 1]);
    $read = static function ($cart): array {
        return $cart->summary();
    };
    $before = aifecCartRun($web, $read);
    same(true, $before['shipping_postcode_required']);
    $agent = static function ($cart, $app): array {
        $tools = new \Aifec\Modules\Assistant\ShopTools($app);

        return $tools->cartView([], ['cart' => $cart]);
    };
    $pending = aifecCartRun($web, $agent);
    same('postcode_required', $pending['shipping_status']);
    same('Escribe el código postal', $pending['shipping_note']);
    same([], $pending['problems'] ?? []);
    $page = $web->get('/carrito');
    contains('href="/finalizar-compra"', $page->body);
    notContains('id="af-cart-blocked"', $page->body);
    $web->post('/carrito/destination', ['country' => 'ES', 'postcode' => '28013']);
    $after = aifecCartRun($web, $read);
    same(false, $after['shipping_postcode_required']);
    same(['No podemos enviar a este destino'], $after['problems']);
    same($after['problems'], aifecCartRun($web, $agent)['problems']);
});
