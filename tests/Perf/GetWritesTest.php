<?php
/**
 * AIFEC — pruebas de que mirar la tienda no escribe en la base de datos, y del contador de escrituras.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../modules/catalog/tests/helpers.php';
require_once __DIR__ . '/../../modules/cms/tests/helpers.php';

test('la base de datos cuenta aparte las escrituras, por tabla, y la respuesta lo enseña', function (): void {
    $app = testApp(['modules' => ['catalog']]);
    $app->boot();
    $db = $app->db();
    $db->run('CREATE TABLE {cuenta_prueba} (id INTEGER PRIMARY KEY, v INTEGER)');
    $queries = $db->queries;
    $writes = $db->writes;
    $db->insert('cuenta_prueba', ['id' => 1, 'v' => 1]);
    $db->insertIgnore('cuenta_prueba', ['id' => 1, 'v' => 1]);
    $db->upsert('cuenta_prueba', ['id' => 2, 'v' => 1], ['id']);
    $db->update('cuenta_prueba', ['v' => 2], ['id' => 1]);
    $db->delete('cuenta_prueba', ['id' => 2]);
    $db->select('SELECT * FROM {cuenta_prueba} WHERE v > ?', [0]);
    $db->value("SELECT 'DELETE FROM x'");
    same(7, $db->queries - $queries);
    same(5, $db->writes - $writes);
    same(6, $db->written[$db->prefix() . 'cuenta_prueba'], 'con el CREATE');
});

test('ni un anónimo ni un robot escriben en la base de datos al mirar la tienda', function (): void {
    $modules = ['catalog', 'orders', 'cms', 'search', 'semantic', 'seo', 'agentic', 'media'];
    $app = testApp(['modules' => $modules, 'settings' => ['modules.active' => $modules, 'agentic.acp_enabled' => true]]);
    $app->boot();
    $category = aifecCategory($app, 'Oficina');
    aifecProduct($app, ['name' => 'Silla Ergo Pro', 'price' => 1000, 'categories' => [$category], 'images' => 1]);
    aifecProduct($app, ['name' => 'Mesa Elevable', 'price' => 2000, 'categories' => [$category], 'sale_price' => 1500]);
    cmsInsertPage($app, ['title' => 'Nuestra tienda', 'blocks' => [['type' => 'paragraph', 'attrs' => ['html' => 'Muebles.']]]]);

    $visitors = [
        'anónimo' => [],
        'robot' => ['user-agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
    ];
    $pages = ['/', '/categoria/oficina', '/producto/silla-ergo-pro', '/carrito', '/carrito/summary.json', '/nuestra-tienda',
        '/sitemap.xml', '/llms.txt', '/acp/feed.jsonl', '/acp/feed-google.tsv', '/buscar?q=silla'];
    $wrote = [];
    foreach ($visitors as $who => $headers) {
        foreach ($pages as $uri) {
            $next = perfNext($app);
            $response = perfGet($next, $uri, [], $headers);
            ob_start();
            $response->drain();
            ob_end_clean();
            same(200, $response->status, $who . ' ' . $uri);
            // Las volátiles no son datos de la tienda: el freno por IP de los feeds apunta cada petición.
            $written = $next->dbConnected() ? array_diff_key($next->db()->written, [$next->db()->prefix() . 'rate_limits' => 0]) : [];
            if ($written !== []) {
                $wrote[] = $who . ' ' . $uri . ': ' . json_encode($written);
            }
        }
    }
    same([], $wrote, 'escrituras en la base de datos al mirar la tienda');
});
