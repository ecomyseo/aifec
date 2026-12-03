<?php
/**
 * AIFEC — pruebas de la caché al guardar: lo que se tira y lo que se queda, el calentado, la carga de categorías y menús en
 * lote y la copia de las facetas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Http\FakeHttpClient;
use Aifec\Http\HttpException;
use Aifec\Http\HttpRequest;
use Aifec\Http\HttpResponse;
use Aifec\Kernel\App;
use Aifec\Modules\Catalog\Listing;
use Aifec\Modules\Catalog\Warmup;

require_once __DIR__ . '/AdminProductKitTest.php';

/**
 * Tres sillas y una mesa con material y color, para las facetas.
 *
 * @return array<string,int>
 */
function saveShop(App $app): array
{
    $ids = [];
    $ids['sillas'] = aifecCategory($app, 'Sillas');
    $ids['zeta'] = aifecBrand($app, 'Zeta');
    aifecAttribute($app, 'material', 'Material', ['roble' => 'Roble', 'pino' => 'Pino']);
    aifecAttribute($app, 'color', 'Color', ['rojo' => 'Rojo', 'azul' => 'Azul']);
    foreach (['p1' => [5000, 'roble', 'rojo'], 'p2' => [8000, 'pino', 'azul'], 'p3' => [12000, 'roble', 'azul']] as $key => $data) {
        $ids[$key] = aifecProduct($app, [
            'name' => 'Silla ' . $key, 'price' => $data[0], 'brand_id' => $ids['zeta'], 'categories' => [$ids['sillas']], 'stock' => 5,
            'attributes' => ['material' => $data[1], 'color' => $data[2]],
        ]);
    }

    return $ids;
}

/** Las consultas que cuesta hacer algo. */
function saveCost(App $app, callable $work): int
{
    $before = $app->db()->queries;
    $work();

    return $app->db()->queries - $before;
}

test('la edición rápida renueva lo guardado y conserva las demás fichas', function (): void {
    Warmup::forget();
    $app = prodApp();
    $web = adminClient($app);
    $a = aifecProduct($app, ['name' => 'Silla', 'price' => 1000, 'stock' => 10]);
    $b = aifecProduct($app, ['name' => 'Mesa', 'price' => 2500, 'stock' => 4]);
    $catalog = aifecCatalog($app);
    $other = static function () use ($catalog, $b): void {
        $catalog->product($b);
        $catalog->card($b);
    };
    $catalog->product($a);
    $catalog->listing([]);
    $other();
    $web->get('/admin/catalog/stock');
    catalogNewRequest($app);
    $kept = saveCost($app, $other);

    $r = prodPost($web, '/admin/catalog/stock', ['p' => [$a => ['price' => '12,00', 'price0' => '10,00', 'stock' => '10', 'stock0' => '10']]]);
    same(302, $r->status);
    catalogNewRequest($app);
    same($kept, saveCost($app, $other), 'la ficha y la tarjeta de otro producto siguen guardadas');
    same(1200, $catalog->product($a)['price']['amount'], 'lo guardado se renueva');
    contains('"amount":1200', (string) json_encode($catalog->listing([])['items']), 'y los listados');
    same([$a], Warmup::pending($app), 'queda apuntado para calentar');

    // Quien cambia muchas cosas a la vez sigue tirándolo todo.
    $app->invalidate(['catalog']);
    check(saveCost($app, $other) > $kept, 'invalidar «catalog» tira también las fichas de los demás');
    Warmup::forget();
});

test('publicar y pasar a borrador renueva los recuentos de las categorías sin tirar las fichas de los demás', function (): void {
    Warmup::forget();
    $app = prodApp();
    $web = adminClient($app);
    $root = aifecCategory($app, 'Muebles');
    $chairs = aifecCategory($app, 'Sillas', $root);
    $tables = aifecCategory($app, 'Mesas');
    $a = prodMake($web, 'A', ['status' => 'published', 'categories' => [(string) $chairs], 'main_category' => (string) $chairs]);
    $b = prodMake($web, 'B', ['status' => 'published', 'categories' => [(string) $tables], 'main_category' => (string) $tables]);
    $c = aifecProduct($app, ['name' => 'Banco', 'related' => [$a]]);
    $catalog = aifecCatalog($app);
    $count = static function () use ($catalog, $root): int {
        return $catalog->categoriesById([$root])[$root]['children'][0]['product_count'];
    };
    $other = static function () use ($catalog, $b): void {
        $catalog->product($b);
    };
    same(1, $count());
    same([$a], $catalog->product($c)['related']);
    $other();
    $web->get('/admin/r/products');
    catalogNewRequest($app);
    $kept = saveCost($app, $other);
    Warmup::forget();

    same(302, $web->post('/admin/r/products/bulk', ['_token' => aifecToken($web), 'action' => 'draft', 'ids' => [(string) $a]])->status);
    catalogNewRequest($app);
    same(0, $count(), 'el recuento de la categoría se renueva');
    same(null, $catalog->product($a), 'el borrador deja de verse');
    same([], $catalog->product($c)['related'], 'quien lo enseñaba como relacionado se renueva');
    same($kept, saveCost($app, $other), 'la ficha del otro sigue guardada');
    same([$a], Warmup::pending($app));

    $response = prodSave($web, prodForm(['name' => ['es' => 'A renombrado', 'en' => ''], 'status' => 'published', 'categories' => [(string) $chairs], 'main_category' => (string) $chairs]), $a);
    same(302, $response->status);
    catalogNewRequest($app);
    same(1, $count(), 'al publicar desde la ficha vuelve a contar');
    same('A renombrado', $catalog->product($a)['name']);
    same($kept, saveCost($app, $other), 'guardar la ficha tampoco tira la del otro');
    Warmup::forget();
});

