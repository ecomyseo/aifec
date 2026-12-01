<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Kernel;

/**
 * Sirve los recursos estáticos de temas, módulos, plugins y núcleo cuando no están publicados en la
 * carpeta pública (desarrollo, o instalación recién subida). En producción, la orden «assets:publish»
 * los copia a public/assets/ con el mismo camino y los sirve el servidor web sin pasar por PHP.
 *
 *   /assets/t/<tema>/<versión>/css/theme.css      themes/<tema>/assets/css/theme.css
 *   /assets/m/<módulo>/<versión>/cart.js          modules/<módulo>/assets/cart.js (o plugins/…)
 *   /assets/c/core/<versión>/admin/admin.css      core/assets/admin/admin.css
 */
final class AssetServer
{
    private const TYPES = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf',
        'webmanifest' => 'application/manifest+json',
    ];

    /**
     * Fichero del disco que corresponde a una ruta «/assets/…», o null si la ruta no es válida o no existe.
     * $path es la parte que sigue a «/assets/».
     */
    public static function locate(string $root, string $path): ?string
    {
        if (preg_match('#^([tmc])/([a-z0-9][a-z0-9-]*)/([a-z0-9]{1,16})/((?:[A-Za-z0-9_-][A-Za-z0-9._-]*/)*[A-Za-z0-9_-][A-Za-z0-9._-]*)$#', $path, $m) !== 1) {
            return null;
        }
        if (strpos($m[4], '..') !== false) {
            return null;
        }
        $ext = strtolower(pathinfo($m[4], PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            return null;
        }
        $root = rtrim(str_replace('\\', '/', $root), '/');
        if ($m[1] === 't') {
            $candidates = [$root . '/themes/' . $m[2] . '/assets/' . $m[4]];
        } elseif ($m[1] === 'm') {
            $candidates = [$root . '/modules/' . $m[2] . '/assets/' . $m[4], $root . '/plugins/' . $m[2] . '/assets/' . $m[4]];
        } else {
            $candidates = [$root . '/core/assets/' . $m[4]];
        }
        foreach ($candidates as $file) {
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /** Respuesta para una ruta «/assets/…» (404 si no existe). */
    public static function serve(string $root, string $path, Request $request): Response
    {
        $file = self::locate($root, $path);
        if ($file === null) {
            return Response::text('Not found', 404);
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $etag = '"' . dechex((int) filemtime($file)) . '-' . dechex((int) filesize($file)) . '"';
        $isDev = strpos($path, '/dev/') !== false;
        $headers = [
            'Content-Type' => self::TYPES[$ext],
            'ETag' => $etag,
            'Cache-Control' => $isDev ? 'no-cache' : 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($request->header('if-none-match') === $etag) {
            return new Response('', 304, $headers);
        }
        $response = new Response('', 200, $headers);
        $response->file = $file;

        return $response;
    }

    /**
     * Copia todos los recursos a la carpeta pública bajo un identificador de versión nuevo y lo apunta en
     * build.txt. Los ficheros nuevos no pisan a los que se están sirviendo: van a otra carpeta.
     *
     * Se compara lo que hay publicado byte a byte. Si algo quedó vacío o a medias, se publica entero bajo otro
     * identificador (el navegador pudo guardar el malo para un año). build.txt solo cambia con todo escrito;
     * si algo falla se lanza la excepción y se sigue sirviendo lo anterior.
     *
     * Las opciones «js» y «css» (las dos activadas por defecto) dicen si los guiones y las hojas se publican minificados o tal como
     * están. Entran en la huella: cambiar una publica de nuevo todo bajo un identificador nuevo.
     *
     * @param array{js?:bool,css?:bool} $options
     *
     * @return array{build:string,files:int}
     */
    public static function publish(string $root, string $publicDir, array $options = []): array
    {
        $minJs = !array_key_exists('js', $options) || $options['js'];
        $minCss = !array_key_exists('css', $options) || $options['css'];
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $publicDir = rtrim(str_replace('\\', '/', $publicDir), '/');
        $sources = [];
        foreach (['themes' => 't', 'modules' => 'm', 'plugins' => 'm'] as $base => $kind) {
            $dirs = glob($root . '/' . $base . '/*/assets', GLOB_ONLYDIR);
            foreach (is_array($dirs) ? $dirs : [] as $dir) {
                $sources[] = [$kind, basename(dirname($dir)), str_replace('\\', '/', $dir)];
            }
        }
        if (is_dir($root . '/core/assets')) {
            $sources[] = ['c', 'core', $root . '/core/assets'];
        }
        $files = [];
        $stamp = '';
        foreach ($sources as $source) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source[2], \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $full = str_replace('\\', '/', (string) $file);
                $rel = substr($full, strlen($source[2]) + 1);
                if (!isset(self::TYPES[strtolower(pathinfo($full, PATHINFO_EXTENSION))])) {
                    continue;
                }
                $files[] = [$source[0], $source[1], $rel, $full];
                $stamp .= $source[0] . $source[1] . $rel . filesize($full) . md5_file($full);
            }
        }
        $build = substr(md5($stamp . '|minify-js:' . ($minJs ? '1' : '0') . '|minify-css:' . ($minCss ? '1' : '0')), 0, 10);
        $base = $build;
        for ($try = 1; self::damaged($publicDir, $build, $files, $minJs, $minCss); ++$try) {
            if ($try > 20) {
                throw new \RuntimeException('The published static files are damaged: delete the folder public/assets and publish again.');
            }
            $build = substr(md5($base . '|' . $try), 0, 10);
        }
        foreach ($files as $f) {
            $target = $publicDir . '/assets/' . $f[0] . '/' . $f[1] . '/' . $build . '/' . $f[2];
            if (!is_file($target)) {
                self::write($target, self::published($f[3], $minJs, $minCss));
            }
            self::readable($publicDir, $target);
        }
        self::write($publicDir . '/assets/build.txt', $build);
        self::readable($publicDir, $publicDir . '/assets/build.txt');

        return ['build' => $build, 'files' => count($files)];
    }

    /** Lo que tiene que quedar publicado de un fichero. */
    private static function published(string $source, bool $minJs, bool $minCss): string
    {
        $content = @file_get_contents($source);
        if ($content === false) {
            throw new \RuntimeException('Cannot read ' . $source);
        }
        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if ($ext === 'js' && $minJs) {
            // Los guiones se publican sin comentarios ni espacios de más (PageSpeed: «minifica los recursos JavaScript»).
            return self::minifyJs($content);
        }

        return $ext === 'css' && $minCss ? CssMinifier::minify($content) : $content;
    }

    /**
     * ¿Hay bajo este identificador algún fichero ya escrito que no es el que toca?
     *
     * @param array<int,array{0:string,1:string,2:string,3:string}> $files
     */
    private static function damaged(string $publicDir, string $build, array $files, bool $minJs, bool $minCss): bool
    {
        foreach ($files as $f) {
            $target = $publicDir . '/assets/' . $f[0] . '/' . $f[1] . '/' . $build . '/' . $f[2];
            if (is_file($target) && @file_get_contents($target) !== self::published($f[3], $minJs, $minCss)) {
                return true;
            }
        }

        return false;
    }

    /** Escritura entera o nada: a un temporal al lado y, con todos los bytes dentro, se pone en su sitio. */
    private static function write(string $target, string $content): void
    {
        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new \RuntimeException('Cannot create the folder ' . dirname($target));
        }
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $target)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot write ' . $target);
        }
    }

    /**
     * El servidor web suele ser otro usuario: si no puede leer lo publicado, lo sirve PHP y sin minificar.
     * Da lectura al fichero y paso a sus carpetas hasta «assets», tenga el umask que tenga quien publica.
     */
    private static function readable(string $publicDir, string $file): void
    {
        for ($path = $file; strlen($path) > strlen($publicDir); $path = dirname($path)) {
            $mode = fileperms($path);
            $wanted = is_dir($path) ? 0055 : 0044;
            if ($mode !== false && ($mode & $wanted) !== $wanted) {
                @chmod($path, ($mode & 07777) | $wanted);
            }
        }
    }

    /**
     * Las opciones de publicación que dicen los ajustes del sitio («Minificar el JavaScript» y «Minificar el CSS»).
     *
     * @return array{js:bool,css:bool}
     */
    public static function optionsFor(App $app): array
    {
        return ['js' => $app->settings()->bool('assets.minify_js', true), 'css' => $app->settings()->bool('assets.minify_css', true)];
    }

    /**
     * Minifica un guion (comentarios, espacios y saltos de línea que sobran; no renombra nada). Ver JsMinifier.
     */
    public static function minifyJs(string $js): string
    {
        return JsMinifier::minify($js);
    }
}
