<?php

/**
 * AIFEC — pruebas de lo que la tienda no vende: el buscador no presenta otra cosa como si fuera lo pedido (o nada, o un aviso),
 * y lo que sí vende sigue saliendo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use Aifec\Modules\Search\Search;

function notSoldShop(): array
{
    $app = searchApp([], ['orders']);
    $moda = aifecCategory($app, 'Chaquetas');
    $deporte = aifecCategory($app, 'Deporte');
    aifecAttribute($app, 'color', 'Color', ['oro' => 'Oro', 'verde' => 'Verde']);
    $add = static function (string $name, string $description, array $extra = []) use ($app, $deporte): int {
        return aifecProduct($app, $extra + ['name' => $name, 'description' => $description, 'categories' => [$deporte]]);
    };
    $ids = [];
    $ids['plumas'] = aifecProduct($app, ['name' => 'Plumas ligero Cima', 'categories' => [$moda]]);
    $ids['americana'] = aifecProduct($app, ['name' => 'Americana de lana Ateneo', 'categories' => [$moda]]);
    $ids['jersey'] = $add('Jersey de punto Cumbre', 'Se puede lavar en lavadora a treinta grados.');
    $ids['gafas'] = $add('Gafas de sol Ocean', 'Perfectas para salir en bicicleta por la montaña.');
    $ids['altavoz'] = $add('Altavoz Magnussen S1', 'Sonido claro.', ['attributes' => ['color' => 'oro']]);
    $ids['mochila'] = $add('Mochila Trailblazer', 'Ligera.');
    $ids['mochilas'] = $add('Mochilas escolares pack', 'Dos piezas.');
    $ids['calcetin'] = $add('Calcetines Salomon Everyday', 'Algodón.');
    $ids['ref'] = $add('Zapatilla Duramo', 'Para correr.', ['sku' => 'Adidas KJ4855']);
    aifecAttribute($app, 'talla', 'Talla', ['xl' => 'XL']);
    $add('Sudadera Duna', 'Cálida.', ['attributes' => ['talla' => 'xl']]);
    aifecProduct($app, ['name' => 'Gorra lisa', 'categories' => [$deporte], 'brand_id' => aifecBrand($app, 'Adidas')]);
    $ids['codigo'] = $add('Zapatilla Galaxy', 'Para andar.', ['sku' => 'Duna XL 4855']);
    searchService($app)->reindexNow();

    return [$app, $ids];
}

test('una frase cuya cosa principal solo sale de pasada no se da por encontrada', function (): void {
    [$app] = notSoldShop();
    $found = searchService($app)->query('bicicleta gafas sol ocean plegable', ['lang' => 'es']);
    same(false, $found['confident']);
    // Con todas las palabras en la descripción se enseña, pero avisando.
    $found = searchService($app)->query('bicicleta de montaña', ['lang' => 'es']);
    same(true, !empty($found['mention']));
});

test('lo que solo se menciona en una descripción se enseña avisando', function (): void {
    [$app] = notSoldShop();
    $web = new TestClient($app);
    contains('No tenemos ningún producto que sea «lavadora»', $web->get('/buscar?q=lavadora')->body);
    $web->get('/buscar/ventana.json?q=lavadora');
    contains('solo lo mencionan', (string) $web->json()['understood']);
    notContains('solo lo mencionan', $web->get('/buscar?q=jersey')->body);
});

test('el nombre de una categoría que no está en el nombre de ningún producto encuentra sus productos', function (): void {
    [$app] = notSoldShop();
    // Un listón alto: el campo de la categoría no llega a él por sí solo, como pasaba en la demo de moda.
    $app->settings()->set('search.min_score', 0.95);
    $found = searchService($app)->query('chaquetas', ['lang' => 'es']);
    same(true, $found['confident']);
    same(2, $found['total']);
});

test('un color suelto no convierte cualquier cosa en lo pedido', function (): void {
    [$app] = notSoldShop();
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('anillo de oro'));
    same('nothing', $web->json()['state']);
});

test('una errata no cambia una palabra por otra distinta', function (): void {
    foreach ([['lavadora', 'lavado'], ['magento', 'momento'], ['traje', 'trace'], ['cama', 'casa'], ['taza', 'raza']] as $pair) {
        same(false, Search::closeWord($pair[0], $pair[1]), $pair[0] . ' no es ' . $pair[1]);
    }
    foreach ([['mochilla', 'mochilas'], ['perfum', 'perfume'], ['sapatilla', 'sapatiya'], ['zapatilas', 'zapatillas']] as $pair) {
        same(true, Search::closeWord($pair[0], $pair[1]), $pair[0] . ' es ' . $pair[1]);
    }
});

test('una errata sin corregir en la primera palabra no deja la búsqueda vacía', function (): void {
    $app = searchApp([], ['orders']);
    $bags = aifecCategory($app, 'Equipaje');
    $bag = aifecProduct($app, ['name' => 'Mochilas Salomon Trailblazer', 'categories' => [$bags]]);
    aifecProduct($app, ['name' => 'Maleta rígida', 'description' => 'Cabe en cabina.', 'categories' => [$bags]]);
    searchService($app)->reindexNow();
    // Dos letras cambiadas de sitio: no se corrige, y aun así la otra palabra sigue encontrando el producto.
    $found = searchService($app)->query('mochlia salomon trailblazer', ['lang' => 'es']);
    same(true, $found['confident']);
    same($bag, $found['ids'][0]);
});

test('si lo entendido como categoría deja la búsqueda vacía, se lee al pie de la letra', function (): void {
    [$app] = notSoldShop();
    $running = aifecCategory($app, 'Running');
    $camisetas = aifecCategory($app, 'Camisetas');
    $brand = aifecBrand($app, 'Nordika');
    aifecProduct($app, ['name' => 'Camiseta lisa', 'categories' => [$camisetas], 'brand_id' => $brand]);
    // La camiseta de correr no está en la categoría «Camisetas».
    $shirt = aifecProduct($app, ['name' => 'Camiseta running Nordika', 'categories' => [$running], 'brand_id' => $brand]);
    searchService($app)->reindexNow();
    $app->invalidate(['catalog', 'search']);
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('camiseta running nordika'));
    same('results', $web->json()['state']);
    same($shirt, (int) $web->json()['items'][0]['id']);
});

test('una referencia escrita con la marca se busca tal cual', function (): void {
    [$app, $ids] = notSoldShop();
    same(true, searchService($app)->isReference('Adidas KJ4855', 'es'));
    same(false, searchService($app)->isReference('sillas negras por menos de 200', 'es'));
    // Nada de lo escrito dentro de una referencia se convierte en filtro.
    same([], searchService($app)->asker()->plan('Duna XL 4855', 'es', false)['filters']);
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('Adidas KJ4855'));
    same($ids['ref'], (int) $web->json()['items'][0]['id']);
    // La «XL» de una referencia no es la talla XL.
    $web->get('/buscar/ventana.json?q=' . rawurlencode('Duna XL 4855'));
    same('results', $web->json()['state']);
    same($ids['codigo'], (int) $web->json()['items'][0]['id']);
});

function literalShop(): array
{
    $app = searchApp([], ['orders']);
    $cat = aifecCategory($app, 'Catálogo');
    aifecAttribute($app, 'material', 'Material', ['cuero' => 'Cuero']);
    $add = static function (string $name, string $description = '', array $extra = []) use ($app, $cat): int {
        return aifecProduct($app, $extra + ['name' => $name, 'description' => $description, 'categories' => [$cat]]);
    };
    $ids = [];
    $ids['b2b'] = $add('Conector B2B para comerciales', 'Pedidos de clientes.');
    $ids['cookies'] = $add('Analítica sin cookies', 'Estadísticas.');
    $ids['galletas'] = $add('Aviso de cookies', 'Banner.');
    $ids['otras'] = $add('Zapatilla Skechers Rainy', 'Modelo uno de la serie.');
    $ids['uno'] = $add('Zapatilla Skechers Uno Shimmer', 'Con cámara de aire.');
    $ids['gafas'] = $add('Gafas de sol deportivas Ocean', 'Lente.');
    $ids['crema'] = $add('Crema para botas', 'Cuida el cuero.');
    // Una palabra que se parece más a la raíz mal escrita que la buena, pero no a lo escrito.
    $add('Casco Xepotrivo', 'Ligero.');
    $add('Guante Xepotrivo', 'Fino.');
    $ids['bota'] = $add('Bota de montaña', 'Resistente.', ['attributes' => ['material' => 'cuero']]);
    searchService($app)->reindexNow();
    $app->invalidate(['catalog', 'search']);

    return [$app, $ids];
}

test('una palabra con cifras en medio no se parte', function (): void {
    [$app] = literalShop();
    $plan = searchService($app)->asker()->plan('conector b2b', 'es', false);
    contains('b2b', mb_strtolower($plan['text']));
    same('conector 3x2', searchService($app)->asker()->plan('conector 3x2', 'es', false)['text']);
});

test('«sin X» que un producto lleva en su nombre no excluye nada', function (): void {
    [$app, $ids] = literalShop();
    same(true, searchService($app)->namedLike('sin cookies', 'es'));
    same(false, searchService($app)->namedLike('sin cook', 'es'));
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('analítica sin cookies'));
    same($ids['cookies'], (int) $web->json()['items'][0]['id']);
});

test('el nombre que dice la frase tal cual va delante', function (): void {
    [$app, $ids] = literalShop();
    $found = searchService($app)->query('zapatilla skechers uno', ['lang' => 'es']);
    same($ids['uno'], $found['ids'][0]);
});

test('dos letras cambiadas de sitio en una palabra larga se corrigen', function (): void {
    [$app, $ids] = literalShop();
    foreach (['gafas sol depotrivas', 'gafas sol dpeortivas'] as $query) {
        $found = searchService($app)->query($query, ['lang' => 'es']);
        same('gafas sol deportivas', $found['corrected'], $query);
        same($ids['gafas'], $found['ids'][0], $query);
    }
});

test('un plural mal formado o un verbo en otra forma son la misma palabra', function (): void {
    same(true, Search::closeWord('stickyes', 'sticky'));
    same(true, Search::closeWord('traducir', 'traducen'));
    same(false, Search::closeWord('lavadora', 'lavado'));
});

test('lo escrito «para una cosa de material» no se queda en el filtro del material', function (): void {
    [$app, $ids] = literalShop();
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('crema para botas de cuero'));
    same($ids['crema'], (int) $web->json()['items'][0]['id']);
});

test('lo que no se reúne en ningún producto se enseña avisando', function (): void {
    [$app] = notSoldShop();
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('mochila trailblazer sumergible'));
    contains('No vendemos nada que reúna', (string) $web->json()['understood']);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('mochila trailblazer'));
    notContains('No vendemos nada que reúna', (string) $web->json()['understood']);
});

test('una frase que empieza por un verbo no exige que ese verbo sea la cosa', function (): void {
    $app = searchApp([], ['orders']);
    $cat = aifecCategory($app, 'Audio');
    $roller = aifecProduct($app, ['name' => 'Rodillo para paredes', 'description' => 'Sirve para limpiar en casa.', 'categories' => [$cat]]);
    searchService($app)->reindexNow();
    $found = searchService($app)->query('limpiar paredes', ['lang' => 'es']);
    same(true, $found['confident']);
    same(false, !empty($found['mention']));
    same($roller, $found['ids'][0]);
});

test('los sinónimos de serie unen lo que se llama de dos maneras y no mezclan el tenis con las zapatillas', function (): void {
    $app = searchApp([], ['orders']);
    $cat = aifecCategory($app, 'Varios');
    $parka = aifecProduct($app, ['name' => 'Parka larga', 'categories' => [$cat]]);
    $shoes = aifecProduct($app, ['name' => 'Zapatillas deportivas Duna', 'categories' => [$cat]]);
    searchService($app)->reindexNow();
    $found = searchService($app)->query('parca', ['lang' => 'es']);
    same([$parka], $found['ids']);
    // Es un sinónimo, no una errata que se corrige.
    same(null, $found['corrected']);
    same(false, in_array($shoes, searchService($app)->query('raqueta tenis', ['lang' => 'es'])['ids'], true));
});
