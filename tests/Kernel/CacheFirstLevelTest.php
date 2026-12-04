<?php
/**
 * AIFEC — pruebas del primer nivel de la caché (APCu) delante de los ficheros.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Cli\Console;
use Aifec\Kernel\ApcuStore;
use Aifec\Kernel\Cache;
use Aifec\Kernel\Clock;
use Aifec\Kernel\PageCache;
use Aifec\Kernel\Request;
use Aifec\Kernel\SiteResolver;

require_once __DIR__ . '/../support.php';
require_once __DIR__ . '/../Perf/helpers.php';
require_once __DIR__ . '/../Install/support.php';
require_once __DIR__ . '/apcu-fake.php';

/** Ejecuta la prueba con APCu disponible (la de mentira, si este PHP no trae la extensión). */
function cfWithApcu(callable $body): void
{
    $fake = !extension_loaded('apcu');
    if ($fake) {
        $GLOBALS['aifecApcuFake'] = [];
    }
    try {
        if (ApcuStore::available()) {
            $body();
        }
    } finally {
        if ($fake) {
            unset($GLOBALS['aifecApcuFake']);
        }
    }
}

/** La caché de «una petición web» (con APCu) o de «la consola» (sin ella) sobre la misma carpeta. */
function cfCache(string $dir, bool $apcu = true, int $later = 0): Cache
{
    return new Cache($dir, new Clock(testNow() + $later), $apcu ? new ApcuStore() : null);
}

/** El fichero de la caché que contiene ese texto. */
function cfFile(string $dir, string $needle): string
{
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (strpos((string) file_get_contents((string) $file), $needle) !== false) {
            return str_replace('\\', '/', (string) $file);
        }
    }
    throw new \RuntimeException('No hay ningún fichero de caché con «' . $needle . '»');
}

/** Cambia el contenido del fichero SIN cambiar su sello: quien siga leyendo «original» no ha leído el fichero. */
function cfTamper(string $file): void
{
    file_put_contents($file, str_replace('original', 'cambiado', (string) file_get_contents($file)));
}

test('con APCu, lo guardado se sirve a la petición siguiente desde la memoria compartida', function (): void {
    cfWithApcu(static function (): void {
        $dir = tmpDir('aifec-cf');
        cfCache($dir)->set('menu', 'valor-original');
        cfTamper(cfFile($dir, 'valor-original'));
        same('valor-original', cfCache($dir)->get('menu'), 'sale de APCu');
        same('valor-cambiado', cfCache($dir, false)->get('menu'), 'y sin APCu, del fichero');
    });
});

test('lo que escribe quien no comparte APCu (la consola) se ve en la petición siguiente y sube a APCu', function (): void {
    cfWithApcu(static function (): void {
        $dir = tmpDir('aifec-cf');
        cfCache($dir)->set('menu', 'valor-viejo');
        same('valor-viejo', cfCache($dir)->get('menu'));
        cfCache($dir, false)->set('menu', 'nuevo-original');
        same('nuevo-original', cfCache($dir)->get('menu'), 'nunca se sirve lo anterior');
        cfTamper(cfFile($dir, 'nuevo-original'));
        same('nuevo-original', cfCache($dir)->get('menu'), 'el acierto del segundo nivel subió al primero');
    });
});

test('borrar, vaciar o quitar el fichero a mano deja de servir lo que hay en APCu', function (): void {
    cfWithApcu(static function (): void {
        $dir = tmpDir('aifec-cf');
        cfCache($dir)->set('a', 'uno-original');
        cfCache($dir, false)->delete('a');
        same(null, cfCache($dir)->get('a'), 'borrado desde la consola');

        cfCache($dir)->set('b', 'dos-original');
        cfCache($dir, false)->flush();
        same(null, cfCache($dir)->get('b'), 'caché vaciada desde la consola');

        cfCache($dir)->set('c', 'tres-original');
        unlink(cfFile($dir, 'tres-original'));
        same(null, cfCache($dir)->get('c'), 'fichero quitado a mano');
    });
});

