<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

/*
 * Tallas pedidas en la búsqueda (03/12/2026): «zapatillas trail hombre talla 42» daba por exactas ocho, cinco de ellas agotadas en
 * la 42. Cuando se pide una talla, «exact» es solo lo que se puede comprar en ella.
 */

use Aifec\Kernel\App;
use Aifec\Modules\Assistant\ShopTools;
use Aifec\Modules\Assistant\SizeFit;

require_once __DIR__ . '/helpers.php';

if (!function_exists('sizeShop')) {
    /**
     * Tres zapatillas de trail: una con la 42 a la venta, otra con la 42 agotada y una Pegasus 41 sin tallas.
     *
     * @return array<string,int>
     */
    function sizeShop(App $app): array
    {
        aifecAttribute($app, 'talla', 'Talla', [], ['variant' => 1]);
        $zapatilla = static function (string $name, int $price, array $stock) use ($app): int {
            $variants = [];
            foreach ($stock as $size => $units) {
                $variants[] = ['sku' => substr(md5($name . $size), 0, 10), 'label' => (string) $size, 'price' => $price, 'stock' => $units, 'values' => ['talla' => (string) $size]];
            }

            return aifecProduct($app, ['name' => $name, 'summary' => 'Zapatillas de trail', 'price' => $price, 'variants' => $variants]);
        };
        $ids = [
            'agotada' => $zapatilla('Zapatillas trail Cumbre', 4500, ['41' => 2, '42' => 0]),
            'hay' => $zapatilla('Zapatillas trail Ladera', 8900, ['41' => 0, '42' => 3, '43' => 1]),
            'modelo' => aifecProduct($app, ['name' => 'Zapatillas Pegasus 41', 'summary' => 'Zapatillas de asfalto', 'price' => 9900]),
        ];
        searchService($app)->reindexNow();

        return $ids;
    }

    /** @return int[] */
    function sizeIds(array $result): array
    {
        return array_map(static function (array $item): int {
            return (int) $item['id'];
        }, $result['items']);
    }
}

test('SizeFit: reconoce la talla escrita de muchas maneras y no confunde precios, medidas ni modelos', function (): void {
    $cases = [
        'zapatillas trail hombre talla 42' => ['42', 'zapatillas trail hombre'],
        'zapatillas trail hombre 42 o 43' => ['42|43', 'zapatillas trail hombre'],
        'zapatillas running mujer talla 38-39' => ['38|39', 'zapatillas running mujer'],
        'zapatillas talla EU 42 / US 9' => ['42', 'zapatillas'],
        'zapatillas trail 42 en stock ahora mismo' => ['42', 'zapatillas trail'],
        'la misma zapatilla pero en 42.5' => ['42.5', 'la misma zapatilla'],
        'zapatillas de trail para hombre que me valgan el 42' => ['42', 'zapatillas de trail para hombre'],
        'zapatillas de trail, me valen el 42 o el 43' => ['42|43', 'zapatillas de trail'],
        'zapatillas, tengo el 42 y medio' => ['42.5', 'zapatillas'],
        'zapatillas talla 42 medio' => ['42.5', 'zapatillas'],
        'zapatillas running mujer talla M' => ['m', 'zapatillas running mujer'],
        'zapatillas Salomon Speedcross en 42 negro' => ['42', 'zapatillas Salomon Speedcross negro'],
        'zapatillas 42 de running baratas' => ['42', 'zapatillas de running baratas'],
        'zapatillas talla 42 hasta 80 euros' => ['42', 'zapatillas hasta 80 euros'],
        'guantes de boxeo 12 oz' => ['12', 'guantes de boxeo'],
        'zapatillas menos de 45 euros' => ['', 'zapatillas menos de 45 euros'],
        'zapatillas por 40 euros' => ['', 'zapatillas por 40 euros'],
        'zapatillas para correr 40 km' => ['', 'zapatillas para correr 40 km'],
        'mancuernas 40 kg' => ['', 'mancuernas 40 kg'],
        'balón de fútbol sala' => ['', 'balón de fútbol sala'],
        'zapatillas trail del 42 al 44' => ['42|42.5|43|43.5|44', 'zapatillas trail'],
        'zapatillas trail talla entre 42 y 44' => ['42|42.5|43|43.5|44', 'zapatillas trail'],
        'zapatillas entre la 38 y la 39' => ['38|38.5|39', 'zapatillas'],
        'zapatillas entre 40 y 45 euros' => ['', 'zapatillas entre 40 y 45 euros'],
        'zapatillas entre 40 y 45' => ['', 'zapatillas entre 40 y 45'],
        'zapatillas desde 40 hasta 45' => ['', 'zapatillas desde 40 hasta 45'],
        'me hace el 42 pero llevo plantillas, mejor 42.5 o 43 zapatillas trail' => ['42.5|43', 'zapatillas trail'],
        'zapatillas trail talla 42 EU o equivalente' => ['42', 'zapatillas trail'],
        'zapatillas trail 42 europeo' => ['42', 'zapatillas trail'],
        'zapatillas trail talla europea 42' => ['42', 'zapatillas trail'],
        'zapatillas mejor 40 euros que 60' => ['', 'zapatillas mejor 40 euros que 60'],
    ];
    foreach ($cases as $phrase => $expected) {
        $parsed = SizeFit::parse($phrase);
        same($expected, [implode('|', $parsed['sizes']), $parsed['plain']], $phrase);
    }
    foreach (['zapatillas número 9 US' => 'US 9', 'zapatillas talla US 9' => 'US 9', 'zapatillas 9 UK' => 'UK 9'] as $phrase => $foreign) {
        $parsed = SizeFit::parse($phrase);
        same([[], 'zapatillas', $foreign], [$parsed['sizes'], $parsed['plain'], $parsed['foreign']], $phrase);
    }
    same(true, SizeFit::isModelNumber('41', 'Zapatillas Pegasus 41'));
    same(false, SizeFit::isModelNumber('41', 'Zapatillas Cumbre talla 41'));
    same(true, SizeFit::matches('42', '39-42'));
    same(false, SizeFit::matches('42', '42,5'));
    same(false, SizeFit::matches('42', '42 2/3'));
});

