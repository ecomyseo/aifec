<?php
/**
 * AIFEC — pruebas de que el buscador solo convierte en filtro los valores de lista que lleva algún producto que se puede buscar.
 * Un valor sin productos (un atributo recién creado, solo en borradores o solo en variantes apagadas) no se come las palabras de
 * la consulta ni deja la búsqueda vacía.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/** Una tienda inventada con un atributo «Plantilla» y otro «Talla», con valores usados y sin usar. */
function unusedShop(\Aifec\Kernel\App $app): void
{
    aifecAttribute($app, 'plantilla', 'Plantilla', ['electronica' => 'Electrónica', 'joyeria' => 'Joyería', 'farmacia' => 'Farmacia', 'deporte' => 'Deporte', 'moda' => 'Moda']);
    aifecAttribute($app, 'talla', 'Talla', ['enorme' => 'Enorme', 'diminuta' => 'Diminuta'], ['variant' => 1]);
    aifecProduct($app, ['name' => 'Programa de factura electrónica']);
    aifecProduct($app, ['name' => 'Tema en borrador', 'status' => 'draft', 'attributes' => ['plantilla' => 'joyeria']]);
    aifecProduct($app, ['name' => 'Tema fuera del buscador', 'visibility' => 'catalog', 'attributes' => ['plantilla' => 'farmacia']]);
    aifecProduct($app, ['name' => 'Camiseta técnica', 'attributes' => ['plantilla' => 'deporte']]);
    aifecProduct($app, ['name' => 'Sudadera', 'visibility' => 'search', 'variants' => [
        ['values' => ['talla' => 'enorme']],
        ['values' => ['talla' => 'diminuta'], 'active' => 0],
    ]]);
    searchService($app)->reindexNow();
}

test('un valor de lista que no lleva ningún producto no se convierte en filtro y sus palabras se buscan', function (): void {
    $app = searchApp();
    unusedShop($app);
    foreach (['factura electrónica' => 'electrónica', 'plantilla moda' => 'moda'] as $q => $word) {
        $u = askUnderstood($app, $q);
        check(!isset($u['attr:plantilla']), $q . ': sin filtro de plantilla');
        check(strpos($u['_text'], $word) !== false, $q . ': la palabra sigue en el texto');
    }
    same(['Programa de factura electrónica'], askNames(searchService($app)->ask('factura electrónica', ['lang' => 'es', 'ai' => false])), 'y encuentra el producto');
});

test('un valor que solo lleva un borrador, un producto fuera del buscador o una variante apagada tampoco filtra', function (): void {
    $app = searchApp();
    unusedShop($app);
    check(!isset(askUnderstood($app, 'tema joyería')['attr:plantilla']), 'solo en un borrador');
    check(!isset(askUnderstood($app, 'tema farmacia')['attr:plantilla']), 'solo en un producto que no sale en el buscador');
    check(!isset(askUnderstood($app, 'sudadera diminuta')['attr:talla']), 'solo en una variante apagada');
});

test('un valor que lleva un producto publicado, en la ficha o en una variante activa, sigue filtrando', function (): void {
    $app = searchApp();
    unusedShop($app);
    check(isset(askUnderstood($app, 'camiseta deporte')['attr:plantilla']), 'valor de ficha');
    check(isset(askUnderstood($app, 'sudadera enorme')['attr:talla']), 'valor de variante activa');
});

test('el vocabulario que dejó en la caché la versión anterior no se vuelve a usar', function (): void {
    $app = searchApp();
    unusedShop($app);
    $app->cache()->set('search:vocab:es', [
        'values' => [searchService($app)->asker()->vocabulary()->key('Moda', 'es') => ['attribute' => 'plantilla', 'value' => 'moda', 'label' => 'Moda', 'name' => 'Plantilla']],
        'numbers' => [], 'categories' => [], 'brands' => [], 'words' => 1,
    ], 3600, ['search', 'catalog']);
    check(!isset(askUnderstood($app, 'plantilla moda')['attr:plantilla']), 'se rehace con la regla nueva');
});
