<?php
/**
 * AIFEC — pruebas de la precarga de la página siguiente (Speculation Rules).
 *
 * Que la precarga funcione de verdad (qué enlaces adelanta el navegador) solo se ve en un navegador. Aquí se comprueba lo que
 * depende del servidor: que la etiqueta va con su huella en la política de seguridad, que se puede apagar, que lo privado queda
 * fuera de las reglas y que una petición adelantada no cuenta nada ni gasta nada que sea de una sola vez.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Front\Speculation;
use Aifec\Kernel\Csp;
use Aifec\Kernel\PageCache;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;
use Aifec\Kernel\VisitLog;
use Aifec\Modules\Search\SearchJobs;

require_once __DIR__ . '/../Perf/helpers.php';
require_once __DIR__ . '/../../modules/cms/tests/helpers.php';
require_once __DIR__ . '/../../modules/orders/tests/helpers.php';
require_once __DIR__ . '/../../modules/search/tests/helpers.php';

/** El texto de la etiqueta de precarga de una página, o null si no la lleva. */
function specTag(Response $r): ?string
{
    return preg_match('#<script type="speculationrules">(.*?)</script>#s', $r->body, $m) === 1 ? $m[1] : null;
}

/** @return string[] los patrones que NO se adelantan */
function specExcluded(string $json): array
{
    $rules = json_decode($json, true);

    return $rules['prefetch'][0]['where']['and'][1]['not']['href_matches'];
}

test('las páginas de la tienda llevan las reglas de precarga y su huella en la política; el panel no', function (): void {
    $app = cmsApp(['cms'], [], false);
    cmsInsertPage($app, ['title' => 'Quiénes somos']);
    $r = (new TestClient($app))->get('/quienes-somos');
    same(200, $r->status);
    $js = specTag($r);
    check($js !== null, 'lleva la etiqueta');
    $rules = json_decode((string) $js, true);
    same('moderate', $rules['prefetch'][0]['eagerness'], 'solo al señalar un enlace');
    same($rules['prefetch'], $rules['prerender'], 'se pinta por adelantado lo mismo que se descarga, nada más');
    contains(Csp::hash((string) $js), (string) $r->headers['Content-Security-Policy']);
    same(null, specTag(adminClient($app)->get('/admin')), 'el panel no precarga');
});

test('el pintado por adelantado se apaga solo y la descarga sigue', function (): void {
    $app = cmsApp(['cms'], ['cache.prerender' => false]);
    $rules = json_decode(Speculation::rules($app), true);
    same(['prefetch'], array_keys($rules));
});

test('los guiones que cuentan o guardan algo esperan a que la página preparada se abra', function (): void {
    $root = dirname(__DIR__, 2);
    foreach (['modules/consent/assets/consent.js', 'modules/datalayer/assets/datalayer.js', 'modules/catalog/assets/continue.js',
        'themes/base/assets/js/theme.js'] as $file) {
        contains('prerenderingchange', (string) file_get_contents($root . '/' . $file), $file);
    }
});

test('el ajuste sale en Rendimiento, en castellano y encendido', function (): void {
    $app = testApp();
    $app->boot();
    $r = adminClient($app)->get('/admin/settings/core');
    same(200, $r->status);
    contains('Precargar la página siguiente', $r->body);
    check(preg_match('#<input[^>]*name="[^"]*cache[._]prefetch[^"]*"[^>]*checked#', $r->body) === 1, 'viene encendido');
});

test('apagada en los ajustes no sale ni la etiqueta ni su huella, tampoco en la página que estaba guardada', function (): void {
    $app = cmsApp(['cms'], [], false);
    cmsInsertPage($app, ['title' => 'Quiénes somos']);
    $web = new TestClient($app);
    $js = (string) specTag($web->get('/quienes-somos'));
    $app->settings()->set('cache.prefetch', false);
    $r = $web->get('/quienes-somos');
    same(null, specTag($r));
    notContains(Csp::hash($js), (string) $r->headers['Content-Security-Policy']);
});

test('quedan fuera los parámetros, los ficheros y lo de cada visitante, con las direcciones que haya puesto la tienda y en cada idioma', function (): void {
    $app = cmsApp(['cms'], ['urls.cart' => 'cesta-de-la-compra', 'urls.search' => 'búsqueda', 'security.admin_path' => 'panel-4k7x']);
    $js = Speculation::rules($app);
    $excluded = specExcluded($js);
    same('/*\\?(.+)', $excluded[0]);
    contains('{/:lang(en)}?/:page(', $excluded[1]);
    foreach (['admin', 'cesta-de-la-compra', 'b%C3%BAsqueda', 'finalizar-compra', 'mi-cuenta', 'pedido', 'pago', 'descarga', '\\.well-known'] as $word) {
        check(preg_match('#[(|]' . preg_quote($word, '#') . '[|)]#', $excluded[1]) === 1, 'queda fuera «' . $word . '»');
    }
    same($excluded[1] . '/*', $excluded[2], 'y todo lo que cuelga de ellas');
    contains('pdf', $excluded[3]);
    notContains('panel-4k7x', $js, 'la dirección escondida del panel no se escribe en la página');
    check(preg_match('/^[\x20-\x7e]*$/', $excluded[1]) === 1, 'dentro de un grupo el navegador solo admite ASCII');
});

