<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../cms/tests/helpers.php';

/**
 * Los nombres de herramienta de un HTML, en orden.
 *
 * @return string[]
 */
function webmcpNames(string $html): array
{
    preg_match_all('/ toolname="([^"]*)"/', $html, $m);

    return $m[1];
}

test('una página con bloques de productos guardados en la caché no repite ningún toolname y sale igual byte a byte', function (): void {
    $app = webmcpApp([], ['cms']);
    $ids = assistantShop($app);
    $chair = ['type' => 'products', 'attrs' => ['mode' => 'manual', 'ids' => [$ids['silla_roja']]]];
    $both = ['type' => 'products', 'attrs' => ['mode' => 'manual', 'ids' => [$ids['silla_roja'], $ids['banqueta'] ?? $ids['trampa']]]];
    cmsInsertPage($app, ['title' => 'Uno', 'blocks' => [$chair]]);
    cmsInsertPage($app, ['title' => 'Dos', 'blocks' => [$both, $chair]]);
    $app->cache()->flush();
    $web = new TestClient($app);

    // La primera página deja guardado el bloque que la segunda comparte.
    $web->get('/uno');
    $bodies = [];
    for ($i = 0; $i < 3; ++$i) {
        $app->cache()->flushTags(['pages']);
        $bodies[] = $web->get('/dos')->body;
    }
    $app->cache()->flush(); // y sin nada guardado
    $bodies[] = $web->get('/dos')->body;

    foreach ($bodies as $i => $body) {
        $names = webmcpNames($body);
        check(count(preg_grep('/^add_to_cart_' . $ids['silla_roja'] . '(_[0-9]+)?$/', $names)) === 2, 'petición ' . $i . ': el mismo producto sale en dos bloques: ' . implode(' ', $names));
        same([], array_values(array_diff_assoc($names, array_unique($names))), 'petición ' . $i . ': sin nombres repetidos: ' . implode(' ', $names));
    }
    same(webmcpNames($bodies[0]), webmcpNames($bodies[3]), 'con y sin caché de fragmentos, los mismos nombres');
    same($bodies[0], $bodies[1]);
    same($bodies[0], $bodies[2]);
});
