<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Http\CurlHttpClient;
use Aifec\Http\HttpException;
use Aifec\Http\HttpRequest;
use Aifec\Http\PublicDestination;

test('salida restringida: reconoce lo que no es internet pública, también escrito de otras formas', function (): void {
    $bad = [
        '127.0.0.1', '127.1', '2130706433', '0x7f000001', '10.0.0.5', '172.20.1.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0',
        '::1', '[::1]', '::ffff:127.0.0.1', 'fd00::1', 'fe80::1', '64:ff9b::7f00:1', '2002:7f00:1::', 'localhost', 'localhost.', 'a.localhost',
        'nas.local', 'db.internal', '%31%32%37.0.0.1', '',
    ];
    foreach ($bad as $host) {
        check(PublicDestination::forbiddenHost($host), 'debería estar prohibido: ' . $host);
    }
    foreach (['example.com', 'ñandú.es', '8.8.8.8', '2606:4700:4700::1111', 'cdn.tienda.test'] as $host) {
        check(!PublicDestination::forbiddenHost($host), 'debería valer: ' . $host);
    }
    check(!PublicDestination::forbiddenHost('NAS.local.', ['nas.local']), 'un nombre autorizado en la configuración vale');
});

test('salida restringida: se decide con las IP resueltas antes de conectar', function (): void {
    $names = [
        'publica.test' => ['93.184.216.34'], 'interna.test' => ['127.0.0.1'], 'mezcla.test' => ['93.184.216.34', '10.0.0.1'],
        'nada.test' => [], 'erp.casa.test' => ['192.168.1.10'],
    ];
    $sent = 0;
    $client = new CurlHttpClient('t', false, null, '', static function ($ch) use (&$sent): array {
        ++$sent;

        return ['ok', 0, ''];
    }, static function (string $host) use ($names): array {
        return $names[$host] ?? [];
    }, ['erp.casa.test']);

    $bad = [
        'http://interna.test/', 'https://mezcla.test/a', 'https://nada.test/', 'http://127.0.0.1/', 'http://127.1/', 'http://[::1]/',
        'http://usuario:clave@publica.test/', 'ftp://publica.test/', "http://publica.test/\r\nHost: otro", 'http://publica.test\\@interna.test/',
    ];
    foreach ($bad as $url) {
        throws(static function () use ($client, $url): void {
            $client->send(HttpRequest::get($url)->restricted());
        }, HttpException::class, $url);
    }
    same(0, $sent, 'ninguna llegó a salir');

    same('ok', $client->send(HttpRequest::get('https://publica.test/a?b=1')->restricted(100))->body);
    same('ok', $client->send(HttpRequest::get('http://erp.casa.test:8080/stock')->restricted())->body);
    same('ok', $client->send(HttpRequest::get('http://interna.test/')) ->body, 'sin restricción (direcciones fijas del código) no cambia nada');
    same(3, $sent);
});

test('salida restringida: la descarga se corta al pasar del máximo', function (): void {
    $buffer = '';
    $over = false;
    $sink = CurlHttpClient::sink(10, $buffer, $over);
    same(6, $sink(null, 'abcdef'));
    same(4, $sink(null, 'ghij'));
    same('abcdefghij', $buffer);
    same(0, $sink(null, 'k'), 'devolver 0 corta la transferencia');
    check($over);
    same('', $buffer, 'lo que se llevaba bajado se tira');
});
