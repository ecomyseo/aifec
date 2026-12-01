<?php
/**
 * AIFEC — pruebas de la instalación de temas desde su ZIP: el empaquetado y la instalación de ida y vuelta, que no se
 * instale nada si el ZIP trae una ruta peligrosa, un enlace simbólico, código en assets, un tipo de fichero que un tema no
 * puede llevar o un tema que no pasa el validador, que no pise un tema existente, que exija el tema padre, que copie las
 * demostraciones solo si no existen y que nunca active el tema.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Autoload;
use Aifec\Kernel\App;
use Aifec\Modules\Themes\ThemeZip;
use Aifec\Modules\Themes\Themes;

/**
 * Una instalación de pruebas con los temas y las demostraciones que se pidan copiados del código real.
 *
 * @param string[] $themes
 * @param string[] $demos
 */
function themeZipRoot(array $themes = ['base'], array $demos = []): App
{
    $root = tmpDir('aifec-themezip');
    $real = rtrim(str_replace('\\', '/', Autoload::root()), '/');
    mkdir($root . '/themes', 0777, true);
    mkdir($root . '/demos', 0777, true);
    // El validador busca las traducciones del núcleo en <raíz>/core/lang.
    themeZipCopy($real . '/core/lang', $root . '/core/lang');
    foreach ($themes as $slug) {
        themeZipCopy($real . '/themes/' . $slug, $root . '/themes/' . $slug);
    }
    foreach ($demos as $demo) {
        themeZipCopy($real . '/demos/' . $demo, $root . '/demos/' . $demo);
    }

    // La base de datos es la de una instalación de pruebas normal; la raíz (themes/ y demos/) es la temporal.
    $base = testApp(['modules' => []]);
    $app = new App($base->site(), $root, ['log_files' => false, 'modules' => [], 'public_dir' => $root . '/public']);
    $app->makeCurrent();

    return $app;
}

function themeZipCopy(string $from, string $to): void
{
    mkdir($to, 0777, true);
    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $file) {
        $target = $to . '/' . substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $from)) + 1);
        if ($file->isDir()) {
            @mkdir($target, 0777, true);
        } else {
            copy($file->getPathname(), $target);
        }
    }
}

/**
 * Un ZIP con los ficheros que se pidan (nombre => contenido).
 *
 * @param array<string,string> $files
 */
function themeZipMake(array $files, ?string $symlink = null): string
{
    $path = tmpDir('aifec-themezip-file') . '/tema.zip';
    $zip = new \ZipArchive();
    $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    if ($symlink !== null) {
        $zip->setExternalAttributesName($symlink, \ZipArchive::OPSYS_UNIX, 0120777 << 16);
    }
    $zip->close();

    return $path;
}

/** Los ficheros mínimos de un tema hijo válido de base. */
function themeZipBasic(string $slug = 'mio'): array
{
    return [
        $slug . '/theme.json' => json_encode(['name' => 'Mío', 'version' => '1.0.0', 'parent' => 'base', 'options' => []]),
    ];
}

function themeZipInstall(App $app, string $zip): array
{
    return (new ThemeZip(new Themes($app)))->install($zip);
}

test('ThemeZip: empaqueta un tema y lo instala en otra instalación, sin activarlo', function (): void {
    $source = themeZipRoot(['base', 'taller']);
    $out = tmpDir('aifec-themezip-out');
    $packed = (new ThemeZip(new Themes($source)))->pack('taller', $out);
    check($packed['ok'] === true, (string) ($packed['message'] ?? 'no se ha empaquetado'));
    check(is_file($packed['file']));
    check(str_contains(basename($packed['file']), 'aifec-theme-taller-'));

    $target = themeZipRoot(['base']);
    $themes = new Themes($target);
    $before = $themes->activeSlug();
    $result = (new ThemeZip($themes))->install($packed['file']);
    check($result['ok'] === true, (string) ($result['message'] ?? '') . ' ' . implode(' | ', (array) ($result['errors'] ?? [])));
    same('taller', $result['id']);
    check(is_file($target->root() . '/themes/taller/theme.json'));
    same($before, $themes->activeSlug(), 'instalar no activa el tema');
});

test('ThemeZip: no instala sobre un tema que ya existe', function (): void {
    $app = themeZipRoot(['base']);
    $zip = themeZipMake(themeZipBasic());
    check(themeZipInstall($app, $zip)['ok'] === true);
    $second = themeZipInstall($app, $zip);
    check($second['ok'] === false);
    contains('already installed', $second['message']);
});

test('ThemeZip: exige que el tema padre esté instalado', function (): void {
    $app = themeZipRoot(['base']);
    $files = ['hijo/theme.json' => json_encode(['name' => 'Hijo', 'version' => '1.0.0', 'parent' => 'taller'])];
    $result = themeZipInstall($app, themeZipMake($files));
    check($result['ok'] === false);
    contains('taller', $result['message']);
    check(!is_dir($app->root() . '/themes/hijo'), 'no deja nada a medias');
});

