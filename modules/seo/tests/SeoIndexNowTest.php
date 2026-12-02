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
 * IndexNow (17/11/2026): la clave en /indexnow.txt y el aviso a Bing de las fichas de producto, para que ChatGPT (que se
 * apoya en parte en el índice de Bing) encuentre la tienda.
 */

use Aifec\Http\FakeHttpClient;
use Aifec\Http\HttpResponse;
use Aifec\Modules\Seo\IndexNow;

require_once __DIR__ . '/helpers.php';

/*
 * El aviso diario (02/12/2026): solo lo cambiado en las últimas 24 horas, nunca el catálogo ni lo atrasado.
 */
if (!function_exists('seoRecentApp')) {
    /** @param array<string,mixed> $settings */
    function seoRecentApp(FakeHttpClient $http, array $settings = []): \Aifec\Kernel\App
    {
        $app = testApp(['modules' => ['seo', 'catalog', 'media', 'jobs'], 'http' => $http, 'settings' => $settings + [
            'seo.indexnow_key' => 'abcdef0123456789abcdef0123456789',
            'seo.indexnow_daily' => true,
        ]]);
        $app->boot();

        return $app;
    }

    /** Un producto que cambió por última vez hace $age segundos. */
    function seoAgedProduct(\Aifec\Kernel\App $app, string $slug, int $age, array $columns = []): int
    {
        $id = aifecProduct($app, ['name' => $slug, 'slug' => $slug]);
        $app->db()->update('products', ['updated_at' => $app->clock()->sql($app->clock()->now() - $age)] + $columns, ['id' => $id]);

        return $id;
    }
}

test('la tarea diaria «seo.indexnow» manda solo las fichas visibles que han cambiado en las últimas 24 horas, en todos los idiomas', function (): void {
    $http = (new FakeHttpClient())->queue(new HttpResponse(200, [], ''));
    $app = seoRecentApp($http, ['i18n.languages' => ['es', 'en']]);
    $app->clock()->set(1796202000);
    $recent = seoAgedProduct($app, 'silla-nueva', 3600);
    if ($app->slugs()->path('product', $recent, 'en') === null) {
        $app->slugs()->set('product', $recent, 'en', 'product/new-chair');
    }
    seoAgedProduct($app, 'silla-justa', IndexNow::RECENT_SECONDS - 60);
    seoAgedProduct($app, 'silla-vieja', IndexNow::RECENT_SECONDS + 60);
    seoAgedProduct($app, 'silla-antigua', 40 * 86400);
    seoAgedProduct($app, 'silla-oculta', 600, ['visibility' => 'hidden']);
    seoAgedProduct($app, 'silla-borrador', 600, ['status' => 'draft']);

    $note = (string) $app->service('jobs')->runTask('seo.indexnow');

    same(1, count($http->requests), 'un solo envío');
    $sent = json_decode((string) $http->requests[0]->body, true)['urlList'];
    $all = implode(' ', $sent);
    contains('silla-nueva', $all);
    contains('silla-justa', $all);
    check(strpos($all, 'silla-vieja') === false, 'lo de hace más de 24 horas no sale: ' . $all);
    check(strpos($all, 'silla-antigua') === false, 'no recupera histórico: ' . $all);
    check(strpos($all, 'silla-oculta') === false, 'oculto, no sale: ' . $all);
    check(strpos($all, 'silla-borrador') === false, 'sin publicar, no sale: ' . $all);
    check(strpos($sent[0], 'silla-nueva') !== false, 'lo más reciente va primero: ' . $all);
    contains('https://tienda.test/en/', $all, 'también la dirección del otro idioma');
    $sitemap = IndexNow::productUrls($app);
    same([], array_values(array_diff($sent, $sitemap)), 'las mismas direcciones que el mapa del sitio');
    same(count($sent) . ' addresses changed in the last 24 hours sent, answer 200 (received)', substr($note, strlen('IndexNow: ')));

    // Si no caben todas, van las más recientes.
    $newest = (new \Aifec\Modules\Seo\Sitemap($app))->productUrlsSince($app->clock()->sql($app->clock()->now() - IndexNow::RECENT_SECONDS), 1);
    same(1, count($newest));
    contains('silla-nueva', $newest[0]);

    // Días después sin pasar la tarea: la ventana sigue siendo de 24 horas, no hay nada que mandar.
    $app->clock()->set(1796202000 + 5 * 86400);
    contains('nothing sent', (string) $app->service('jobs')->runTask('seo.indexnow'));
    same(1, count($http->requests), 'sin cambios, ninguna petición');
});

test('el aviso diario no pide nada con el ajuste apagado (de serie) ni con las fichas cerradas a los buscadores', function (): void {
    $off = new FakeHttpClient();
    $app = testApp(['modules' => ['seo', 'catalog', 'media', 'jobs'], 'http' => $off]);
    $app->boot();
    seoAgedProduct($app, 'silla-nueva', 60);
    contains('is off', (string) $app->service('jobs')->runTask('seo.indexnow'));
    same(0, count($off->requests), 'de serie está apagado');

    $hidden = new FakeHttpClient();
    $app = seoRecentApp($hidden, ['seo.noindex_site' => true]);
    seoAgedProduct($app, 'silla-nueva', 60);
    contains('closed to search engines', (string) $app->service('jobs')->runTask('seo.indexnow'));
    same(0, count($hidden->requests), 'tienda oculta: ninguna petición');

    $open = (new FakeHttpClient())->queue(new HttpResponse(202, [], ''));
    $app = seoRecentApp($open, ['seo.noindex_site' => true, 'seo.index_products' => true]);
    seoAgedProduct($app, 'silla-nueva', 60);
    $app->service('jobs')->runTask('seo.indexnow');
    same(1, count($open->requests), 'oculta pero con las fichas abiertas, sí avisa');

    $empty = new FakeHttpClient();
    $app = seoRecentApp($empty);
    contains('nothing sent', (string) $app->service('jobs')->runTask('seo.indexnow'));
    same(0, count($empty->requests), 'sin productos cambiados, ninguna petición');
});

