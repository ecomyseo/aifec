<?php
/**
 * AIFEC — SEO IA Connect: las pantallas del panel y el contrato AIFEC.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Plugins\SeoIaConnect\Client;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\History;
use Plugins\SeoIaConnect\Applier;

require_once __DIR__ . '/helpers.php';

test('seo-ia-connect: conectar, probar, permisos, historial, releer y desconectar desde el panel', function (): void {
    $app = sicApp(false);
    sicPlatform($app, ['estado' => ['nombre' => 'Tienda de ejemplo', 'plan' => 'pro', 'modulo_ultima' => '1.1.0']]);
    $web = adminClient($app);

    same(200, $web->get('/admin/seo-ia-connect')->status);
    $web->post('/admin/seo-ia-connect/conectar', ['_token' => aifecToken($web), 'key' => sicKey('https://ajeno.example')]);
    same(false, Client::connected($app));
    $web->get('/admin/seo-ia-connect');
    $web->post('/admin/seo-ia-connect/conectar', ['_token' => aifecToken($web), 'key' => sicKey()]);
    same(true, Client::connected($app));

    $page = $web->get('/admin/seo-ia-connect');
    same(200, $page->status);
    notContains(sicSecret(), $page->body);
    foreach (['probar', 'enviar', 'releer'] as $action) {
        $web->get('/admin/seo-ia-connect');
        $response = $web->post('/admin/seo-ia-connect/' . $action, ['_token' => aifecToken($web)]);
        same(302, $response->status, $action);
        same(200, $web->follow()->status, $action);
    }
    $page = $web->get('/admin/seo-ia-connect');
    contains('Tienda de ejemplo', $page->body);
    contains('1.1.0', $page->body);

    $page = $web->get('/admin/seo-ia-connect/permisos');
    same(200, $page->status);
    $web->post('/admin/seo-ia-connect/permisos', [
        '_token' => aifecToken($web), 'p_producto_meta_title' => 'auto', 'p_producto_tags' => 'auto', 'p_producto_name' => 'otra-cosa', 'daily_limit' => '5', 'stop' => '1',
    ]);
    same('auto', Config::mode($app, 'producto', 'meta_title'));
    same('blocked', Config::mode($app, 'producto', 'tags'));
    same('suggest', Config::mode($app, 'producto', 'name'));
    same(5, Config::dailyLimit($app));
    same(true, Config::stopped($app));

    Config::set($app, 'stop', 0);
    $product = aifecProduct($app, ['name' => 'Botella', 'meta_title' => 'Antes']);
    Applier::apply($app, [sicChange(50, 'producto', $product, 'meta_title', 'Antes', 'Después')]);
    $page = $web->get('/admin/seo-ia-connect/historial');
    same(200, $page->status);
    contains('Antes', $page->body);
    contains('Después', $page->body);
    $row = History::ofProposal($app, 50);
    same(302, $web->post('/admin/seo-ia-connect/historial/' . $row['id'] . '/deshacer', ['_token' => aifecToken($web)])->status);
    same('Antes', (string) $app->db()->value('SELECT meta_title FROM {product_i18n} WHERE product_id = ?', [$product]));
    same(200, $web->follow()->status);

    $web->get('/admin/seo-ia-connect');
    $web->post('/admin/seo-ia-connect/desconectar', ['_token' => aifecToken($web)]);
    same(false, Client::connected($app));
});

test('seo-ia-connect: sin permiso o sin ficha no se toca nada', function (): void {
    $app = sicApp();
    $web = adminClient($app, 'support');
    same(403, $web->get('/admin/seo-ia-connect')->status);
    same(403, $web->get('/admin/seo-ia-connect/permisos')->status);

    $admin = adminClient($app);
    $response = $admin->post('/admin/seo-ia-connect/desconectar', []);
    check($response->status >= 400 || $response->status === 302, 'sin ficha no pasa');
    same(true, Client::connected($app));
});

test('seo-ia-connect pasa el contrato AIFEC, también el ciclo de instalar y desinstalar', function (): void {
    $app = sicApp(false);
    $plugins = $app->service('plugins');
    $plugins->useTempBase(tmpDir());
    $report = $plugins->validate('seo-ia-connect');
    $errors = [];
    foreach ($report['checks'] as $check) {
        if (!$check['ok']) {
            $errors[] = $check['level'] . ' ' . $check['rule'] . ': ' . $check['message'] . ' ' . $check['file'] . ':' . $check['line'];
        }
    }
    same([], $errors);
    same(true, $report['ok']);
    same(true, $report['dynamic']);
    same(100, $report['score']);
    // El único servidor al que admite conectarse es el que declara.
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/plugin.json'), true);
    same([Config::HOST], $manifest['contract']['hosts']);
});
