<?php
/**
 * AIFEC — pruebas de la ventana del buscador: el JSON /buscar/ventana.json (estado inicial, resultados con precio, filtros y
 * «añadir», sin resultados), que escribir no se apunta y usar el resultado sí (solo desde la propia tienda), y que la página
 * carga popup.js o las sugerencias de siempre según el ajuste.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;

require_once __DIR__ . '/helpers.php';

/**
 * @return array<string,mixed>
 */
function searchPopupJson(TestClient $web, string $query): array
{
    $response = $web->get('/buscar/ventana.json' . $query);
    same(200, $response->status);

    return $web->json();
}

function searchPopupLogged(App $app): int
{
    searchService($app)->log()->flush();

    return (int) $app->db()->value('SELECT COUNT(*) FROM {search_log}');
}

test('ventana: sin frase da lo más buscado y las categorías', function (): void {
    $app = searchApp();
    searchShop($app);
    $data = searchPopupJson(new TestClient($app), '');
    same('start', $data['state']);
    $names = array_column($data['categories'], 'name');
    check(in_array('Sillas', $names, true), 'las categorías de primer nivel');
    same([], $data['popular']);
});

test('ventana: los resultados llevan precio, dirección, añadir y filtros', function (): void {
    $app = searchApp([], ['orders']);
    $ids = searchShop($app);
    $data = searchPopupJson(new TestClient($app), '?q=silla');
    same('results', $data['state']);
    $items = [];
    foreach ($data['items'] as $item) {
        $items[$item['id']] = $item;
    }
    $roja = $items[$ids['silla_roja']];
    same('Silla roja', $roja['name']);
    same('Nordika', $roja['brand']);
    contains('59,90', $roja['price']);
    check($roja['url'] !== '' && $roja['image'] !== '', 'ficha e imagen');
    same($ids['silla_roja'], $roja['buy'], 'se puede añadir sin salir de la ventana');
    same(false, $roja['choose']);
    $azul = $items[$ids['silla_azul']];
    same(0, $azul['buy'], 'sin existencias no se ofrece añadir');
    check($azul['status'] !== '', 'se dice por qué no se puede comprar');
    check($data['total'] >= 2, 'el total');
    check(in_array('brand', array_column($data['facets'], 'code'), true), 'el filtro de marca');
    check(in_array('Sillas', array_column($data['categories'], 'name'), true), 'la categoría que se llama como lo buscado');
    contains('/buscar?q=silla', $data['all_url']);
    check(count($data['sorts']) > 1, 'se puede ordenar');
});

test('ventana: un filtro marcado se aplica y sale como marcado', function (): void {
    $app = searchApp();
    $ids = searchShop($app);
    $data = searchPopupJson(new TestClient($app), '?q=silla&f%5Bcolor%5D%5B%5D=rojo');
    same('results', $data['state']);
    same([$ids['silla_roja']], array_column($data['items'], 'id'));
    $selected = [];
    foreach ($data['facets'] as $facet) {
        foreach ($facet['values'] as $value) {
            if ($value['selected']) {
                $selected[] = $facet['code'] . ':' . $value['code'];
            }
        }
    }
    same(['color:rojo'], $selected);
});

test('ventana: si no hay nada lo dice y da salidas', function (): void {
    $app = searchApp();
    searchShop($app);
    $data = searchPopupJson(new TestClient($app), '?q=xqzvkw');
    same('nothing', $data['state']);
    check($data['top_categories'] !== [], 'las categorías como salida');
    check(!isset($data['facets']), 'sin filtros');
});

test('ventana: escribir no se apunta; usar el resultado sí, y solo desde la propia tienda', function (): void {
    $app = searchApp();
    searchShop($app);
    $web = new TestClient($app);
    searchPopupJson($web, '?q=silla');
    same(0, searchPopupLogged($app), 'cada tecla no cuenta como una búsqueda');
    $outside = $web->get('/buscar/ventana.json?commit=1&q=silla', ['sec-fetch-site' => 'cross-site']);
    same(403, $outside->status);
    same(0, searchPopupLogged($app));
    $mine = $web->get('/buscar/ventana.json?commit=1&q=silla', ['sec-fetch-site' => 'same-origin']);
    same(200, $mine->status);
    same(1, searchPopupLogged($app));
});

test('ventana: la página carga popup.js con sus textos, o solo las sugerencias si se apaga', function (): void {
    $app = searchApp([], ['orders']);
    searchShop($app);
    $html = (new TestClient($app))->get('/buscar')->body;
    contains('data-af-popup-url="/buscar/ventana.json"', $html);
    contains('data-af-suggest-off="1"', $html);
    contains('popup.js', $html);
    searchCheckPopupTexts($html);

    $off = searchApp(['search.popup' => false]);
    searchShop($off);
    $html = (new TestClient($off))->get('/buscar')->body;
    notContains('data-af-popup-url', $html);
    notContains('data-af-suggest-off', $html);
    contains('data-af-suggest-url', $html);
});

/** Cada texto que pinta popup.js llega desde el servidor. */
function searchCheckPopupTexts(string $html): void
{
    check(preg_match('#data-af-popup-text="([^"]*)"#', $html, $m) === 1, 'los textos de la ventana');
    $texts = (array) json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
    preg_match_all("#\\bt\\('([a-z_]+)'\\)#", (string) file_get_contents(__DIR__ . '/../assets/popup.js'), $used);
    foreach (array_unique(array_merge($used[1], ['min', 'max'])) as $key) {
        check(isset($texts[$key]) && $texts[$key] !== '', 'falta el texto «' . $key . '»');
    }
}
