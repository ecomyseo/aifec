<?php
/**
 * AIFEC — pruebas de la precarga de OPcache: qué entra, el guion y los avisos de reiniciar PHP-FPM.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Cli\Console;
use Aifec\Http\FakeHttpClient;
use Aifec\Kernel\App;
use Aifec\Kernel\Clock;
use Aifec\Kernel\Preload;
use Aifec\Kernel\Site;

require_once __DIR__ . '/../support.php';
require_once __DIR__ . '/../Install/support.php';
require_once __DIR__ . '/../../modules/plugins/tests/PluginsKit.php';

/**
 * Ejecuta el guion en un PHP con OPcache.
 *
 * @return array{0:int,1:string,2:array<string,int>} código de salida, salida y recuento
 */
function plRun(string $script): array
{
    $extra = function_exists('opcache_invalidate') ? '' : '-d zend_extension=opcache ';
    $output = [];
    $code = 1;
    exec(escapeshellarg(PHP_BINARY) . ' ' . $extra . '-d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.file_update_protection=0 '
        . escapeshellarg(__DIR__ . '/preload-probe.php') . ' ' . escapeshellarg($script) . ' 2>&1', $output, $code);
    $count = json_decode((string) end($output), true);

    return [$code, implode("\n", $output), is_array($count) ? $count : []];
}

test('solo se precargan clases del núcleo y de los módulos que vienen con AIFEC', function (): void {
    $root = tmpDir('aifec-pl');
    foreach ([
        'core/src/Kernel/App.php', 'core/src/Cli/Console.php', 'core/src/Install/Commands.php', 'core/src/helpers.php',
        'modules/tax/src/Rates.php', 'modules/tax/src/formal.php', 'modules/tax/src/tests/RatesTest.php', 'modules/tax/tests/OtherTest.php',
        'modules/off/src/Off.php', 'plugins/ajeno/src/Ajeno.php',
    ] as $file) {
        if (!is_dir(dirname($root . '/' . $file))) {
            mkdir(dirname($root . '/' . $file), 0777, true);
        }
        file_put_contents($root . '/' . $file, "<?php\n");
    }
    same([$root . '/core/src/Kernel/App.php', $root . '/modules/tax/src/Rates.php'], Preload::files($root, [$root . '/core', $root . '/modules/tax', $root . '/plugins/ajeno']));
});

test('el guion compila lo que hay y un fichero que falta o está roto no impide arrancar', function (): void {
    $dir = tmpDir('aifec-pl');
    file_put_contents($dir . '/Buena.php', "<?php\nfinal class AifecPreloadBuena\n{\n}\n");
    file_put_contents($dir . '/Rota.php', "<?php\nfinal class {\n");
    check(Preload::write($dir, [$dir . '/NoEsta.php', $dir . '/Rota.php', $dir . '/Buena.php']), 'se escribe');
    [$code, $out, $count] = plRun(Preload::path($dir));
    same(0, $code, $out);
    same(['total' => 3, 'compiled' => 1], $count, $out);
    contains('AIFEC preload: ' . $dir . '/Rota.php', $out);
    notContains('NoEsta', $out);
});

test('opcache:preload escribe el guion con el núcleo y los módulos activos, compila entero y avisa al cambiar', function (): void {
    [$root, $data] = aifecInstEmpty();
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $run = static function (array $args) use ($root, $data): array {
        $io = new Console(false);

        return [$io->run(array_merge(['aifec'], $args), $root, $data), $io->output];
    };
    [$code, $out] = $run(['opcache:preload']);
    same(2, $code, 'sin sitios no hay nada que precargar: ' . $out);
    [$code, $out] = $run(['site:create', 'main', '--url=https://tienda.test', '--admin-email=ana@tienda.test', '--modules=plugins,tax']);
    same(0, $code, $out);
    [$code, $out] = $run(['migrate']);
    notContains('opcache', $out);
    [$code, $out] = $run(['plugin:disable', 'tax']);
    same(0, $code, $out);
    notContains('PHP-FPM', $out);
    [$code, $out] = $run(['plugin:enable', 'tax']);
    same(0, $code, $out);

    [$code, $out] = $run(['opcache:preload']);
    same(0, $code, $out);
    contains('opcache.preload=' . Preload::path($data), $out);
    contains('opcache.preload_user=', $out);
    contains('Restart PHP-FPM', $out);
    $script = (string) file_get_contents(Preload::path($data));
    contains("'" . $root . "/core/src/Kernel/App.php'", $script);
    contains($root . '/modules/tax/src/', $script);
    notContains($root . '/modules/catalog/', $script);
    notContains('/core/src/Cli/', $script);
    notContains('/core/src/Install/', $script);

    [$code, $out, $count] = plRun(Preload::path($data));
    same(0, $code, $out);
    notContains('AIFEC preload:', $out);
    notContains('Fatal', $out);
    check(isset($count['total']) && $count['total'] > 50, 'hay clases: ' . $out);
    same($count['total'], $count['compiled'], 'compilan todas');

    [$code, $out] = $run(['migrate']);
    contains('run «php aifec opcache:preload» and restart PHP-FPM', $out);
    [$code, $out] = $run(['plugin:disable', 'tax']);
    same(0, $code, $out);
    contains('reinicia PHP-FPM', $out);
    [$code, $out] = $run(['plugin:enable', 'tax']);
    same(0, $code, $out);
    contains('reinicia PHP-FPM', $out);
});

pluginsTest('con la precarga en uso, activar un complemento de terceros no pide reiniciar nada', function (): void {
    $root = pluginsRoot();
    pluginsMake($root, 'aviso-no');
    $first = pluginsApp($root);
    $data = tmpDir('aifec-pl-data');
    mkdir($data . '/test', 0777, true);
    $app = new App(new Site('test', $data . '/test', $first->site()->config, '', 'tienda.test'), $root, ['clock' => new Clock(testNow()), 'http' => new FakeHttpClient(), 'log_files' => false, 'public_dir' => $first->publicDir()]);
    $app->makeCurrent();
    $app->boot();
    check(Preload::write($data, []), 'precarga en uso');
    $svc = pluginsSvc($app);
    $result = $svc->activate('aviso-no');
    same(true, $result['ok'], (string) $result['message']);
    notContains('PHP-FPM', (string) $result['message']);
    $result = $svc->disable('aviso-no');
    same(true, $result['ok'], (string) $result['message']);
    notContains('PHP-FPM', (string) $result['message']);
});
