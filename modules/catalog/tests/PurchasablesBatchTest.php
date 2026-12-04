<?php
/**
 * AIFEC — pruebas de purchasables(): varias ofertas a la vez con las consultas de una, y los feeds que la usan.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../agentic/tests/UcpKit.php';
require_once __DIR__ . '/../../orders/tests/helpers.php';
require_once __DIR__ . '/../../cms/tests/helpers.php';
require_once dirname(__DIR__, 3) . '/tests/Install/support.php';

/**
 * Una tienda con productos sencillos y con variantes (con su foto, agotada, apagada), y los pares «producto, variante».
 *
 * @return array{0:\Aifec\Kernel\App,1:array<int,array{0:int,1:int}>}
 */
function batchShop(int $count): array
{
    $modules = ['agentic', 'orders', 'catalog', 'media', 'cms', 'semantic'];
    $app = aifecOrderApp(['modules' => $modules, 'settings' => ['modules.active' => $modules, 'agentic.acp_enabled' => true]]);
    $category = aifecCategory($app, 'Sillas');
    $photo = aifecMedia($app, 'Compartida');
    $pairs = [];
    for ($i = 0; $i < $count; ++$i) {
        $data = ['name' => 'Silla ' . $i, 'slug' => 'silla-' . $i, 'price' => 1000 + $i, 'images' => 2, 'stock' => 3, 'categories' => [$category]];
        if ($i % 2 === 1) {
            $data['variants'] = [
                ['values' => ['color' => 'rojo'], 'stock' => 3, 'media_id' => $photo],
                ['values' => ['color' => 'azul'], 'stock' => 0, 'price' => 1500],
                ['label' => 'Oculta', 'stock' => 4, 'active' => false],
            ];
        }
        $id = aifecProduct($app, $data);
        $variants = $app->db()->select('SELECT id FROM {variants} WHERE product_id = ? ORDER BY id', [$id]);
        foreach ($variants !== [] ? $variants : [['id' => 0]] as $row) {
            $pairs[] = [$id, (int) $row['id']];
        }
    }
    $app->cache()->flush();

    return [$app, $pairs];
}

test('purchasables de 40 productos con variantes cuesta como el de 4: no una tanda de consultas por cada uno', function (): void {
    $queries = [];
    foreach ([4, 40] as $count) {
        [$app, $pairs] = batchShop($count);
        $catalog = aifecCatalog($app);
        $catalog->purchasables([$pairs[0]]); // lo que se carga una vez por petición (ajustes, atributos) fuera de la cuenta
        $app->cache()->flush();
        $before = $app->db()->queries;
        $offers = $catalog->purchasables($pairs);
        $queries[$count] = $app->db()->queries - $before;
        same(count($pairs), count($offers));
    }
    check($queries[40] <= $queries[4] + 1 && $queries[40] <= 14, 'consultas con 4 y con 40 productos: ' . implode(' y ', $queries));
});

test('purchasables da lo mismo que preguntar de uno en uno, también por lo que no existe o no es de ese producto', function (): void {
    [$app, $pairs] = batchShop(6);
    $simple = $pairs[0][0];
    $withVariants = $pairs[1][0];
    $red = $pairs[1][1];
    $pairs[] = [99999, 0];
    $pairs[] = [$simple, $red];
    $pairs[] = [$withVariants, 0];
    $blue = $pairs[2][1];
    $pairs[] = [$simple, $blue];
    $catalog = aifecCatalog($app);
    $offers = $catalog->purchasables($pairs);
    foreach ($pairs as [$id, $variant]) {
        same($catalog->purchasable($id, $variant), $offers[$id . ':' . $variant], $id . ':' . $variant);
    }
    same(null, $offers['99999:0']);
    same(false, $offers[$simple . ':' . $red]['available'], 'la variante de otro producto no vale');
    same(0, $offers[$simple . ':' . $red]['variant_id']);
    same(false, $offers[$withVariants . ':0']['available'], 'hay que elegir opción');
    same('Compartida', $offers[$withVariants . ':' . $red]['image']['alt'], 'la foto de la variante manda');
    same('Rojo', $offers[$withVariants . ':' . $red]['variant_label']);
    same(false, $offers[$withVariants . ':' . $blue]['available'], 'agotada');
    same(1500, $offers[$withVariants . ':' . $blue]['unit_price']);
    same(1000, $offers[$simple . ':' . $blue]['unit_price'], 'ni su precio');
    same([], $catalog->purchasables([]));
});

test('los feeds no hacen más consultas por tener más productos con variantes', function (): void {
    $queries = [];
    foreach ([4, 24] as $count) {
        [$app] = batchShop($count);
        foreach (['/acp/feed.jsonl', '/acp/feed-google.tsv'] as $path) {
            for ($round = 0; $round < 2; ++$round) { // la primera vuelta deja guardado lo que se guarda (menús, atributos)
                $app->cache()->flushTags(['semantic']);
                $response = ucpCall($app, 'GET', $path);
                $before = $app->db()->queries;
                ob_start();
                $response->drain();
                ob_end_clean();
                $queries[$path][$count] = $app->db()->queries - $before;
            }
        }
    }
    foreach ($queries as $path => $counts) {
        check($counts[24] <= $counts[4] + 2, $path . ': consultas con 4 y con 24 productos: ' . implode(' y ', $counts));
    }
});
