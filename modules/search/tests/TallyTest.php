<?php
/**
 * AIFEC — pruebas de las búsquedas apuntadas para sumarlas después: la página de resultados no escribe en la base de datos,
 * se guarda en la caché de página y sus visitas desde la caché también cuentan.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\PageCache;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;
use Aifec\Kernel\Tally;
use Aifec\Modules\Search\SearchController;
use Aifec\Modules\Search\SearchJobs;

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../../tests/Perf/helpers.php';

if (!function_exists('tallyServe')) {
    /** La misma visita, servida de la caché de página sin arrancar nada (o null si no hay copia). */
    function tallyServe(App $app, string $uri, string $method = 'GET'): ?Response
    {
        $request = Request::create($method, $uri, [], [], ['sec-fetch-site' => 'same-origin', 'user-agent' => 'AifecTest/1.0']);
        $request->host = 'tienda.test';
        $request->secure = true;

        return PageCache::serve($app->site(), $request, $app->clock());
    }

    /** @return array<string,mixed>|null */
    function tallyRow(App $app, string $phrase): ?array
    {
        return $app->db()->row('SELECT hits, found, missed, outcome FROM {search_log} WHERE phrase = ?', [$phrase]);
    }

    function tallyPending(App $app): string
    {
        $all = '';
        foreach (glob($app->site()->path('logs') . '/tally-search*') ?: [] as $file) {
            $all .= (string) file_get_contents($file);
        }

        return $all;
    }
}

test('P21 · mirar los resultados no escribe en la base de datos, la página se guarda y las visitas desde la copia también cuentan', function (): void {
    $app = searchApp();
    searchShop($app);
    $web = new TestClient($app);
    $writes = $app->db()->writes;
    $r = $web->get('/buscar?q=silla');
    same(200, $r->status);
    same(0, $app->db()->writes - $writes, 'mirar los resultados no escribe');
    same(SearchController::PAGE_TTL, $r->cacheTtl);
    same('MISS', $r->headers['X-Cache']);

    $hit = tallyServe($app, '/buscar?q=silla');
    check($hit !== null, 'sale de la caché');
    same($r->body, $hit->body, 'y es la misma página');
    tallyServe($app, '/buscar?q=silla');
    check(tallyServe($app, '/buscar?q=silla', 'HEAD') !== null, 'un HEAD también sale');
    same(null, tallyRow($app, 'silla'), 'aún sin sumar');

    same('Added 3 searches', SearchJobs::tally($app), 'la visita y las dos desde la copia; el HEAD no');
    $row = tallyRow($app, 'silla');
    same(3, (int) $row['hits']);
    same(3, (int) $row['found']);
    same('exact', (string) $row['outcome']);
    same('', tallyPending($app), 'lo sumado no se queda');
    same('Added 0 searches', SearchJobs::tally($app), 'y no se suma dos veces');
    same(3, (int) tallyRow($app, 'silla')['hits']);
});

test('P21 · la página guardada deja de valer cuando cambia el índice, y lo que no convence no se guarda', function (): void {
    $app = searchApp();
    searchShop($app);
    $web = new TestClient($app);
    $web->get('/buscar?q=silla');
    check(tallyServe($app, '/buscar?q=silla') !== null);
    $app->invalidate(['search']);
    same(null, tallyServe($app, '/buscar?q=silla'), 'sinónimos o índice nuevos');
    $web->get('/buscar?q=silla');
    $app->invalidate(['catalog']);
    same(null, tallyServe($app, '/buscar?q=silla'), 'cambios en el catálogo');

    $nothing = $web->get('/buscar?q=zapatillas');
    same(0, $nothing->cacheTtl, 'sin resultados no se guarda: cualquiera podría llenar el disco inventando frases');
    SearchJobs::tally($app);
    same(1, (int) tallyRow($app, 'zapatillas')['missed'], 'pero sí se apunta');
    same(0, $web->get('/buscar?q=silla&significado=1')->cacheTtl, 'ni la que pide la IA dentro de la petición');
});

test('P21 · mientras el orden espere el vector de la consulta la página no se guarda', function (): void {
    [$app] = searchAiApp(['search.vectors' => true]);
    searchShop($app);
    $web = new TestClient($app);
    check(searchService($app)->vectorsOn(), 'los vectores están en marcha');
    searchWork($app);
    $first = $web->get('/buscar?q=silla');
    same(0, $first->cacheTtl, 'su orden aún va a cambiar');
    same(0, $web->get('/buscar?q=silla')->cacheTtl, 'tampoco la segunda vez, aunque la respuesta esté recordada');
    searchWork($app);
    // En otro proceso, como en el servidor: lo recordado dentro de una petición no pasa a la siguiente.
    $next = new TestClient(perfNext($app));
    same(SearchController::PAGE_TTL, $next->get('/buscar?q=silla')->cacheTtl, 'con el vector calculado ya se guarda');
});

test('P21 · lo que parece un dato personal no llega a escribirse en el apunte', function (): void {
    $app = searchApp();
    searchShop($app);
    $web = new TestClient($app);
    $web->get('/buscar?q=' . rawurlencode('silla ana@cliente.test'));
    $web->get('/buscar?q=' . rawurlencode('999 000 001'));
    notContains('cliente', tallyPending($app));
    notContains('999 000', tallyPending($app));
    SearchJobs::tally($app);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {search_log}'));
});

test('P21 · quien cambia la respuesta por otra no pierde el apunte, y las lecturas del panel suman antes lo pendiente', function (): void {
    $app = searchApp();
    searchShop($app);
    $app->hooks()->filter('response', static function ($response, Request $request) {
        if ($request->path !== '/buscar') {
            return $response;
        }
        $other = new Response('texto', 200, ['Content-Type' => 'text/plain']);

        return $other->cacheable(300, ['search']);
    }, 50);
    $web = new TestClient($app);
    same('texto', $web->get('/buscar?q=silla')->body);
    same('texto', tallyServe($app, '/buscar?q=silla')->body);
    $top = searchService($app)->log()->top(7, false);
    same(['silla'], array_column($top, 'phrase'));
    same(2, $top[0]['hits']);
});

test('P21 · una tanda que falla al sumar se queda entera para la próxima vez', function (): void {
    $app = searchApp();
    searchShop($app);
    (new TestClient($app))->get('/buscar?q=silla');
    $failed = false;
    try {
        Tally::drain($app->site(), 'search', static function (): void {
            throw new RuntimeException('sin base de datos');
        });
    } catch (RuntimeException $e) {
        $failed = true;
    }
    check($failed, 'el fallo se ve');
    same(1, searchService($app)->log()->flush());
    same(1, (int) tallyRow($app, 'silla')['hits']);
});
