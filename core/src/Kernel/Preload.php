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
 * La precarga de OPcache: el guion `<datos>/preload.php` que PHP-FPM ejecuta una vez al arrancar (opcache.preload) para tener
 * ya compiladas las clases del núcleo y de los módulos activos. Lo escribe «php aifec opcache:preload».
 *
 * Solo entran ficheros de clase (nombre en mayúscula) del núcleo y de los módulos que vienen con AIFEC. Se quedan fuera la
 * consola, el instalador, las pruebas, los ficheros de funciones y los complementos de terceros, que se actualizan desde el
 * panel sin reiniciar nada.
 *
 * Lo precargado no se vuelve a leer del disco hasta reiniciar PHP-FPM.
 */
final class Preload
{
    private const FILE = 'preload.php';

    private const SKIP = ['Cli', 'Install', 'tests', 'Tests'];

    /** Se enseña tras actualizar o cambiar de módulos en una instalación que usa la precarga. */
    public const NOTICE = 'OPcache preload is in use: run «php aifec opcache:preload» and restart PHP-FPM';

    /** Fuera de la carpeta de caché de los sitios: «cache:clear» no puede llevárselo, PHP-FPM no arrancaría con él. */
    public static function path(string $dataRoot): string
    {
        return rtrim(str_replace('\\', '/', $dataRoot), '/') . '/' . self::FILE;
    }

    /** ¿Se ha escrito alguna vez en esta instalación? */
    public static function inUse(string $dataRoot): bool
    {
        return is_file(self::path($dataRoot));
    }

    /**
     * Los ficheros que se precargan.
     *
     * @param string   $root    la instalación
     * @param string[] $modules carpetas de los módulos activos
     *
     * @return string[]
     */
    public static function files(string $root, array $modules): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $folders = [$root . '/core/src'];
        foreach ($modules as $module) {
            $module = rtrim(str_replace('\\', '/', $module), '/');
            if (strpos($module, $root . '/modules/') === 0) {
                $folders[] = $module . '/src';
            }
        }
        $files = [];
        foreach (array_unique($folders) as $folder) {
            self::classFiles($folder, $files);
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * El texto del guion. Compila sin ejecutar; un fichero que ya no esté o que no compile no impide arrancar a PHP-FPM.
     *
     * @param string[] $files
     */
    public static function script(array $files): string
    {
        return "<?php\n"
            . "// AIFEC: precarga de OPcache (opcache.preload). Lo escribe «php aifec opcache:preload»: no lo edites.\n"
            . '$files = ' . var_export(array_values($files), true) . ";\n"
            . "foreach (\$files as \$file) {\n"
            . "    if (!is_file(\$file)) {\n"
            . "        continue;\n"
            . "    }\n"
            . "    try {\n"
            . "        opcache_compile_file(\$file);\n"
            . "    } catch (\\Throwable \$e) {\n"
            . "        error_log('AIFEC preload: ' . \$file . ': ' . \$e->getMessage());\n"
            . "    }\n"
            . "}\n";
    }

    /**
     * Escribe el guion, cambiándolo de golpe.
     *
     * @param string[] $files
     */
    public static function write(string $dataRoot, array $files): bool
    {
        $target = self::path($dataRoot);
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, self::script($files), LOCK_EX) === false) {
            return false;
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);

            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($target, true);
        }

        return true;
    }

    /**
     * @param string[] $files se le añaden los encontrados
     */
    private static function classFiles(string $folder, array &$files): void
    {
        if (!is_dir($folder)) {
            return;
        }
        $items = scandir($folder);
        foreach (is_array($items) ? $items : [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $folder . '/' . $item;
            if (is_dir($path)) {
                if (!in_array($item, self::SKIP, true)) {
                    self::classFiles($path, $files);
                }
            } elseif (preg_match('/^[A-Z]\w*\.php$/', $item) === 1) {
                $files[] = $path;
            }
        }
    }
}
