<?php
/**
 * AIFEC — SEO IA Connect: la firma, la clave y las respuestas que no se pueden creer.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Http\HttpRequest;
use Aifec\Http\HttpResponse;
use Plugins\SeoIaConnect\Client;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Signer;
use Plugins\SeoIaConnect\Sync;

require_once __DIR__ . '/helpers.php';

test('seo-ia-connect firma igual que el conector de WordPress (vector fijo)', function (): void {
    sicApp(false);
    // Calculado con Ecsc_Signer::firmar() del conector de WordPress.
    same(
        'fb6cf3d42009069b7e091051e727e78c282217ea256b0672f611589b8d3a31d0',
        Signer::sign(str_repeat('a1', 32), 'post', '/api/v1/sync', '1700000000', '00112233445566778899aabbccddeeff', '{"nombre":"Cañón","n":1}')
    );
});

test('seo-ia-connect no da por buena una firma vieja, de otro sitio o de otro cuerpo', function (): void {
    sicApp(false);
    $secret = sicSecret();
    $nonce = str_repeat('0f', 16);
    $sign = Signer::sign($secret, 'POST', '/r', '1000', $nonce, 'x');
    same(true, Signer::valid($secret, 7, '/r', 'x', '7', '1000', $nonce, $sign, 1300));
    same(false, Signer::valid($secret, 7, '/r', 'x', '7', '1000', $nonce, $sign, 1301), 'más de 300 s');
    same(false, Signer::valid($secret, 8, '/r', 'x', '7', '1000', $nonce, $sign, 1000), 'otro sitio');
    same(false, Signer::valid($secret, 7, '/r', 'y', '7', '1000', $nonce, $sign, 1000), 'otro cuerpo');
});

test('seo-ia-connect rechaza claves con servidor ajeno o secreto mal formado', function (): void {
    $app = sicApp(false);
    same(7, Client::parseKey(sicKey())['site']);
    foreach ([
        'otro servidor' => sicKey('https://ajeno.example'),
        'servidor que empieza igual' => sicKey('https://seotools.gmartos.es.ajeno.example'),
        'sin https' => sicKey('http://seotools.gmartos.es'),
        'con usuario' => sicKey('https://ajeno@seotools.gmartos.es'),
        'con puerto' => sicKey('https://seotools.gmartos.es:8443'),
        'secreto corto' => sicKey('https://seotools.gmartos.es', 7, 'abcd'),
        'secreto con mayúsculas' => sicKey('https://seotools.gmartos.es', 7, str_repeat('A1', 32)),
        'sitio no numérico' => sicKey('https://seotools.gmartos.es', '7x'),
        'sin prefijo' => substr(sicKey(), 7),
    ] as $case => $key) {
        same(null, Client::parseKey($key), $case);
        same(false, Client::connect($app, $key), $case);
    }
    same(false, Client::connected($app));
});

test('seo-ia-connect firma cada llamada, no sigue redirecciones y no guarda el secreto en claro', function (): void {
    $app = sicApp();
    sicPlatform($app, ['estado' => ['nombre' => 'Tienda de ejemplo', 'plan' => 'pro']]);
    same(true, Sync::test($app)['ok']);
    $request = $app->http()->requests[0];
    same('https://seotools.gmartos.es/api/v1/estado', $request->url);
    same(true, $request->publicOnly);
    same(
        Signer::sign(sicSecret(), 'POST', '/api/v1/estado', $request->headers['X-Seo-Ts'], $request->headers['X-Seo-Nonce'], (string) $request->body),
        $request->headers['X-Seo-Sign']
    );
    $sent = sicSent($app, 'estado')[0];
    same('aifec', $sent['plataforma']);
    same('blocked', $sent['permisos']['producto.link_rewrite']);
    same('suggest', $sent['permisos']['producto.meta_title']);
    same('https://tienda.test/seo-ia-connect/ping', $sent['url_ping']);
    same('Tienda de ejemplo', Config::arr($app, 'remote')['nombre']);
    foreach ($app->db()->select('SELECT * FROM {settings}') as $row) {
        notContains(sicSecret(), (string) json_encode($row));
    }
});

test('seo-ia-connect ignora una respuesta sin firma, con otra firma o de otra petición', function (): void {
    $app = sicApp();
    $platform = sicPlatform($app);
    $data = ['nombre' => 'Impostor', 'releer' => 1];
    $cases = [
        'sin firma' => function (array $sent, HttpRequest $request) use ($data): HttpResponse {
            return new HttpResponse(200, [], (string) json_encode($data + ['ok' => true, 'request_nonce' => $request->headers['X-Seo-Nonce']]));
        },
        'firmada con otro secreto' => function (array $sent, HttpRequest $request) use ($app, $data): HttpResponse {
            return sicSigned($app, $request, $data, 200, str_repeat('b2', 32));
        },
        'de otra petición' => function (array $sent, HttpRequest $request) use ($app, $data): HttpResponse {
            return sicSigned($app, $request, $data + ['request_nonce' => str_repeat('0', 32)]);
        },
    ];
    foreach ($cases as $case => $answer) {
        $platform['estado'] = $answer;
        $result = Sync::test($app);
        same(false, $result['ok'], $case);
        same('invalid_signature', $result['error'], $case);
        same([], $result['data'], $case);
    }
    same([], Config::arr($app, 'remote'));
    same([], Config::arr($app, 'progress'), 'el «releer» de una respuesta falsa no hace nada');
    same('invalid_signature', Config::arr($app, 'last_error')['code']);
});

test('seo-ia-connect anota un 401 sin firma y nada más', function (): void {
    $app = sicApp();
    sicPlatform($app, ['estado' => function (): HttpResponse {
        return new HttpResponse(401, [], '{"ok":false,"motivo":"firma"}');
    }]);
    $result = Sync::test($app);
    same(false, $result['ok']);
    same(401, $result['status']);
    same('firma', Config::arr($app, 'last_error')['code']);
});

test('seo-ia-connect solo enlaza una versión nueva que cuelgue de la plataforma', function (): void {
    $app = sicApp();
    $platform = sicPlatform($app, ['estado' => ['modulo_ultima' => '1.1.0', 'modulo_descarga' => 'https://ajeno.example/x']]);
    Sync::test($app);
    same(['version' => '1.1.0', 'download' => ''], Config::arr($app, 'notice'));
    $platform['estado'] = ['modulo_ultima' => '1.1.0', 'modulo_descarga' => 'https://seotools.gmartos.es/descarga/aifec'];
    Sync::test($app);
    same('https://seotools.gmartos.es/descarga/aifec', Config::arr($app, 'notice')['download']);
});
