<?php
/**
 * AIFEC — proceso aparte del validador de plugins: ejecuta las comprobaciones en el sitio de pruebas que le preparan.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || !isset($argv[1])) {
    exit(2);
}
$spec = json_decode((string) file_get_contents($argv[1]), true);
if (!is_array($spec)) {
    exit(2);
}
$dir = dirname(str_replace('\\', '/', $argv[1]));

require $spec['code'] . '/core/bootstrap.php';

$sandbox = \Aifec\Modules\Plugins\Sandbox::fromExport($spec['sandbox']);
$host = $sandbox->app();
$host->makeCurrent();
$host->boot();
$host->i18n()->setLocale((string) $spec['locale']);
$plugins = new \Aifec\Modules\Plugins\Plugins($host);
$plugins->useTempBase($dir);
touch($dir . '/ready');

$checks = new \Aifec\Modules\Plugins\DynamicChecks($plugins, $sandbox->root(), (string) $spec['id'], (array) $spec['manifest']);
file_put_contents($dir . '/result.json', (string) json_encode($checks->measureIn($sandbox), JSON_INVALID_UTF8_SUBSTITUTE));