test('el calentado pide la portada, las fichas guardadas y sus categorías, con tope, y lo deja si algo falla', function (): void {
    $app = catalogApp();
    $category = aifecCategory($app, 'Sillas');
    $ids = [];
    foreach (['Uno', 'Dos', 'Tres'] as $name) {
        $ids[] = aifecProduct($app, ['name' => $name, 'categories' => [$category]]);
    }
    $http = $app->http();
    check($http instanceof FakeHttpClient, 'el cliente de las pruebas es el de mentira');
    $http->when('*', 'tienda.test', static function (HttpRequest $request): HttpResponse {
        return new HttpResponse(200, [], 'ok');
    });

    $done = Warmup::run($app, $ids);
    $asked = array_map(static function (HttpRequest $request): string {
        return $request->method . ' ' . $request->url;
    }, $http->requests);
    same(4, count($done), 'portada, dos fichas y la categoría que comparten: ' . implode(' | ', $done));
    check(count($done) <= Warmup::MAX_URLS, 'nunca pasa del tope');
    same('GET https://tienda.test/', $asked[0]);
    contains('uno', $asked[1]);
    contains('dos', $asked[2]);
    contains('sillas', $asked[3]);
    notContains('tres', implode(' ', $asked), 'como mucho dos fichas');

    // Si ya hay otro calentando, no se espera ni se pide nada.
    $lock = fopen($app->cache()->dir() . '/warmup.lock', 'c');
    flock($lock, LOCK_EX);
    $http->requests = [];
    same([], Warmup::run($app, $ids));
    same(0, count($http->requests));
    flock($lock, LOCK_UN);
    fclose($lock);

    // Al primer fallo se deja.
    $broken = catalogApp();
    $client = $broken->http();
    $client->queue(new HttpException('caída'), new HttpResponse(200));
    same([], Warmup::run($broken, [aifecProduct($broken, ['name' => 'Cuatro'])]));
    same(1, count($client->requests));

    // Sin la dirección de la tienda no se pide nada: la cabecera Host no vale.
    $nameless = testApp(['modules' => ['catalog'], 'config' => ['url' => '']]);
    $nameless->boot();
    same([], Warmup::run($nameless, [aifecProduct($nameless, ['name' => 'Cinco'])]));
    same(0, count($nameless->http()->requests));
});

test('pedir varias categorías a la vez cuesta las mismas consultas que pedir una y devuelve lo mismo', function (): void {
    $app = catalogApp();
    $root = aifecCategory($app, 'Raíz');
    $ids = [];
    foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'] as $name) {
        $ids[] = aifecCategory($app, $name, $root);
    }
    $catalog = aifecCatalog($app);
    $catalog->categoriesById([$ids[0]]);
    $app->invalidate(['catalog']);
    $one = saveCost($app, static function () use ($catalog, $ids): void {
        $catalog->categoriesById([$ids[0]]);
    });
    $app->invalidate(['catalog']);
    $all = [];
    $five = saveCost($app, static function () use ($catalog, $ids, &$all): void {
        $all = $catalog->categoriesById($ids);
    });
    same($one, $five, 'las consultas no crecen con el número de categorías');
    same($ids, array_keys($all), 'en el orden pedido');
    $app->invalidate(['catalog']);
    foreach ($ids as $id) {
        same($catalog->category($id), $all[$id]);
    }
    same([], $catalog->categoriesById([0, 999999]));
});

