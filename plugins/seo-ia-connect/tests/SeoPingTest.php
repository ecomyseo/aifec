<?php
/**
 * AIFEC — SEO IA Connect: el «toque» de la plataforma, y la tarea de fondo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Signer;
use Plugins\SeoIaConnect\Tasks;

require_once __DIR__ . '/helpers.php';

/** @param array<string,mixed> $post */
function sicPing(App $app, string $nonce, ?string $secret = null, int $skew = 0, array $post = []): Response
{
    $ts = (string) ($app->clock()->now() + $skew);
    $web = new TestClient($app);

    return $web->send('POST', '/seo-ia-connect/ping', $post, [
        'x-seo-site' => '7', 'x-seo-ts' => $ts, 'x-seo-nonce' => $nonce,
        'x-seo-sign' => Signer::sign($secret === null ? sicSecret() : $secret, 'POST', '/seo-ia-connect/ping', $ts, $nonce, ''),
        'sec-fetch-site' => 'cross-site',
    ]);
}

test('seo-ia-connect atiende el toque firmado, una sola vez y no más de una cada 30 segundos', function (): void {
    $app = sicApp();
    sicPlatform($app);
    same(403, sicPing($app, str_repeat('1', 32), str_repeat('b2', 32))->status, 'firma mala');
    same(403, sicPing($app, str_repeat('2', 32), null, -400)->status, 'caducado');
    same(0, count($app->http()->requests));

    $ok = sicPing($app, str_repeat('3', 32));
    same(200, $ok->status);
    same('ok', $ok->body);
    same('no-store', $ok->headers['Cache-Control']);
    $calls = count($app->http()->requests);
    check($calls > 0, 'va a preguntar a la plataforma');

    same(409, sicPing($app, str_repeat('3', 32))->status, 'mismo nonce');
    same(429, sicPing($app, str_repeat('4', 32))->status, 'demasiado seguido');
    same($calls, count($app->http()->requests));

    Config::set($app, 'last_ping', $app->clock()->now() - 31);
    same(200, sicPing($app, str_repeat('5', 32))->status);
});

test('seo-ia-connect no atiende el toque sin conexión ni con datos', function (): void {
    $app = sicApp(false);
    same(404, sicPing($app, str_repeat('1', 32))->status);

    $app = sicApp();
    sicPlatform($app);
    $ts = (string) $app->clock()->now();
    // Firmado como vacío pero con cuerpo: no se acepta ningún dato.
    $request = Request::create('POST', '/seo-ia-connect/ping', [], [], [
        'x-seo-site' => '7', 'x-seo-ts' => $ts, 'x-seo-nonce' => str_repeat('6', 32),
        'x-seo-sign' => Signer::sign(sicSecret(), 'POST', '/seo-ia-connect/ping', $ts, str_repeat('6', 32), ''),
    ], '{"valor":"x"}');
    $request->host = 'tienda.test';
    $request->secure = true;
    same(403, $app->handle($request)->status);
    same(0, count($app->http()->requests));
});

test('seo-ia-connect avanza con la tarea de fondo', function (): void {
    $app = sicApp();
    aifecProduct($app);
    sicPlatform($app);
    Tasks::work($app);
    check(count(sicSent($app, 'sync')) > 0, 'la tarea envía el catálogo');
});