test('en una tienda en una subcarpeta las reglas llevan su prefijo', function (): void {
    $app = testApp(['base_path' => '/demos/moda']);
    $app->boot();
    $rules = json_decode(Speculation::rules($app), true);
    same('/demos/moda/*', $rules['prefetch'][0]['where']['and'][0]['href_matches']);
    same(0, strpos(specExcluded(Speculation::rules($app))[1], '/demos/moda/:page('));
});

test('una petición adelantada no suma búsquedas, ni al pintarse ni desde la copia guardada', function (): void {
    $app = searchApp();
    searchShop($app);
    $ahead = ['sec-purpose' => 'prefetch'];
    $r = (new TestClient($app))->get('/buscar?q=silla', $ahead);
    same('MISS', $r->headers['X-Cache']);
    $copy = static function (array $more) use ($app): ?Response {
        $request = Request::create('GET', '/buscar?q=silla', [], [], $more + ['sec-fetch-site' => 'same-origin', 'user-agent' => 'AifecTest/1.0']);
        $request->host = 'tienda.test';
        $request->secure = true;

        return PageCache::serve($app->site(), $request, $app->clock());
    };
    check($copy($ahead) !== null, 'sale de la copia');
    same('Added 0 searches', SearchJobs::tally($app));
    check($copy([]) !== null);
    same('Added 1 searches', SearchJobs::tally($app), 'la visita de verdad sí cuenta');
});

test('una petición adelantada no se apunta en el registro de visitas', function (): void {
    $app = testApp();
    $record = static function (array $more) use ($app): void {
        $request = Request::create('GET', '/algo', [], [], $more + ['user-agent' => 'Mozilla/5.0 Chrome/140', 'referer' => 'https://www.perplexity.ai/search?q=x']);
        VisitLog::record($app->site(), $request, 200, false, $app->clock());
    };
    $record(['sec-purpose' => 'prefetch;anonymous-client-ip']);
    same([], glob($app->site()->path('logs') . '/visits-*.tsv') ?: []);
    $record([]);
    same(1, count(glob($app->site()->path('logs') . '/visits-*.tsv') ?: []));
});

test('una petición adelantada no suma redirecciones ni páginas no encontradas', function (): void {
    $app = cmsApp(['cms'], [], false);
    $app->db()->insert('redirects', ['source' => 'viejo', 'target' => '/nuevo', 'code' => 301, 'hits' => 0, 'active' => 1, 'created_at' => $app->clock()->sql()]);
    $web = new TestClient($app);
    $ahead = ['sec-purpose' => 'prefetch'];
    // 503 y no 404: una caché delante de PHP guarda los 404 y se lo daría a quien después debía llegar a la redirección.
    foreach (['/viejo', '/no-existe'] as $uri) {
        $r = $web->get($uri, $ahead);
        same(503, $r->status, $uri . ': el navegador la descarta y la pide al abrirla');
        contains('no-store', (string) $r->headers['Cache-Control']);
    }
    same(0, (int) $app->db()->value('SELECT hits FROM {redirects}'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {not_found}'));
    same(301, $web->get('/viejo')->status);
    $web->get('/no-existe');
    same(1, (int) $app->db()->value('SELECT hits FROM {redirects}'));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM {not_found}'));
});

test('con un aviso pendiente, lo adelantado se rechaza y el aviso sigue ahí para la página que se abra', function (): void {
    $app = aifecCartApp(['modules' => ['cms'], 'settings' => []]);
    cmsInsertPage($app, ['title' => 'Quiénes somos']);
    $buyer = new TestClient($app);
    $back = (string) $buyer->post('/carrito/add', ['product_id' => 999999, 'qty' => 1])->headers['Location'];
    $mark = $app->cookieName('nc');
    check(isset($buyer->cookies[$mark]), 'hay un aviso pendiente');
    foreach (['/quienes-somos', $back] as $uri) {
        $r = $buyer->get($uri, ['sec-purpose' => 'prefetch']);
        same(503, $r->status, $uri);
        contains('no-store', (string) $r->headers['Cache-Control']);
    }
    check(isset($buyer->cookies[$mark]), 'el aviso no se ha gastado');
    same(200, $buyer->get($back)->status);
    check(!isset($buyer->cookies[$mark]), 'lo consume la página de verdad');
    same(200, $buyer->get('/quienes-somos', ['sec-purpose' => 'prefetch'])->status, 'sin nada pendiente sí se adelanta');
});

test('el panel no atiende peticiones adelantadas, tampoco con su dirección escondida', function (): void {
    $app = testApp(['settings' => ['security.admin_path' => 'panel-4k7x']]);
    $app->boot();
    $web = new TestClient($app);
    same(503, $web->get('/panel-4k7x', ['sec-purpose' => 'prefetch'])->status);
    check($web->get('/panel-4k7x')->status !== 503, 'abierta de verdad responde como siempre');
});
