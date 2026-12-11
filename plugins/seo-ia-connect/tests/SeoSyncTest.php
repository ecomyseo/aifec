<?php
/**
 * AIFEC — SEO IA Connect: el catálogo que se envía, el cursor y la cola de cambios.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Http\HttpException;
use Aifec\Http\HttpRequest;
use Aifec\Http\HttpResponse;
use Aifec\Kernel\App;
use Plugins\SeoIaConnect\Catalog;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Sync;

require_once __DIR__ . '/helpers.php';

/** @return array<string,array<string,mixed>> «tipo:id» => elemento, de todas las tandas */
function sicElements(App $app): array
{
    $all = [];
    foreach (sicSent($app, 'sync') as $sent) {
        foreach ($sent['elementos'] as $element) {
            $all[$element['tipo'] . ':' . $element['id']] = $element;
        }
    }

    return $all;
}

test('seo-ia-connect lee productos, categorías, marcas y páginas, con inicio y fin', function (): void {
    $app = sicApp();
    $category = aifecCategory($app, 'Calzado');
    $brand = aifecBrand($app, 'Marca Ejemplo');
    $media = aifecMedia($app, 'Foto lateral');
    $product = aifecProduct($app, [
        'name' => 'Zapatilla', 'summary' => 'Resumen', 'description' => '<p>Texto</p>', 'meta_title' => 'Título',
        'sku' => 'ZAP-1', 'price' => 4990, 'categories' => [$category], 'brand_id' => $brand, 'images' => [$media],
    ]);
    $page = cmsInsertPage($app, ['title' => 'Quiénes somos', 'slug' => 'quienes-somos']);
    sicPlatform($app);

    same(true, Sync::work($app));
    $batches = sicSent($app, 'sync');
    same(1, $batches[0]['inicio']);
    same(1, $batches[count($batches) - 1]['fin']);
    $elements = sicElements($app);

    $sent = $elements['producto:' . $product];
    same(1, $sent['activo']);
    same('ZAP-1', $sent['comun']['referencia']);
    same('Marca Ejemplo', $sent['comun']['marca']);
    same(1, $sent['comun']['imagenes']);
    same('Zapatilla', $sent['idiomas']['es']['name']);
    same('Resumen', $sent['idiomas']['es']['description_short']);
    same('Título', $sent['idiomas']['es']['meta_title']);
    same('zapatilla', $sent['idiomas']['es']['link_rewrite']);
    same('Foto lateral', $sent['idiomas']['es']['leyendas'][(string) $media]);
    same('https://tienda.test/producto/zapatilla', $sent['idiomas']['es']['url']);

    same('Calzado', $elements['categoria:' . $category]['idiomas']['es']['name']);
    same('Marca Ejemplo', $elements['marca:' . $brand]['idiomas']['es']['name']);
    same('pagina', $elements['cms:' . $page]['comun']['subtipo']);
    same('https://tienda.test/quienes-somos', $elements['cms:' . $page]['idiomas']['es']['url']);
    same($app->clock()->now(), Config::int($app, 'last_full'));
});

test('seo-ia-connect no avanza el cursor si la tanda falla', function (): void {
    $app = sicApp();
    for ($i = 1; $i <= 30; ++$i) {
        aifecProduct($app, ['name' => 'Producto ' . $i]);
    }
    $platform = sicPlatform($app);
    Sync::startFull($app);
    $failures = [
        'sin respuesta' => function (): HttpResponse {
            throw new HttpException('caída');
        },
        'plan inactivo' => function (array $sent, HttpRequest $request) use ($app): HttpResponse {
            return sicSigned($app, $request, ['ok' => false, 'motivo' => 'plan'], 402);
        },
        'sin firma' => function (): HttpResponse {
            return new HttpResponse(200, [], '{"ok":true}');
        },
    ];
    foreach ($failures as $case => $answer) {
        $platform['sync'] = $answer;
        same(false, Sync::sendBatch($app), $case);
        same(0, Config::arr($app, 'progress')['cursor'], $case);
        same(0, Config::arr($app, 'progress')['read'], $case);
        same(1, Config::arr($app, 'progress')['first'], $case);
    }
    $platform['sync'] = [];
    same(true, Sync::sendBatch($app));
    same(25, Config::arr($app, 'progress')['read']);
    $batches = sicSent($app, 'sync');
    $good = $batches[count($batches) - 1];
    same(1, $good['inicio']);
    same(array_column($batches[0]['elementos'], 'id'), array_column($good['elementos'], 'id'), 'se reenvían los mismos');
});

test('seo-ia-connect salta y anota lo que no cabe, sin parar la lectura', function (): void {
    $app = sicApp();
    $big = aifecProduct($app, ['name' => 'Enorme', 'description' => str_repeat('a', Sync::MAX_BYTES + 10)]);
    $normal = aifecProduct($app, ['name' => 'Normal']);
    sicPlatform($app);
    Sync::startFull($app);
    same(true, Sync::sendBatch($app));
    $sent = sicSent($app, 'sync')[0];
    same([$normal], array_column($sent['elementos'], 'id'));
    same($big, $sent['saltados'][0]['id']);
    same('demasiado_grande', $sent['saltados'][0]['motivo']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_skipped}'));
});

test('seo-ia-connect reenvía lo cambiado y lo borrado, y la cola solo se vacía si lo aceptan', function (): void {
    $app = sicApp();
    $product = aifecProduct($app, ['name' => 'Cambiado']);
    $app->hooks()->fire('admin.resource.saved', 'products', $product, [], null);
    $app->hooks()->fire('admin.resource.deleted', 'products', 4242, [], null);
    $platform = sicPlatform($app, ['sync' => function (): HttpResponse {
        return new HttpResponse(500, [], 'x');
    }]);
    Sync::sendQueue($app);
    same(2, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_queue}'));
    $platform['sync'] = [];
    Sync::sendQueue($app);
    $sent = sicSent($app, 'sync')[1];
    same(1, $sent['incremental']);
    same([$product], array_column($sent['elementos'], 'id'));
    same([['tipo' => 'producto', 'id' => 4242]], $sent['borrados']);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_queue}'));
});

test('seo-ia-connect no hace dos pasadas a la vez y relee cuando se lo piden', function (): void {
    $app = sicApp();
    aifecProduct($app);
    $platform = sicPlatform($app);
    $app->db()->insert('seo_ia_connect_nonces', ['nonce' => 'lock', 'created_at' => $app->clock()->sql()]);
    same(false, Sync::work($app));
    same(0, count($app->http()->requests));
    $app->db()->delete('seo_ia_connect_nonces', ['nonce' => 'lock']);

    same(true, Sync::work($app));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_nonces}'), 'el candado se suelta');
    $before = count(sicSent($app, 'sync'));
    same(true, Sync::work($app));
    same($before, count(sicSent($app, 'sync')), 'recién leído no se vuelve a leer');

    $platform['cambios'] = ['releer' => 1];
    same(true, Sync::work($app));
    check(count(sicSent($app, 'sync')) > $before, 'con «releer» se vuelve a enviar el catálogo');
});

test('seo-ia-connect sin conexión no apunta ni llama', function (): void {
    $app = sicApp(false);
    $product = aifecProduct($app);
    $app->hooks()->fire('admin.resource.saved', 'products', $product, [], null);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_queue}'));
    same(false, Sync::work($app));
    same(0, count($app->http()->requests));
    same(0, Catalog::count($app, 'ninguno'));
});
