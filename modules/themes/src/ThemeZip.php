<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Themes;

/**
 * Empaqueta un tema en un ZIP y lo instala desde un ZIP que sube el administrador.
 *
 * El ZIP de la instalación lleva solo el tema «base»; los demás temas viajan aparte, cada uno en su ZIP:
 *
 *   <slug>/theme.json             el tema (plantillas, assets, lang, functions.php…)
 *   <slug>/_demo/<paquete>/…      opcional: las demostraciones que usan este tema (van a demos/<paquete>)
 *
 * Nada se escribe en themes/ hasta que el ZIP está entero comprobado: se mira sin extraer (un único directorio raíz, un
 * theme.json, rutas sin «..» ni absolutas, sin enlaces simbólicos, solo extensiones de un tema), se extrae a una carpeta
 * temporal contando los bytes que salen de verdad (20 MB y 2.000 ficheros como tope) y se exige que el tema padre ya esté
 * instalado. Después pasa el validador estático y solo entonces se deja en themes/<slug>. Nunca lo activa, y nunca pisa un
 * tema que ya existe.
 */
final class ThemeZip
{
    public const MAX_BYTES = 20971520;
    public const MAX_FILES = 2000;

    /** Carpeta del ZIP que lleva las demostraciones de un tema. */
    public const DEMO = '_demo';

    /** Extensiones que puede llevar un tema. El PHP solo fuera de assets/ (lo que hay en assets/ se sirve al público). */
    private const THEME_EXTENSIONS = ['php', 'json', 'css', 'js', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'txt', 'md'];

    /** Extensiones de un paquete de demostración: datos e imágenes, nunca código. */
    private const DEMO_EXTENSIONS = ['json', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'txt', 'md', 'csv'];

    /** Lo que no se mete en el ZIP de un tema. */
    private const DEVELOPMENT = ['tests', 'node_modules', '__pycache__', '.git'];

    /** @var Themes */
    private $themes;

    /** @var string */
    private $tempBase = '';

    public function __construct(Themes $themes)
    {
        $this->themes = $themes;
    }

    /** Carpeta donde se trabaja con temporales (por defecto, la del sistema). */
    public function useTempBase(string $dir): void
    {
        $this->tempBase = rtrim(str_replace('\\', '/', $dir), '/');
    }

    // ------------------------------------------------------------------ instalar

