<?php
/**
 * AIFEC — publicar los recursos no da por bueno lo que quedó vacío o a medias.
 *
 * Fallo que cubre: un CSS publicado con cero bytes no se reparaba nunca y la publicación decía que había ido bien (auditoría
 * del 1/12/2026).
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\AssetServer;
use Aifec\Kernel\CssMinifier;

/** @return array{0:string,1:string} raíz del código y carpeta pública */
function prSite(): array
{
    $root = tmpDir();
    mkdir($root . '/modules/demo/assets', 0775, true);
    file_put_contents($root . '/modules/demo/assets/a.css', "/* nota */\n.a {\n    color: red;\n}\n");
    file_put_contents($root . '/modules/demo/assets/b.js', "// nota\nvar b = 1;\n");

    return [$root, tmpDir()];
}

function prFile(string $public, string $build, string $name): string
{
    return $public . '/assets/m/demo/' . $build . '/' . $name;
}

test('un fichero publicado vacío o a medias se rehace bajo otro identificador, y se queda ahí', function (): void {
    [$root, $public] = prSite();
    $first = AssetServer::publish($root, $public)['build'];
    $good = CssMinifier::minify((string) file_get_contents($root . '/modules/demo/assets/a.css'));
    same($good, file_get_contents(prFile($public, $first, 'a.css')));
    same($first, AssetServer::publish($root, $public)['build'], 'sin cambios, el mismo');

    foreach (['', substr($good, 0, 3)] as $broken) {
        $before = (string) file_get_contents($public . '/assets/build.txt');
        file_put_contents(prFile($public, $before, 'a.css'), $broken);
        $next = AssetServer::publish($root, $public)['build'];
        check($next !== $before, 'el navegador pudo guardar el malo: otra dirección');
        same($good, file_get_contents(prFile($public, $next, 'a.css')));
        same(AssetServer::minifyJs((string) file_get_contents($root . '/modules/demo/assets/b.js')), file_get_contents(prFile($public, $next, 'b.js')));
        same($next, file_get_contents($public . '/assets/build.txt'));
        same($next, AssetServer::publish($root, $public)['build'], 'no vuelve al dañado');
    }
});

test('si algo no se puede escribir, la publicación falla, se sigue sirviendo lo anterior y al arreglarlo se completa', function (): void {
    [$root, $public] = prSite();
    $old = AssetServer::publish($root, $public)['build'];
    file_put_contents($root . '/modules/demo/assets/a.css', '.a { color: blue; }');
    $new = AssetServer::publish($root, tmpDir())['build'];
    // Una carpeta donde tiene que ir el fichero: no hay forma de escribirlo.
    mkdir(prFile($public, $new, 'b.js'), 0775, true);
    throws(static function () use ($root, $public): void {
        AssetServer::publish($root, $public);
    }, \RuntimeException::class);
    same($old, file_get_contents($public . '/assets/build.txt'));
    check(is_file(prFile($public, $old, 'a.css')) && filesize(prFile($public, $old, 'a.css')) > 0);
    same([], glob($public . '/assets/m/demo/' . $new . '/*.tmp'), 'sin restos');

    rmdir(prFile($public, $new, 'b.js'));
    same($new, AssetServer::publish($root, $public)['build']);
    same($new, file_get_contents($public . '/assets/build.txt'));
    same(2, count(glob($public . '/assets/m/demo/' . $new . '/*')));
});
