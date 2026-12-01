<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/PluginsKit.php';

use Aifec\Modules\Plugins\DynamicChecks;

pluginsTest('ejecutar un plugin para comprobarlo: otro proceso, sin red, sin procesos, sin entorno y sin leer la tienda', function (): void {
    $root = pluginsRoot();
    $app = pluginsApp($root);
    $secret = $root . '/secreto-de-la-tienda.txt';
    file_put_contents($secret, 'no se lee');
    putenv('AIFEC_TEST_ENTORNO=visible');
    // Un paquete inocuo que solo cuenta qué le dejan hacer.
    $code = "    \$seen = [function_exists('curl_init'), function_exists('fsockopen'), function_exists('proc_open'), function_exists('exec'),\n"
        . "        (bool) ini_get('allow_url_fopen'), @file_get_contents(" . var_export($secret, true) . ") !== false, getenv('AIFEC_TEST_ENTORNO') !== false];\n"
        . "    \$app->hooks()->filter('home.sections', static function (\$sections) use (\$seen) {\n"
        . "        throw new \\RuntimeException('permisos=' . implode('', array_map('intval', \$seen)));\n"
        . '    });';
    pluginsMake($root, 'curioso', ['files' => ['hooks.php' => pluginsHooks($code)]]);
    $manifest = (array) json_decode((string) file_get_contents($root . '/plugins/curioso/plugin.json'), true);

    $result = (new DynamicChecks(pluginsSvc($app), $root, 'curioso', $manifest))->run();
    putenv('AIFEC_TEST_ENTORNO');

    same(true, $result['ran']);
    contains('permisos=0000000', implode("\n", array_column($result['findings'], 'message')));
    check(!class_exists('Aifec\\Plugins\\Curioso\\Cargado', false), 'en este proceso no se ha cargado nada suyo');
    same('no se lee', file_get_contents($secret));
});

pluginsTest('revisar desde el panel solo lee el código; activar es lo que lo comprueba en ejecución', function (): void {
    $root = pluginsRoot();
    pluginsMake($root, 'solo-leer', ['files' => ['hooks.php' => pluginsHooks("    throw new \\RuntimeException('solo salta si se ejecuta');")]]);
    $app = pluginsApp($root);
    $web = adminClient($app);
    $web->get('/admin/plugins');
    same(302, $web->post('/admin/plugins/solo-leer/validate', ['_token' => aifecToken($web)])->status);
    $report = pluginsSvc($app)->reports()['solo-leer'];
    same(false, $report['dynamic']);
    same(true, $report['ok'], 'leído, nada lo impide');
    notContains('solo salta si se ejecuta', pluginsMessages($report));
    contains('no se ha ejecutado nada', $web->follow()->body);

    $enabled = pluginsSvc($app)->enable('solo-leer');
    same(false, $enabled['ok'], 'al activarlo se ejecuta aparte y se ve que no arranca');
    same(true, pluginsSvc($app)->reports()['solo-leer']['dynamic']);
});

pluginsTest('sin forma de abrir un proceso aparte no se ejecuta aquí dentro: queda avisado', function (): void {
    $root = pluginsRoot();
    pluginsMake($root, 'sin-consola', ['files' => ['hooks.php' => pluginsHooks("    throw new \\RuntimeException('solo salta si se ejecuta');")]]);
    $app = testApp(['root' => $root, 'config' => ['plugins' => ['php_cli' => $root . '/no-existe/php']]]);
    $app->boot();
    $report = pluginsSvc($app)->validate('sin-consola');
    same(false, $report['dynamic']);
    same('unavailable', $report['measured']['dynamic']);
    same(true, $report['ok']);
    same(['C10'], pluginsFailed($report, 'warning'));
    notContains('solo salta si se ejecuta', pluginsMessages($report));
});
