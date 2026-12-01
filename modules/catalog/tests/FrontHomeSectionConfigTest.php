<?php
/**
 * AIFEC — pruebas de «Diseño → Portada → Modificar»: el título, cuántos se ven, el orden y lo elegido a mano de cada sección
 * del catálogo en la portada.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

use Aifec\Kernel\App;

/**
 * Los nombres de las tarjetas de una sección de la portada, en su orden.
 *
 * @return string[]
 */
function homeCfgNames(App $app, string $section): array
{
    $body = (new TestClient($app))->get('/')->body;
    if (preg_match('#data-section="catalog\.' . $section . '">(.*?)</section>#s', $body, $m) !== 1) {
        return [];
    }
    preg_match_all('#<h3 class="af-product-card-name">([^<]*)</h3>#', $m[1], $names);

    return $names[1];
}

/**
 * Guarda la pantalla «Modificar» de una sección.
 *
 * @param array<string,mixed> $fields
 */
function homeCfgSave(TestClient $web, string $section, array $fields): \Aifec\Kernel\Response
{
    $web->get('/admin/catalog/home/' . $section);

    return $web->post('/admin/catalog/home/' . $section, ['_token' => aifecToken($web), 'f' => $fields]);
}

/** Tres productos destacados con nombre, fecha e ID distintos: «Beta» (el más antiguo), «Gamma» y «Alfa» (el más nuevo). */
function homeCfgProducts(App $app): array
{
    $ids = [];
    foreach (['Beta' => '2026-01-01', 'Gamma' => '2026-02-01', 'Alfa' => '2026-03-01'] as $name => $date) {
        $ids[$name] = aifecProduct($app, ['name' => $name, 'slug' => strtolower($name), 'featured' => 1, 'price' => 1000, 'published_at' => $date . ' 00:00:00']);
    }
    $app->invalidate(['catalog']);

    return $ids;
}

test('portada, modificar: título propio, cuántos se ven y orden por nombre, ID y fecha', function (): void {
    $app = catalogApp([], ['catalog', 'media']);
    homeCfgProducts($app);
    $web = adminClient($app);

    $form = $web->get('/admin/catalog/home/featured');
    same(200, $form->status);
    contains('Cuántos se ven', $form->body);
    contains('Productos elegidos a mano', $form->body);

    $saved = homeCfgSave($web, 'featured', ['title' => ['es' => 'Lo mejor <hoy>'], 'limit' => '2', 'sort' => 'name', 'pick' => []]);
    same(302, $saved->status);
    same(['Alfa', 'Beta'], homeCfgNames($app, 'featured'));
    contains('Lo mejor &lt;hoy&gt;</h2>', (new TestClient($app))->get('/')->body);

    foreach (['name_desc' => ['Gamma', 'Beta', 'Alfa'], 'id_asc' => ['Beta', 'Gamma', 'Alfa'], 'id_desc' => ['Alfa', 'Gamma', 'Beta'], 'oldest' => ['Beta', 'Gamma', 'Alfa'], 'newest' => ['Alfa', 'Gamma', 'Beta']] as $sort => $expected) {
        homeCfgSave($web, 'featured', ['limit' => '', 'sort' => $sort]);
        same($expected, homeCfgNames($app, 'featured'), $sort);
    }
    contains('Productos destacados</h2>', (new TestClient($app))->get('/')->body, 'con el título vacío vuelve el de serie');

    homeCfgSave($web, 'featured', ['sort' => '']);
    same([], $app->settings()->arr('home.config'), 'sin cambios no se guarda nada');
});

test('portada, modificar: los elegidos a mano salen en el orden de la lista, aunque no sean de la sección', function (): void {
    $app = catalogApp([], ['catalog', 'media']);
    $ids = homeCfgProducts($app);
    $web = adminClient($app);

    notContains('data-section="catalog.sale"', (new TestClient($app))->get('/')->body, 'no hay ofertas');
    homeCfgSave($web, 'sale', ['pick' => [['item' => (string) $ids['Gamma']], ['item' => (string) $ids['Beta']], ['item' => '']]]);
    same(['Gamma', 'Beta'], homeCfgNames($app, 'sale'));
    contains('Gamma', $web->get('/admin/catalog/home/sale')->body, 'la lista guardada se ve con sus nombres');

    homeCfgSave($web, 'sale', ['limit' => '1', 'pick' => [['item' => (string) $ids['Gamma']], ['item' => (string) $ids['Beta']]]]);
    same(['Gamma'], homeCfgNames($app, 'sale'), 'el número manda sobre la lista');
});

test('portada, modificar: categorías elegidas (también una hija), orden y número', function (): void {
    $app = catalogApp([], ['catalog', 'media']);
    $zeta = aifecCategory($app, 'Zeta', null, ['media_id' => aifecMedia($app, 'Z')]);
    aifecCategory($app, 'Óptica', null, ['media_id' => aifecMedia($app, 'O')]);
    $child = aifecCategory($app, 'Niño', $zeta, ['media_id' => aifecMedia($app, 'N')]);
    $web = adminClient($app);
    $names = static function () use ($app): array {
        $body = (new TestClient($app))->get('/')->body;
        preg_match('#data-section="catalog\.categories">(.*?)</section>#s', $body, $m);
        preg_match_all('#href="/categoria/([^"]+)"#', isset($m[1]) ? $m[1] : '', $links);

        return array_values(array_unique($links[1]));
    };

    same(200, $web->get('/admin/catalog/home/categories')->status);
    homeCfgSave($web, 'categories', ['sort' => 'name']);
    same(['optica', 'zeta'], $names(), 'con tilde se ordena donde toca');
    homeCfgSave($web, 'categories', ['sort' => 'id_desc', 'limit' => '1']);
    same(['optica'], $names());
    homeCfgSave($web, 'categories', ['title' => ['es' => 'Nuestros pasillos'], 'pick' => [['item' => (string) $child], ['item' => (string) $zeta]]]);
    same(['zeta/nino', 'zeta'], $names(), 'en el orden de la lista');
    contains('Nuestros pasillos</h2>', (new TestClient($app))->get('/')->body);
});

test('portada, modificar: Diseño → Portada enlaza cada sección, también la que ahora no pinta nada', function (): void {
    $app = catalogApp([], ['catalog', 'media', 'themes']);
    $web = adminClient($app);
    $body = $web->get('/admin/themes/home')->body;
    foreach (['featured', 'categories', 'new', 'sale'] as $section) {
        contains('href="/admin/catalog/home/' . $section . '" class="af-btn af-btn-sm">Modificar</a>', $body);
    }
    contains('En oferta', $body);
    same(404, $web->get('/admin/catalog/home/nada')->status);
});
