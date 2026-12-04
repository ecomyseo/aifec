<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\Cache;
use Aifec\Kernel\Clock;
use Aifec\Kernel\PageCache;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

require_once __DIR__ . '/../Perf/helpers.php';
require_once __DIR__ . '/../../modules/catalog/tests/helpers.php';
require_once __DIR__ . '/../../modules/orders/tests/helpers.php';
require_once __DIR__ . '/../../modules/cms/tests/helpers.php';

/** La copia que serviría el servidor antes de arrancar la aplicación. */
function ccServe(App $app, string $uri): ?Response
{
    $request = Request::create('GET', $uri, [], [], ['sec-fetch-site' => 'same-origin', 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0)']);
    $request->host = 'tienda.test';
    $request->secure = true;

    return PageCache::serve($app->site(), $request, $app->clock());
}

/** Una carpeta de caché vacía y su caché: cada llamada a ccCache() sobre ella es «otro proceso». */
function ccCache(string $dir): Cache
{
    return new Cache($dir, new Clock(testNow()));
}

test('subir una etiqueta no deshace la subida que otro proceso hizo mientras tanto', function (): void {
    $dir = tmpDir('aifec-cc');
    $long = ccCache($dir);
    $long->tagVersion('catalog');            // ya tiene las versiones cargadas
    ccCache($dir)->flushTags(['catalog']);   // otro proceso cambia el catálogo
    $long->flushTags(['cms']);               // y este, después, el contenido
    same(1, ccCache($dir)->tagVersion('catalog'), 'la subida del otro proceso sigue');
    same(1, ccCache($dir)->tagVersion('cms'));
});

test('lo guardado por una petición que estaba en marcha al cambiar sus datos nace caducado', function (): void {
    $dir = tmpDir('aifec-cc');
    $render = ccCache($dir);
    $render->snapshot();                       // empieza la petición y lee el dato
    ccCache($dir)->flushTags(['catalog']);     // el dato cambia antes de que acabe
    $render->flushTags(['cms']);               // aunque ella misma invalide otra cosa
    $render->set('pagina', 'viejo', 60, ['catalog']);
    same(null, ccCache($dir)->get('pagina'), 'la copia con el dato viejo no se sirve');

    $render->snapshot();
    $render->set('pagina', 'nuevo', 60, ['catalog']);
    same('nuevo', ccCache($dir)->get('pagina'));
});

test('lo que escribe una petición en marcha después de vaciar la caché no vuelve a valer', function (): void {
    $dir = tmpDir('aifec-cc');
    $render = ccCache($dir);
    $render->set('antes', 1);
    $render->snapshot();
    ccCache($dir)->flush();
    $render->set('pagina', 'vieja', 60, ['catalog']);
    $render->set('sin-etiquetas', 'vieja');
    same(null, ccCache($dir)->get('pagina'));
    same(null, ccCache($dir)->get('sin-etiquetas'));
    same(null, ccCache($dir)->get('antes'));

    $after = ccCache($dir);
    $after->set('pagina', 'nueva', 60, ['catalog']);
    same('nueva', ccCache($dir)->get('pagina'), 'lo escrito después sí vale');
});

test('la página que se pinta mientras cambia el catálogo no se queda guardada', function (): void {
    $app = aifecCartApp(['modules' => ['cms']]);
    cmsInsertPage($app, ['title' => 'Quiénes somos', 'blocks' => [['type' => 'paragraph', 'attrs' => ['html' => 'Somos una tienda pequeña.']]]]);
    $app->cache()->flush(); // como un proceso recién arrancado: sin ninguna versión leída todavía
    $changed = false;
    // Otro proceso (la consola, el panel en otra petición) invalida las páginas mientras esta se está pintando.
    $app->hooks()->on('response', static function (Response $response) use ($app, &$changed): Response {
        if (!$changed) {
            $changed = true;
            (new Cache($app->site()->path('cache'), $app->clock()))->flushTags(['pages']);
        }

        return $response;
    });
    $client = new TestClient($app);
    $client->get('/quienes-somos');
    check($changed, 'el cambio llegó a mitad de la petición');
    same(null, ccServe($app, '/quienes-somos'), 'la copia no se sirve');
    same('MISS', $client->get('/quienes-somos')->headers['X-Cache']);
    check(ccServe($app, '/quienes-somos') !== null, 'sin cambios a mitad, la copia sí vale');
});

test('lo que reescribe otro proceso se lee nuevo aunque OPcache no vuelva a mirar el disco', function (): void {
    // El PHP de las pruebas no siempre carga OPcache: la comprobación va en un PHP aparte que sí la carga.
    $extra = function_exists('opcache_invalidate') ? '' : '-d zend_extension=opcache ';
    $dir = tmpDir('aifec-cc');
    $command = escapeshellarg(PHP_BINARY) . ' ' . $extra . '-d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 '
        . '-d opcache.file_update_protection=0 ' . escapeshellarg(__DIR__ . '/cache-opcache-probe.php') . ' ' . escapeshellarg($dir);
    $output = [];
    $code = 1;
    exec($command . ' 2>&1', $output, $code);
    $result = json_decode((string) end($output), true);
    check($code === 0 && is_array($result), 'la comprobación corre: ' . implode(' | ', $output));
    check($result['opcache'], 'con OPcache cargada');
    same('viejo', $result['sin_sello'], 'la OPcache de la prueba de verdad no mira el disco');
    same('nuevo', $result['entrada'], 'la entrada reescrita se lee nueva');
    same(1, $result['etiqueta'], 'la versión subida por otro proceso se ve');
    same(['v' => 2], $result['fichero'], 'y los ficheros del arranque (import) también');
});
