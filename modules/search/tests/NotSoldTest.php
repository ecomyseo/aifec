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
    $web = new TestClient($app);
    $web->get('/buscar/ventana.json?q=' . rawurlencode('Adidas KJ4855'));
    same($ids['ref'], (int) $web->json()['items'][0]['id']);
});
