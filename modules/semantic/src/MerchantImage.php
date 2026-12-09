<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Semantic;

use Aifec\Kernel\App;
use Aifec\Media\ImageProcessor;

/**
 * La imagen principal de un producto para Google Merchant Center, que desde el 31 de enero de 2027 exige 500 × 500 px como mínimo:
 * una más pequeña no se aprueba ni se muestra. Si el original ya llega, se usa tal cual. Si no, se guarda una copia ampliada hasta
 * que su lado menor mida 500 px, en la carpeta «merchant» de los medios, y el feed apunta a ella. El original no se toca y la
 * ficha de la tienda sigue enseñando el suyo. Si la copia no se puede hacer (formato que GD no lee, carpeta sin permiso, imagen
 * demasiado pequeña), el feed conserva la dirección original.
 */
final class MerchantImage
{
    /** Lado menor mínimo, en píxeles. */
    public const MIN_SIDE = 500;

    /** Carpeta de las copias, dentro de la carpeta de medios del sitio. */
    private const FOLDER = 'merchant';

    /** @var array<string,string> dirección original => la que va al feed (dentro de una misma petición) */
    private static array $done = [];

    /** La dirección que debe llevar `image_link` en lugar de esta. Si no hace falta cambiarla, la misma. */
    public static function ensure(App $app, string $url): string
    {
        if ($url === '') {
            return $url;
        }
        $key = $app->site()->id . '|' . $url;
        if (isset(self::$done[$key])) {
            return self::$done[$key];
        }

        return self::$done[$key] = self::resolve($app, $url);
    }

    private static function resolve(App $app, string $url): string
    {
        $root = rtrim(str_replace('\\', '/', $app->site()->mediaDir($app->publicDir())), '/');
        $relative = self::relative($app, $url);
        if ($relative === null || strpos($relative, '..') !== false || strpos($relative, self::FOLDER . '/') === 0) {
            return $url;
        }
        $source = $root . '/' . $relative;
        if (!is_file($source)) {
            return $url;
        }
        $size = @getimagesize($source);
        if ($size === false || min((int) $size[0], (int) $size[1]) >= self::MIN_SIDE) {
            return $url;
        }

        // El nombre lleva la ruta y la fecha del original: si la imagen se sustituye, la copia se rehace sola.
        $name = pathinfo($relative, PATHINFO_FILENAME);
        $copy = self::FOLDER . '/' . substr(sha1($relative . '|' . (int) filemtime($source)), 0, 10) . '-' . preg_replace('/[^a-z0-9._-]+/i', '-', $name) . '-' . self::MIN_SIDE . '.jpg';
        $target = $root . '/' . $copy;
        if (!is_file($target)) {
            $dir = dirname($target);
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return $url;
            }
            try {
                ImageProcessor::enlarge($source, $target, self::MIN_SIDE, ['format' => 'jpeg', 'quality' => 90]);
            } catch (\Throwable $e) {
                return $url;
            }
        }

        return self::absolute($url, $app->url()->media($copy));
    }

    /** La dirección de la copia con el mismo origen (esquema y dominio) que la del original: Google no acepta direcciones relativas. */
    private static function absolute(string $original, string $copy): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $copy) === 1) {
            return $copy;
        }
        $scheme = (string) parse_url($original, PHP_URL_SCHEME);
        $host = (string) parse_url($original, PHP_URL_HOST);
        if ($scheme === '' || $host === '') {
            return $copy;
        }
        $port = parse_url($original, PHP_URL_PORT);

        return $scheme . '://' . $host . ($port !== null && $port !== false ? ':' . $port : '') . '/' . ltrim($copy, '/');
    }

    /** La ruta de la imagen dentro de la carpeta de medios, o null si la dirección no es de esta tienda. */
    private static function relative(App $app, string $url): ?string
    {
        $base = $app->url()->media('');
        $path = (string) parse_url($url, PHP_URL_PATH);
        $basePath = (string) parse_url($base, PHP_URL_PATH);
        if ($path === '' || $basePath === '' || strpos($path, $basePath) !== 0) {
            return null;
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $baseHost = (string) parse_url($base, PHP_URL_HOST);
        if ($host !== '' && $baseHost !== '' && strcasecmp($host, $baseHost) !== 0) {
            return null;
        }

        return rawurldecode(ltrim(substr($path, strlen($basePath)), '/'));
    }
}
