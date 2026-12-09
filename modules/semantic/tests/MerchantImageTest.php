<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Modules\Semantic\MerchantImage;

require_once __DIR__ . '/../../media/tests/helpers.php';
require_once __DIR__ . '/../src/MerchantImage.php';

/*
 * Google Merchant Center: desde el 31/01/2027 una imagen principal de menos de 500 × 500 px no se aprueba. El feed apunta a una
 * copia ampliada de las pequeñas y deja como están las que ya llegan.
 */

test('una imagen de menos de 500 px se amplía a una copia de 500 px de lado menor y el original no cambia', function (): void {
    $app = mediaApp();
    $lib = mediaLib($app);
    $row = $lib->store(mediaImage(300, 200, 'jpeg', 5), 'chica.jpg');
    $url = $lib->url((int) $row['id'], 'full');
    $root = mediaRoot($app);
    $before = hash_file('sha256', $root . '/' . $row['path']);

    $copy = MerchantImage::ensure($app, $url);

    check($copy !== $url, 'la dirección cambia: ' . $copy);
    contains('/merchant/', $copy);
    $file = $root . '/merchant/' . basename((string) parse_url($copy, PHP_URL_PATH));
    check(is_file($file), 'la copia está en disco');
    $size = getimagesize($file);
    same([750, 500], [$size[0], $size[1]], 'ancho y alto con la proporción de 300 × 200');
    same($before, hash_file('sha256', $root . '/' . $row['path']), 'el original queda igual');
    same(300, getimagesize($root . '/' . $row['path'])[0]);
    same($copy, MerchantImage::ensure($app, $url), 'la segunda vez da la misma dirección');
});

test('la copia lleva el mismo dominio que el original: Google no acepta direcciones relativas', function (): void {
    $app = mediaApp();
    $lib = mediaLib($app);
    $row = $lib->store(mediaImage(300, 200, 'jpeg', 5), 'chica.jpg');
    $path = (string) parse_url($lib->url((int) $row['id'], 'full'), PHP_URL_PATH);

    $copy = MerchantImage::ensure($app, 'https://tienda.example' . $path);

    check($copy !== 'https://tienda.example' . $path, 'la copia se ha hecho: ' . $copy);
    check(strpos($copy, 'https://tienda.example/') === 0, 'con el dominio del original: ' . $copy);
    contains('/merchant/', $copy);
});

test('la imagen vertical también llega a 500 px de lado menor', function (): void {
    $app = mediaApp();
    $lib = mediaLib($app);
    $row = $lib->store(mediaImage(250, 400, 'png', 6), 'alta.png');
    $copy = MerchantImage::ensure($app, $lib->url((int) $row['id'], 'full'));
    $size = getimagesize(mediaRoot($app) . '/merchant/' . basename((string) parse_url($copy, PHP_URL_PATH)));
    same([500, 800], [$size[0], $size[1]]);
});

test('una imagen que ya mide 500 px o más de lado menor se deja como está', function (): void {
    $app = mediaApp();
    $lib = mediaLib($app);
    $row = $lib->store(mediaImage(800, 500, 'jpeg', 7), 'grande.jpg');
    $url = $lib->url((int) $row['id'], 'full');
    same($url, MerchantImage::ensure($app, $url));
    check(!is_dir(mediaRoot($app) . '/merchant'), 'no se crea carpeta ni copia');
});

test('una dirección de otra web, una vacía o una miniatura imposible de ampliar no se tocan', function (): void {
    $app = mediaApp();
    $lib = mediaLib($app);
    same('', MerchantImage::ensure($app, ''));
    same('https://otra.example/media/1/foto.jpg', MerchantImage::ensure($app, 'https://otra.example/media/1/foto.jpg'));
    $row = $lib->store(mediaImage(20, 20, 'jpeg', 8), 'minuscula.jpg');
    $url = $lib->url((int) $row['id'], 'full');
    same($url, MerchantImage::ensure($app, $url), '20 px serían 25 veces: se deja la original');
    same($url . '/../../x.jpg', MerchantImage::ensure($app, $url . '/../../x.jpg'), 'con «..» no se mira fuera de los medios');
});