test('Búsqueda con talla: exacto es solo lo que se puede comprar en ella, con su variante', function (): void {
    $app = assistantApp();
    $ids = sizeShop($app);
    $tools = $app->service('tools');

    $r = $tools->call('search_products', ['query' => 'zapatillas trail talla 42']);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same([$ids['hay']], sizeIds($r), (string) json_encode($r));
    same(true, $r['items'][0]['size_available']);
    same(true, (int) $r['items'][0]['variant_id'] > 0, 'lleva la variante');
    contains('product_id', (string) $r['size']['next_step']);

    // La variante que da es la de la 42 y entra en el carrito.
    $added = $tools->call('cart_add', ['product_id' => $ids['hay'], 'variant_id' => $r['items'][0]['variant_id'], 'qty' => 1]);
    same(true, empty($added['error']), (string) json_encode($added));

    // Dos tallas: vale cualquiera de las dos.
    $r = $tools->call('search_products', ['query' => 'zapatillas trail 41 o 43']);
    $found = sizeIds($r);
    sort($found);
    same([$ids['agotada'], $ids['hay']], $found, (string) json_encode($r));
});

test('Búsqueda con talla en productos sin tallas publicadas: salen, pero se avisa de que la talla no se puede confirmar', function (): void {
    $app = assistantApp();
    aifecProduct($app, ['name' => 'Zapatillas Brisa', 'summary' => 'Zapatillas de paseo', 'price' => 3900]);
    aifecProduct($app, ['name' => 'Llave fija número 13', 'summary' => 'Llave de taller', 'price' => 500]);
    searchService($app)->reindexNow();
    $tools = $app->service('tools');

    $r = $tools->call('search_products', ['query' => 'zapatillas talla 99']);
    same('relaxed', $r['answer_kind'], (string) json_encode($r));
    same(1, count($r['items']), (string) json_encode($r));
    same(false, $r['size']['confirmed'] ?? null, (string) json_encode($r));
    contains('cannot be confirmed', (string) $r['note']);

    // La que la lleva en el nombre no necesita aviso.
    $r = $tools->call('search_products', ['query' => 'llave número 13']);
    same(1, count($r['items']), (string) json_encode($r));
    same(false, isset($r['size']), (string) json_encode($r));
});