test('ThemeZip: rechaza lo que no es un tema o trae rutas peligrosas', function (): void {
    $app = themeZipRoot(['base']);
    $bad = [
        'ruta con ..' => themeZipBasic() + ['mio/../../fuera.txt' => 'x'],
        'ruta absoluta' => themeZipBasic() + ['/etc/passwd' => 'x'],
        'dos carpetas raíz' => themeZipBasic() + ['otro/theme.json' => '{}'],
        'fichero suelto en la raíz' => themeZipBasic() + ['suelto.txt' => 'x'],
        'sin theme.json' => ['mio/readme.txt' => 'x'],
        'nombre de carpeta no válido' => ['Mi Tema/theme.json' => json_encode(['name' => 'X'])],
        'PHP dentro de assets' => themeZipBasic() + ['mio/assets/js/x.php' => '<?php echo 1;'],
        'extensión que un tema no puede llevar' => themeZipBasic() + ['mio/ejecutar.exe' => 'x'],
        'fichero oculto' => themeZipBasic() + ['mio/.htaccess' => 'x'],
        'carpeta de desarrollo' => themeZipBasic() + ['mio/node_modules/x.js' => 'x'],
        'theme.json sin nombre' => ['mio/theme.json' => json_encode(['version' => '1'])],
        'ZIP vacío' => [],
    ];
    foreach ($bad as $label => $files) {
        $zip = $files === [] ? themeZipMake(['x' => 'x']) : themeZipMake($files);
        if ($files === []) {
            $z = new \ZipArchive();
            $z->open($zip, \ZipArchive::OVERWRITE);
            $z->close();
        }
        $result = themeZipInstall($app, $zip);
        check($result['ok'] === false, 'debería rechazar: ' . $label);
        check(!is_dir($app->root() . '/themes/mio'), 'no instala nada: ' . $label);
    }
    check(!is_file(dirname($app->root()) . '/fuera.txt'));
});

test('ThemeZip: rechaza un enlace simbólico', function (): void {
    $app = themeZipRoot(['base']);
    $zip = themeZipMake(themeZipBasic() + ['mio/enlace.txt' => '/etc/passwd'], 'mio/enlace.txt');
    $result = themeZipInstall($app, $zip);
    check($result['ok'] === false);
    contains('symbolic link', $result['message']);
    check(!is_dir($app->root() . '/themes/mio'));
});

test('ThemeZip: rechaza un fichero que no es ZIP y uno que no existe', function (): void {
    $app = themeZipRoot(['base']);
    $file = tmpDir('aifec-themezip-file') . '/no.zip';
    file_put_contents($file, 'esto no es un zip');
    check(themeZipInstall($app, $file)['ok'] === false);
    check(themeZipInstall($app, $file . '.nada')['ok'] === false);
});

test('ThemeZip: un tema que no pasa el validador no se instala y no deja carpeta', function (): void {
    $app = themeZipRoot(['base']);
    $files = ['roto/theme.json' => json_encode(['name' => 'Roto', 'version' => '1.0.0', 'parent' => 'base'])];
    $result = themeZipInstall($app, themeZipMake($files + ['roto/assets/css/theme.css' => "@import url('theme2.css');
body{color:red}"]));
    check($result['ok'] === false);
    check(!is_dir($app->root() . '/themes/roto'), 'sin carpeta a medias');
});

test('ThemeZip: las demostraciones viajan en el ZIP y solo se copian si no existen', function (): void {
    $source = themeZipRoot(['base', 'cafe'], ['cafe']);
    $demoPackage = json_decode((string) file_get_contents($source->root() . '/demos/cafe/package.json'), true);
    check(is_array($demoPackage) && ($demoPackage['theme'] ?? '') === 'cafe', 'la demostración de cafe declara su tema');
    $packed = (new ThemeZip(new Themes($source)))->pack('cafe', tmpDir('aifec-themezip-out'));
    check($packed['ok'] === true && $packed['demos'] >= 1, 'el ZIP lleva la demostración');

    $target = themeZipRoot(['base']);
    $result = themeZipInstall($target, $packed['file']);
    check($result['ok'] === true, (string) ($result['message'] ?? ''));
    check(is_file($target->root() . '/demos/cafe/package.json'), 'la demostración queda en demos/');

    // Una demostración que ya está no se pisa.
    $other = themeZipRoot(['base'], []);
    mkdir($other->root() . '/demos/cafe', 0777, true);
    file_put_contents($other->root() . '/demos/cafe/package.json', '{"propia":true}');
    check(themeZipInstall($other, $packed['file'])['ok'] === true);
    same('{"propia":true}', (string) file_get_contents($other->root() . '/demos/cafe/package.json'));
});

test('ThemeZip: el ZIP de un tema no lleva carpetas de desarrollo ni ficheros ocultos', function (): void {
    $source = themeZipRoot(['base', 'taller']);
    mkdir($source->root() . '/themes/taller/tests', 0777, true);
    file_put_contents($source->root() . '/themes/taller/tests/x.php', '<?php');
    file_put_contents($source->root() . '/themes/taller/.secreto', 'x');
    $packed = (new ThemeZip(new Themes($source)))->pack('taller', tmpDir('aifec-themezip-out'));
    check($packed['ok'] === true);
    $zip = new \ZipArchive();
    $zip->open($packed['file']);
    for ($i = 0; $i < $zip->numFiles; ++$i) {
        $name = (string) $zip->getNameIndex($i);
        check(!str_contains($name, '/tests/') && !str_contains($name, '/.secreto'), 'sobra: ' . $name);
    }
    $zip->close();
});

test('ThemeZip: no empaqueta un tema que no existe', function (): void {
    $source = themeZipRoot(['base']);
    check((new ThemeZip(new Themes($source)))->pack('no-existe', tmpDir('aifec-themezip-out'))['ok'] === false);
});