test('un menú con cinco categorías y cinco productos cuesta las mismas consultas que uno con una y uno', function (): void {
    $app = catalogApp([], ['catalog', 'cms']);
    $categories = [];
    $products = [];
    foreach (['Uno', 'Dos', 'Tres', 'Cuatro', 'Cinco'] as $name) {
        $categories[] = aifecCategory($app, $name);
        $products[] = aifecProduct($app, ['name' => 'Producto ' . $name]);
    }
    $menu = (int) $app->db()->value("SELECT id FROM {menus} WHERE code = 'main'");
    if ($menu === 0) {
        $menu = (int) $app->db()->insert('menus', ['code' => 'main', 'name' => 'Main menu']);
    }
    $cms = $app->service('cms');
    $build = static function (int $n) use ($app, $cms, $menu, $categories, $products): array {
        $app->db()->run('DELETE FROM {menu_items} WHERE menu_id = ?', [$menu]);
        $position = 0;
        foreach (['category' => $categories, 'product' => $products] as $type => $refs) {
            foreach (array_slice($refs, 0, $n) as $ref) {
                $app->db()->insert('menu_items', ['menu_id' => $menu, 'type' => $type, 'ref' => $ref, 'position' => ++$position]);
            }
        }
        $app->invalidate(['catalog', 'cms']);
        $tree = [];
        $cost = saveCost($app, static function () use ($cms, &$tree): void {
            $tree = $cms->menu('main');
        });

        return [$cost, count($tree)];
    };
    $build(1);
    list($one, $two) = $build(1);
    list($five, $ten) = $build(5);
    same(2, $two);
    same(10, $ten);
    same($one, $five, 'las consultas no crecen con el número de enlaces');
});

test('las facetas y el rango de precios se guardan, se renuevan al guardar un producto y caducan', function (): void {
    $app = catalogApp();
    $ids = saveShop($app);
    $catalog = aifecCatalog($app);
    $query = ['category_id' => $ids['sillas']];
    $first = [];
    $ask = static function () use ($catalog, $query, &$first): void {
        $first = $catalog->listing($query);
    };
    $ask();
    $expected = [$first['facets'], $first['price_range']];
    check($first['facets'] !== [], 'la categoría tiene facetas');
    catalogNewRequest($app);
    $warm = saveCost($app, $ask);
    same($expected, [$first['facets'], $first['price_range']], 'la copia dice lo mismo');

    // Pasado su tiempo se vuelven a calcular.
    $app->clock()->advance(301);
    catalogNewRequest($app);
    check(saveCost($app, $ask) > $warm, 'caducadas, se calculan otra vez');

    // Guardar un producto las renueva.
    $app->db()->run('UPDATE {products} SET price = 100 WHERE id = ?', [$ids['p2']]);
    $app->db()->run('UPDATE {products} SET sale_price = NULL WHERE id = ?', [$ids['p2']]);
    \Aifec\Modules\Catalog\ProductChange::saved($app, [$ids['p2']]);
    $ask();
    check($first['price_range'] !== $expected[1], 'el rango de precios es el nuevo');
    Warmup::forget();
});

test('solo se guardan las facetas de las combinaciones que no pueden crecer con lo que escriba un visitante', function (): void {
    $app = catalogApp();
    $ids = saveShop($app);
    $listing = new ReflectionMethod(aifecCatalog($app), 'listingService');
    $listing->setAccessible(true);
    $service = $listing->invoke(aifecCatalog($app));
    check($service instanceof Listing, 'el servicio de listados');
    $normalize = new ReflectionMethod($service, 'normalize');
    $normalize->setAccessible(true);
    $key = new ReflectionMethod($service, 'sidebarKey');
    $key->setAccessible(true);
    $of = static function (array $query, array $found = [1, 2]) use ($service, $normalize, $key): ?string {
        return $key->invoke($service, $normalize->invoke($service, $query), 'es', $found);
    };

    foreach ([[], ['category_id' => $ids['sillas']], ['brand_id' => $ids['zeta']], ['on_sale' => true], ['in_stock' => true], ['filters' => ['material' => ['roble']]]] as $query) {
        check($of($query) !== null, 'se guarda: ' . json_encode($query));
    }
    foreach ([
        ['q' => 'silla'], ['tag' => 'oficina'], ['ids' => [1]], ['price_min' => 10], ['price_max' => 100],
        ['filters' => ['material' => ['ROBLE']]], ['filters' => ['MATERIAL' => ['roble']]], ['filters' => ['material' => ['inventado']]],
        ['filters' => ['material' => ['roble', 'pino']]], ['filters' => ['material' => ['roble'], 'color' => ['rojo']]],
        ['in_stock' => true, 'brand_id' => $ids['zeta']], ['in_stock' => true, 'filters' => ['material' => ['roble']]],
    ] as $query) {
        same(null, $of($query), 'no se guarda: ' . json_encode($query));
    }
    same(null, $of([], []), 'sin resultados no hay nada que guardar');
    same($of([], [1, 2]), $of([], [2, 1]), 'el orden no cambia la clave');
    check($of([], [1, 2]) !== $of([], [1, 3]), 'otro conjunto de productos, otra clave');
});