test('«Que no sean de oferta» y «no las rebajadas»: salen las que no están rebajadas; si todas lo están, se dice', function (): void {
    $app = assistantApp();
    $ids = sizeShop($app);
    $reduced = aifecProduct($app, ['name' => 'Zapatillas trail Saldo', 'summary' => 'Zapatillas de trail', 'price' => 3000, 'compare_price' => 6000, 'variants' => [
        ['sku' => 'saldo42', 'label' => '42', 'price' => 3000, 'compare_price' => 6000, 'stock' => 2, 'values' => ['talla' => '42']],
    ]]);
    searchService($app)->reindexNow();
    $tools = $app->service('tools');

    foreach (['zapatillas trail talla 42 que no sean de oferta', 'zapatillas trail, las normales de 42, no las rebajadas'] as $query) {
        $r = $tools->call('search_products', ['query' => $query]);
        same([$ids['hay']], sizeIds($r), $query . ' ' . json_encode($r));
        same($query, $r['query']);
    }
    $r = $tools->call('search_products', ['query' => 'zapatillas trail saldo talla 42 sin ofertas']);
    same([$reduced], sizeIds($r), (string) json_encode($r));
    contains('all of these are reduced', $r['note']);

    $asked = searchService($app)->asker()->ask('zapatillas trail, no las rebajadas', ['ai' => false]);
    same(false, in_array('sale', array_column($asked['understood']['filters'], 'type'), true), (string) json_encode($asked['understood']));
});

test('Búsqueda con talla agotada en todo: nunca «exact», se dice y no se inventa', function (): void {
    $app = assistantApp();
    sizeShop($app);

    $r = $app->service('tools')->call('search_products', ['query' => 'zapatillas trail talla 44']);
    same('relaxed', $r['answer_kind'], (string) json_encode($r));
    same(true, $r['size_unavailable']);
    same(true, $r['items'] !== [], 'enseña las que hay para ofrecer otra talla');
    foreach ($r['items'] as $item) {
        same(false, $item['size_available']);
    }
});

test('Búsqueda con número de modelo o talla US: no se filtra por talla', function (): void {
    $app = assistantApp();
    $ids = sizeShop($app);
    $tools = $app->service('tools');

    $r = $tools->call('search_products', ['query' => 'zapatillas Pegasus 41']);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same([$ids['modelo']], sizeIds($r));
    same(false, isset($r['size']), (string) json_encode($r));

    $r = $tools->call('search_products', ['query' => 'zapatillas trail talla US 9']);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same('US 9', $r['size']['not_applied']);
});

test('Búsqueda con talla y pregunta de devoluciones: salen los productos y lo que contesta la tienda', function (): void {
    $app = assistantApp(['assistant.returns_text' => 'Tienes 30 días para devolver tu pedido.']);
    $ids = sizeShop($app);
    $tools = $app->service('tools');

    $r = $tools->call('search_products', ['query' => 'zapatillas trail talla 42 y qué pasa si no me quedan']);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same([$ids['hay']], sizeIds($r));
    same('Tienes 30 días para devolver tu pedido.', $r['shop_policy']);
    same('zapatillas trail talla 42 y qué pasa si no me quedan', $r['query']);

    $r = $tools->call('search_products', ['query' => 'puedo devolver unas zapatillas trail si no me queda la talla']);
    same('shop', $r['answer_kind'], (string) json_encode($r));
    contains('30 días', $r['shop_answer']);
});

test('«Baratas» ordena por precio sin vaciar el resultado', function (): void {
    same('zapatillas running mujer', ShopTools::withoutCheap('zapatillas running mujer baratas'));
    same('zapatillas running mujer', ShopTools::withoutCheap('zapatillas running mujer baratas pero buenas'));
    same('las zapatillas de Salomon en talla 42', ShopTools::withoutCheap('las zapatillas más baratas de Salomon en talla 42'));
    same('silla roja', ShopTools::withoutCheap('silla roja'));

    $app = assistantApp();
    $ids = sizeShop($app);
    $tools = $app->service('tools');

    $r = $tools->call('search_products', ['query' => 'zapatillas trail baratas']);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same([$ids['agotada'], $ids['hay']], sizeIds($r), 'por precio: ' . json_encode($r));

    $r = $tools->call('search_products', ['query' => 'zapatillas trail baratas talla 42']);
    same([$ids['hay']], sizeIds($r), (string) json_encode($r));
});