test('una respuesta que no es 200 ni 202 deja la tarea fallida con el código, sin reintentos; seo:indexnow --recent', function (): void {
    $http = (new FakeHttpClient())->queue(new HttpResponse(403, [], ''));
    $app = seoRecentApp($http);
    seoAgedProduct($app, 'silla-nueva', 60);
    $message = '';
    try {
        $app->service('jobs')->runTask('seo.indexnow');
    } catch (\RuntimeException $e) {
        $message = $e->getMessage();
    }
    contains('answer 403 (not received)', $message);
    same(1, count($http->requests), 'un envío y ningún reintento');
    $row = null;
    foreach ($app->service('jobs')->tasks() as $task) {
        if ($task['task'] === 'seo.indexnow') {
            $row = $task;
        }
    }
    contains('answer 403', (string) $row['last_error'], 'el fallo queda a la vista en las tareas');

    $commands = require dirname(__DIR__) . '/cli.php';
    $run = $commands['seo:indexnow']['run'];
    $console = new \Aifec\Cli\Console(false);

    $dry = new FakeHttpClient();
    $app = seoRecentApp($dry);
    seoAgedProduct($app, 'silla-nueva', 60);
    same(0, $run($app, ['recent' => true, 'dry-run' => true], $console));
    same(0, count($dry->requests), '--recent --dry-run no manda nada');

    $manual = (new FakeHttpClient())->queue(new HttpResponse(202, [], ''));
    $app = seoRecentApp($manual, ['seo.indexnow_daily' => false]);
    seoAgedProduct($app, 'silla-nueva', 60);
    seoAgedProduct($app, 'silla-vieja', IndexNow::RECENT_SECONDS + 60);
    same(0, $run($app, ['recent' => true], $console), 'a mano funciona con el ajuste diario apagado');
    same(1, count($manual->requests));
    check(strpos((string) $manual->requests[0]->body, 'silla-vieja') === false, 'a mano tampoco recupera histórico');
});

test('/indexnow.txt da la clave en texto plano, 404 sin clave; el robots.txt de la tienda cerrada la deja leer', function (): void {
    $none = seoApp(['seo', 'catalog', 'media']);
    same(404, (new TestClient($none))->get('/indexnow.txt')->status, 'sin clave, no hay fichero');

    $app = seoApp(['seo', 'catalog', 'media'], ['seo.indexnow_key' => 'abcdef0123456789abcdef0123456789', 'seo.noindex_site' => true]);
    $client = new TestClient($app);
    $r = $client->get('/indexnow.txt');
    same(200, $r->status);
    same('abcdef0123456789abcdef0123456789', trim($r->body));
    contains('text/plain', (string) $r->headers['Content-Type']);
    contains("Allow: /indexnow.txt\n", $client->get('/robots.txt')->body, 'la tienda cerrada deja leer la clave');
});

test('seo:indexnow manda a api.indexnow.org las direcciones de las fichas, con la clave y dónde está', function (): void {
    $http = new FakeHttpClient();
    $http->queue(new HttpResponse(202, [], ''));
    $app = testApp(['modules' => ['seo', 'catalog', 'media'], 'http' => $http, 'settings' => ['seo.indexnow_key' => 'abcdef0123456789abcdef0123456789']]);
    $app->boot();
    aifecProduct($app, ['name' => 'Silla Ergo', 'slug' => 'silla-ergo']);
    $urls = IndexNow::productUrls($app);
    contains('https://tienda.test/producto/silla-ergo', implode(' ', $urls), 'las fichas del mapa del sitio');
    $result = IndexNow::submit($app, $urls);
    same(202, $result['status']);
    same(1, count($http->requests));
    same('https://api.indexnow.org/indexnow', $http->requests[0]->url);
    $body = json_decode((string) $http->requests[0]->body, true);
    same('tienda.test', $body['host']);
    same('abcdef0123456789abcdef0123456789', $body['key']);
    same('https://tienda.test/indexnow.txt', $body['keyLocation'], 'la clave en la raíz: vale para todas las direcciones');
    same($urls, $body['urlList']);

    // seo:indexnow --dry-run no manda nada: la consola entrega la opción como «dry-run» => true (17/11/2026: se mandó de verdad).
    $dry = testApp(['modules' => ['seo', 'catalog', 'media'], 'http' => ($fake = new FakeHttpClient()), 'settings' => ['seo.indexnow_key' => 'abcdef0123456789abcdef0123456789']]);
    $dry->boot();
    aifecProduct($dry, ['name' => 'Silla Ergo', 'slug' => 'silla-ergo']);
    $commands = require dirname(__DIR__) . '/cli.php';
    same(0, $commands['seo:indexnow']['run']($dry, ['dry-run' => true], new \Aifec\Cli\Console(false)));
    same(0, count($fake->requests), 'con --dry-run no sale ninguna petición');

    // Sin clave, se crea la primera vez y se guarda.
    $fresh = testApp(['modules' => ['seo', 'catalog', 'media'], 'http' => (new FakeHttpClient())->queue(new HttpResponse(200, [], ''))]);
    $fresh->boot();
    IndexNow::submit($fresh, ['https://tienda.test/producto/x']);
    check(preg_match('/^[a-f0-9]{32}$/', IndexNow::key($fresh)) === 1, 'clave creada: ' . IndexNow::key($fresh));
});
