<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

/*
 * Palabras bien escritas que el corrector cambiaba (03/12/2026): «regalo» se buscaba como «regula» y «size» como «side».
 */

require_once __DIR__ . '/helpers.php';

test('el corrector no cambia palabras corrientes que el catálogo no usa; las erratas se siguen corrigiendo', function (): void {
    $app = searchApp();
    aifecProduct($app, ['name' => 'Cinta que regula la tensión side', 'price' => 900]);
    aifecProduct($app, ['name' => 'Silla plegable', 'price' => 2900]);
    aifecProduct($app, ['name' => 'Crema estética corporal', 'price' => 1500]);
    $search = searchService($app);
    $search->reindexNow();

    foreach (['regalo', 'size', 'estatica', 'estático'] as $word) {
        $r = $search->query($word, ['lang' => 'es']);
        same(null, $r['corrected'] ?? null, $word . ': ' . json_encode($r));
        same(0, (int) $r['total'], $word);
    }
    same('silla', $search->query('sila', ['lang' => 'es'])['corrected']);
});

test('«que no sean de oferta» y «sin ofertas» no filtran por oferta; «en oferta» sí', function (): void {
    $app = searchApp();
    aifecProduct($app, ['name' => 'Zapatillas trail Ladera', 'price' => 8900]);
    $search = searchService($app);
    $search->reindexNow();
    $keys = static function (string $phrase) use ($search): array {
        return array_column($search->ask($phrase, ['ai' => false])['understood']['filters'], 'type');
    };

    foreach (['zapatillas que no sean de oferta', 'zapatillas sin ofertas', 'zapatillas que no sean rebajadas'] as $phrase) {
        same(false, in_array('sale', $keys($phrase), true), $phrase . ': ' . json_encode($keys($phrase)));
        same(1, (int) $search->ask($phrase, ['ai' => false])['total'], $phrase);
    }
    same(true, in_array('sale', $keys('zapatillas en oferta'), true));
});
