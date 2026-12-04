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
use Aifec\Kernel\PageCache;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

require_once __DIR__ . '/../../modules/catalog/tests/helpers.php';
require_once __DIR__ . '/../../modules/orders/tests/helpers.php';
require_once __DIR__ . '/../../modules/cms/tests/helpers.php';

function pcgServe(App $app, string $uri, string $encoding, string $method = 'GET'): ?Response
{
    $headers = ['sec-fetch-site' => 'same-origin', 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0)'];
    if ($encoding !== '') {
        $headers['accept-encoding'] = $encoding;
    }
    $request = Request::create($method, $uri, [], [], $headers);
    $request->host = 'tienda.test';
    $request->secure = true;

    return PageCache::serve($app->site(), $request, $app->clock());
}

test('la copia guardada se sirve ya comprimida a quien la admite, y es la misma página', function (): void {
    $app = aifecCartApp(['modules' => ['cms']]);
    cmsInsertPage($app, ['title' => 'Quiénes somos', 'blocks' => [['type' => 'paragraph', 'attrs' => ['html' => str_repeat('Somos una tienda pequeña. ', 200)]]]]);
    $first = (new TestClient($app))->get('/quienes-somos');
    same('MISS', $first->headers['X-Cache']);

    foreach (['gzip', 'gzip, deflate, br', 'br;q=1.0, GZIP;q=0.8', '*'] as $encoding) {
        $hit = pcgServe($app, '/quienes-somos', $encoding);
        same('gzip', $hit->headers['Content-Encoding'] ?? '', $encoding);
        contains('Accept-Encoding', $hit->headers['Vary'] ?? '', $encoding);
        check(strlen($hit->body) < strlen($first->body) / 2, $encoding . ': pesa menos de la mitad');
        same($first->body, gzdecode($hit->body), $encoding . ': descomprimida es la misma página');
        same($first->headers['Content-Type'], $hit->headers['Content-Type']);
    }
    foreach (['', 'identity', 'deflate', 'gzip;q=0', '*, gzip;q=0'] as $encoding) {
        $hit = pcgServe($app, '/quienes-somos', $encoding);
        check(!isset($hit->headers['Content-Encoding']), '«' . $encoding . '» la recibe sin comprimir');
        contains('Accept-Encoding', $hit->headers['Vary'] ?? '', 'y quien esté delante sabe que depende de la cabecera');
        same($first->body, $hit->body);
    }
    $head = pcgServe($app, '/quienes-somos', 'gzip', 'HEAD');
    same('', $head->body);
    same('gzip', $head->headers['Content-Encoding'] ?? '');
});