test('con APCu se siguen comprobando las etiquetas y la caducidad', function (): void {
    cfWithApcu(static function (): void {
        $dir = tmpDir('aifec-cf');
        cfCache($dir)->set('lista', 'valor-original', 600, ['catalog']);
        same('valor-original', cfCache($dir)->get('lista'));
        same(null, cfCache($dir, true, 601)->get('lista'), 'caducada');

        cfCache($dir)->set('lista', 'valor-original', 600, ['catalog']);
        cfCache($dir, false)->flushTags(['catalog']);
        same(null, cfCache($dir)->get('lista'), 'etiqueta invalidada');
    });
});

test('borrar quita también la entrada de APCu', function (): void {
    cfWithApcu(static function (): void {
        $dir = tmpDir('aifec-cf');
        cfCache($dir)->set('a', 'valor-original');
        $file = cfFile($dir, 'valor-original');
        $code = (string) file_get_contents($file);
        cfCache($dir)->delete('a');
        file_put_contents($file, $code);
        cfTamper($file);
        same('valor-cambiado', cfCache($dir)->get('a'), 'no queda copia en APCu');
    });
});

test('solo usa APCu el sitio que lo pide en su configuración, y si la extensión está encendida', function (): void {
    $read = static function (array $config): array {
        $app = testApp($config === [] ? [] : ['config' => $config]);
        $app->cache()->set('menu', 'valor-original');
        cfTamper(cfFile($app->site()->path('cache'), 'valor-original'));

        return [$app, perfNext($app)->cache()->get('menu')];
    };
    cfWithApcu(static function () use ($read): void {
        same('valor-cambiado', $read([])[1], 'por defecto, solo ficheros');
        [$app, $value] = $read(['apcu' => true]);
        same('valor-original', $value, 'con apcu en config.php, primer nivel');
        if (!extension_loaded('apcu')) {
            unset($GLOBALS['aifecApcuFake']);
            same('valor-cambiado', perfNext($app)->cache()->get('menu'), 'sin la extensión, ficheros y sin error');
            $GLOBALS['aifecApcuFake'] = [];
        }
    });
});

test('la página guardada se sirve desde APCu antes de arrancar la aplicación', function (): void {
    cfWithApcu(static function (): void {
        $app = testApp(['config' => ['apcu' => true]]);
        $request = Request::create('GET', '/quienes-somos', [], [], ['user-agent' => 'Mozilla/5.0 (Windows NT 10.0)']);
        $request->host = 'tienda.test';
        $request->secure = true;
        $app->cache()->set((string) PageCache::key($app->site(), $request), ['b' => 'cuerpo-original', 'h' => ['Content-Type' => 'text/html']], 600, ['pages']);
        cfTamper(cfFile($app->site()->path('cache'), 'cuerpo-original'));
        $response = PageCache::serve($app->site(), $request, $app->clock());
        check($response !== null, 'hay copia');
        same('cuerpo-original', $response->body);
    });
});

test('site:config enciende y apaga apcu', function (): void {
    [$root, $data] = aifecInstEmpty();
    $io = new Console(false);
    same(0, $io->run(['aifec', 'site:create', 'main', '--url=https://tienda.test', '--admin-email=ana@tienda.test', '--modules=tax'], $root, $data), $io->output);
    same(0, $io->run(['aifec', 'site:config', 'main', 'apcu=1'], $root, $data), $io->output);
    SiteResolver::forget();
    same(true, SiteResolver::load($data, 'main')->get('apcu'));
    same(0, $io->run(['aifec', 'site:config', 'main', 'apcu=0'], $root, $data), $io->output);
    same(false, (require $data . '/main/config.php')['apcu']);
    same(2, $io->run(['aifec', 'site:config', 'main', 'apcu=quizá'], $root, $data));
});