    /**
     * @return array<string,mixed> ok, message y, si se instaló, id, demos (paquetes copiados) y report; si falla, errors
     */
    public function install(string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return $this->fail(t('This server cannot open ZIP files (the zip extension is missing)'));
        }
        if (!is_file($zipPath)) {
            return $this->fail(t('The file was not received'));
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return $this->fail(t('The file is not a valid ZIP'));
        }
        $stage = '';
        $installed = '';
        try {
            $plan = $this->plan($zip);
            if (isset($plan['error'])) {
                return $this->fail((string) $plan['error']);
            }
            $slug = (string) $plan['slug'];
            if (is_dir($this->themes->dir($slug))) {
                return $this->fail(t('The theme «{slug}» is already installed. Delete its folder first if you want to replace it', ['slug' => $slug]));
            }
            $stage = $this->makeTemp();
            $written = $this->extract($zip, $plan, $stage);
            if ($written !== null) {
                return $this->fail($written);
            }
            $raw = json_decode((string) file_get_contents($stage . '/theme/theme.json'), true);
            if (!is_array($raw) || !isset($raw['name']) || !is_string($raw['name']) || trim($raw['name']) === '') {
                return $this->fail(t('The theme.json inside the ZIP is not valid'));
            }
            $parent = isset($raw['parent']) && is_string($raw['parent']) ? $raw['parent'] : ($slug === 'base' ? '' : 'base');
            if ($parent !== '' && !$this->themes->exists($parent)) {
                return $this->fail(t('This theme is a child of «{parent}», which is not installed. Install «{parent}» first', ['parent' => $parent]));
            }
            if (!is_dir($this->themes->dir())) {
                mkdir($this->themes->dir(), 0777, true);
            }
            $installed = $this->themes->dir($slug);
            Files::copyTree($stage . '/theme', $installed);
            $report = Validator::run($this->themes, $slug, false);
            if (!$report['ok']) {
                $errors = [];
                foreach ($report['checks'] as $check) {
                    if (!$check['ok'] && $check['level'] === 'error') {
                        $errors[] = $check['message'] . ($check['file'] !== '' ? ' (' . $check['file'] . ')' : '');
                    }
                }
                Files::rmTree($installed);
                $installed = '';

                return $this->fail(t('The theme does not pass the validator and was not installed'), ['errors' => array_slice($errors, 0, 8), 'report' => $report]);
            }
            $demos = $this->installDemos($stage . '/demos');
            $installed = '';

            return ['ok' => true, 'message' => t('The theme «{slug}» has been installed. It is not active yet', ['slug' => $slug]), 'id' => $slug, 'demos' => $demos, 'report' => $report];
        } finally {
            $zip->close();
            if ($installed !== '') {
                Files::rmTree($installed);
            }
            if ($stage !== '') {
                Files::rmTree($stage);
            }
        }
    }

    /**
     * Copia a demos/ los paquetes de demostración que no existan ya. Devuelve los nombres de los que ha copiado.
     *
     * @return string[]
     */
    private function installDemos(string $from): array
    {
        $copied = [];
        $names = is_dir($from) ? scandir($from) : false;
        foreach (is_array($names) ? $names : [] as $name) {
            if ($name === '.' || $name === '..' || !is_dir($from . '/' . $name)) {
                continue;
            }
            $target = $this->themes->app()->root() . '/demos/' . $name;
            if (is_dir($target)) {
                continue;
            }
            Files::copyTree($from . '/' . $name, $target);
            $copied[] = $name;
        }

        return $copied;
    }

    /**
     * Mira todas las entradas del ZIP sin extraer nada.
     *
     * @return array<string,mixed> error, o slug y entries (índice => ruta completa en el ZIP)
     */
    private function plan(\ZipArchive $zip): array
    {
        $count = (int) $zip->numFiles;
        if ($count < 1) {
            return ['error' => t('The ZIP is empty')];
        }
        if ($count > self::MAX_FILES) {
            return ['error' => t('The ZIP has more than {max} files', ['max' => self::MAX_FILES])];
        }
        $roots = [];
        $entries = [];
        $declared = 0;
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                return ['error' => t('The ZIP is damaged')];
            }
            $name = (string) $stat['name'];
            if ($name === '' || strpos($name, "\0") !== false || $name[0] === '/' || $name[0] === '\\' || preg_match('/^[A-Za-z]:/', $name) === 1) {
                return ['error' => t('The ZIP has a path that is not allowed: «{path}»', ['path' => $this->printable($name)])];
            }
            $segments = preg_split('~[\\\\/]+~', $name);
            $segments = is_array($segments) ? $segments : [];
            foreach ($segments as $segment) {
                if ($segment === '..') {
                    return ['error' => t('The ZIP has a path that is not allowed: «{path}»', ['path' => $this->printable($name)])];
                }
            }
            $first = (string) ($segments[0] ?? '');
            if ($first === '__MACOSX' || basename($name) === '.DS_Store' || basename($name) === 'Thumbs.db') {
                continue;
            }
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
                return ['error' => t('The ZIP contains a symbolic link: «{path}»', ['path' => $this->printable($name)])];
            }
            $isDir = substr($name, -1) === '/';
            $roots[$first] = true;
            $declared += (int) $stat['size'];
            if (!$isDir) {
                if (count($segments) < 2) {
                    return ['error' => t('The ZIP has files outside the theme folder: «{path}»', ['path' => $this->printable($name)])];
                }
                $problem = $this->allowed($segments);
                if ($problem !== '') {
                    return ['error' => $problem . ': «' . $this->printable($name) . '»'];
                }
            }
            $entries[$i] = $name;
        }
        if (count($roots) !== 1) {
            return ['error' => t('The ZIP must contain a single folder with the theme inside')];
        }
        $slug = (string) array_keys($roots)[0];
        if (!Themes::validSlug($slug)) {
            return ['error' => t('The theme folder «{slug}» is not a valid identifier (lowercase letters, numbers and hyphens)', ['slug' => $this->printable($slug)])];
        }
        if (!in_array($slug . '/theme.json', $entries, true)) {
            return ['error' => t('The ZIP has no theme.json in the theme folder')];
        }
        if ($declared > self::MAX_BYTES) {
            return ['error' => t('The theme is larger than 20 MB once unzipped')];
        }

        return ['slug' => $slug, 'entries' => $entries];
    }

    /**
     * ¿Puede ir este fichero en un ZIP de tema? Devuelve el motivo si no.
     *
     * @param string[] $segments ruta dentro del ZIP, con la carpeta raíz delante
     */
    private function allowed(array $segments): string
    {
        $file = (string) end($segments);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $inner = array_slice($segments, 1);
        if ($file[0] === '.') {
            return t('The ZIP has a hidden file');
        }
        foreach ($inner as $segment) {
            if ($segment !== '' && ($segment[0] === '.' || in_array($segment, self::DEVELOPMENT, true))) {
                return t('The ZIP has a folder that does not belong in a theme');
            }
        }
        if ($inner[0] === self::DEMO) {
            if (count($inner) < 3 || !Themes::validSlug($inner[1])) {
                return t('The ZIP has a demo file in the wrong place');
            }

            return in_array($extension, self::DEMO_EXTENSIONS, true) ? '' : t('The ZIP has a demo file of a type that is not allowed');
        }
        if (!in_array($extension, self::THEME_EXTENSIONS, true)) {
            return t('The ZIP has a file of a type that a theme cannot have');
        }
        if ($extension === 'php' && $inner[0] === 'assets') {
            return t('The ZIP has PHP code inside assets, which is public');
        }

        return '';
    }

    /**
     * Escribe las entradas en la carpeta temporal contando los bytes que salen de verdad:
     * el tema en <stage>/theme y los paquetes de demostración en <stage>/demos/<paquete>.
     *
     * @param array<string,mixed> $plan
     *
     * @return string|null el motivo si algo falla
     */
    private function extract(\ZipArchive $zip, array $plan, string $stage): ?string
    {
        $slug = (string) $plan['slug'];
        $total = 0;
        mkdir($stage . '/theme', 0777, true);
        foreach ($plan['entries'] as $name) {
            $name = (string) $name;
            $relative = (string) substr(str_replace('\\', '/', $name), strlen($slug) + 1);
            if ($relative === '' || substr($name, -1) === '/') {
                continue;
            }
            if (strpos($relative, self::DEMO . '/') === 0) {
                $path = $stage . '/demos/' . substr($relative, strlen(self::DEMO) + 1);
            } else {
                $path = $stage . '/theme/' . $relative;
            }
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            $stream = $zip->getStream($name);
            if (!is_resource($stream)) {
                return t('The ZIP is damaged');
            }
            $out = fopen($path, 'wb');
            if ($out === false) {
                fclose($stream);

                return t('The theme could not be unzipped');
            }
            while (!feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $total += strlen($chunk);
                if ($total > self::MAX_BYTES) {
                    fclose($out);
                    fclose($stream);

                    return t('The theme is larger than 20 MB once unzipped');
                }
                fwrite($out, $chunk);
            }
            fclose($out);
            fclose($stream);
        }

        return null;
    }

    // ------------------------------------------------------------------ empaquetar

    /**
     * Crea el ZIP de un tema instalado, con las demostraciones de demos/ que lo usan. Lo vuelve a abrir con las mismas
     * reglas que la subida: si el instalador no lo aceptaría, no se entrega.
     *
     * @return array<string,mixed> ok, file, files, bytes, demos; si falla, message
     */
    public function pack(string $slug, string $folder): array
    {
        if (!class_exists('ZipArchive')) {
            return $this->fail(t('This server cannot open ZIP files (the zip extension is missing)'));
        }
        if (!$this->themes->exists($slug)) {
            return $this->fail(t('The theme does not exist'));
        }
        $read = $this->themes->read($slug);
        $version = $read['ok'] && isset($read['data']['version']) && is_string($read['data']['version']) && preg_match('/^[0-9A-Za-z.+_-]{1,20}$/', $read['data']['version']) === 1 ? $read['data']['version'] : '0';
        $folder = rtrim(str_replace('\\', '/', $folder), '/');
        if (!is_dir($folder) && !mkdir($folder, 0777, true) && !is_dir($folder)) {
            return $this->fail(t('The folder for the ZIP cannot be created'));
        }
        $target = $folder . '/aifec-theme-' . $slug . '-' . $version . '.zip';
        $files = [];
        foreach (Files::files($this->themes->dir($slug)) as $relative) {
            $segments = explode('/', $relative);
            if (array_intersect($segments, self::DEVELOPMENT) !== [] || $segments[0][0] === '.') {
                continue;
            }
            $files[$slug . '/' . $relative] = $this->themes->dir($slug) . '/' . $relative;
        }
        $demos = [];
        $root = $this->themes->app()->root() . '/demos';
        $packages = is_dir($root) ? scandir($root) : false;
        foreach (is_array($packages) ? $packages : [] as $package) {
            $manifest = $root . '/' . $package . '/package.json';
            if ($package[0] === '.' || $package[0] === '_' || !is_file($manifest)) {
                continue;
            }
            $data = json_decode((string) file_get_contents($manifest), true);
            if (!is_array($data) || ($data['theme'] ?? null) !== $slug) {
                continue;
            }
            $demos[] = $package;
            foreach (Files::files($root . '/' . $package) as $relative) {
                $files[$slug . '/' . self::DEMO . '/' . $package . '/' . $relative] = $root . '/' . $package . '/' . $relative;
            }
        }
        ksort($files);
        $temporary = $target . '.tmp';
        @unlink($temporary);
        $zip = new \ZipArchive();
        if ($zip->open($temporary, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return $this->fail(t('The ZIP cannot be created'));
        }
        foreach ($files as $inside => $path) {
            $zip->addFile($path, $inside);
        }
        if (!$zip->close()) {
            @unlink($temporary);

            return $this->fail(t('The ZIP cannot be created'));
        }
        $check = new \ZipArchive();
        $plan = [];
        if ($check->open($temporary) === true) {
            $plan = $this->plan($check);
            $check->close();
        }
        if ($plan === [] || isset($plan['error'])) {
            @unlink($temporary);

            return $this->fail(isset($plan['error']) ? (string) $plan['error'] : t('The ZIP cannot be created'));
        }
        @unlink($target);
        rename($temporary, $target);

        return ['ok' => true, 'file' => $target, 'files' => count($files), 'bytes' => (int) filesize($target), 'demos' => $demos];
    }

    // ------------------------------------------------------------------ ayudas

    private function makeTemp(): string
    {
        $base = $this->tempBase !== '' ? $this->tempBase : rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/');
        if (!is_dir($base)) {
            mkdir($base, 0777, true);
        }
        $dir = $base . '/theme-zip-' . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        return $dir;
    }

    private function printable(string $text): string
    {
        $text = (string) preg_replace('/[^\x20-\x7e]/', '?', $text);

        return strlen($text) > 80 ? substr($text, 0, 80) . '…' : $text;
    }

    /**
     * @param array<string,mixed> $extra
     *
     * @return array<string,mixed>
     */
    private function fail(string $message, array $extra = []): array
    {
        return ['ok' => false, 'message' => $message] + $extra;
    }
}
