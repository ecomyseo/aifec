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
 * Caché en ficheros del sitio, con caducidad y con etiquetas.
 *
 * Cada entrada es un fichero PHP (lo acelera la OPcache). Una entrada puede llevar etiquetas
 * («product:12», «catalog»); al invalidar una etiqueta, todas las entradas que la llevan dejan de valer
 * sin recorrer el disco: cada etiqueta tiene un número de versión y la entrada guarda el que vio al escribirse.
 *
 * Las versiones se suben bajo un cerrojo y releyendo el fichero, para que dos procesos no se deshagan la subida. Cada
 * fichero lleva además un sello de su escritura: si OPcache sigue con la copia compilada anterior (lo que reescribe la
 * consola no invalida la OPcache de PHP-FPM), se nota y se vuelve a compilar.
 *
 * Solo admite valores que se puedan escribir como código PHP: escalares, null y arrays de ellos.
 */
final class Cache
{
    /** @var string */
    private $dir;

    /** @var Clock */
    private $clock;

    /** @var array<string,int>|null versiones de las etiquetas */
    private $tags;

    /** @var array<string,mixed> lo ya leído en esta petición */
    private $memory = [];

    /** @var bool|null ¿puede OPcache seguir ejecutando la copia anterior de un fichero reescrito? */
    private static $mayLag;

    /** La «etiqueta» que cambia al vaciar la caché: la llevan todas las entradas. */
    private const GENERATION = '@';

    public function __construct(string $dir, Clock $clock)
    {
        $this->dir = rtrim(str_replace('\\', '/', $dir), '/');
        $this->clock = $clock;
    }

    /**
     * @param mixed $default
     *
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        if (array_key_exists($key, $this->memory)) {
            return $this->memory[$key];
        }
        $file = $this->file($key);
        if (!is_file($file)) {
            return $default;
        }
        $entry = self::load($file);
        if (!is_array($entry) || !array_key_exists('v', $entry)) {
            return $default;
        }
        if ((int) $entry['e'] !== 0 && (int) $entry['e'] < $this->clock->now()) {
            return $default;
        }
        foreach ((array) $entry['t'] as $tag => $version) {
            if ($this->tagVersion((string) $tag) !== (int) $version) {
                return $default;
            }
        }
        $this->memory[$key] = $entry['v'];

        return $entry['v'];
    }

    /**
     * @param mixed    $value
     * @param int      $ttl   segundos; 0 = sin caducidad
     * @param string[] $tags
     */
    public function set(string $key, $value, int $ttl = 0, array $tags = []): void
    {
        $versions = [self::GENERATION => $this->tagVersion(self::GENERATION)];
        foreach ($tags as $tag) {
            $versions[$tag] = $this->tagVersion($tag);
        }
        $entry = ['e' => $ttl > 0 ? $this->clock->now() + $ttl : 0, 't' => $versions, 'v' => $value];
        $this->write($this->file($key), $entry);
        $this->memory[$key] = $value;
    }

    /**
     * Devuelve lo guardado o, si no vale, lo calcula con la función y lo guarda.
     *
     * @param string[] $tags
     *
     * @return mixed
     */
    public function remember(string $key, int $ttl, callable $compute, array $tags = [])
    {
        $marker = "\0af-miss\0";
        $value = $this->get($key, $marker);
        if ($value !== $marker) {
            return $value;
        }
        $value = $compute();
        $this->set($key, $value, $ttl, $tags);

        return $value;
    }

    public function delete(string $key): void
    {
        unset($this->memory[$key]);
        $file = $this->file($key);
        if (is_file($file)) {
            @unlink($file);
            self::forget($file);
        }
    }

    /**
     * Invalida todo lo que lleve alguna de estas etiquetas (también las páginas guardadas).
     *
     * @param string[] $tags
     */
    public function flushTags(array $tags): void
    {
        if ($tags === []) {
            return;
        }
        $this->locked(function () use ($tags): void {
            // Se relee del disco ya con el cerrojo: lo cargado al empezar la petición puede ir por detrás de otro proceso.
            $current = $this->readTags(true);
            foreach ($tags as $tag) {
                $current[$tag] = (isset($current[$tag]) ? (int) $current[$tag] : 0) + 1;
            }
            $this->write($this->dir . '/tags.php', $current);
            if ($this->tags === null) {
                $this->tags = $current;

                return;
            }
            // Esta petición solo se pone al día en lo que ella ha cambiado: el resto sigue como en su foto (snapshot).
            foreach ($tags as $tag) {
                $this->tags[$tag] = $current[$tag];
            }
        });
        $this->memory = [];
    }

    /**
     * Fija las versiones de las etiquetas antes de leer ningún dato (al empezar una petición): lo que se guarde después las
     * lleva y, si otro proceso cambia algo mientras se pinta, la copia nace caducada en vez de dar por bueno lo viejo.
     */
    public function snapshot(): void
    {
        $this->memory = [];
        $this->tags = null;
        $this->loadTags();
    }

    /** Vacía la caché entera del sitio. */
    public function flush(): void
    {
        $this->memory = [];
        $this->tags = null;
        if (!is_dir($this->dir)) {
            return;
        }
        $this->locked(function (): void {
            $items = scandir($this->dir);
            foreach (is_array($items) ? $items : [] as $item) {
                // El cerrojo se queda: borrarlo dejaría a dos procesos con cerrojos distintos.
                if ($item === '.' || $item === '..' || $item === 'tags.lock') {
                    continue;
                }
                $path = $this->dir . '/' . $item;
                if (is_dir($path) && !is_link($path)) {
                    self::removeDir($path);
                } else {
                    @unlink($path);
                }
            }
            // Generación nueva: lo que escriba una petición que ya estaba en marcha no vuelve a valer.
            $this->write($this->dir . '/tags.php', [self::GENERATION => random_int(1, PHP_INT_MAX)]);
        });
    }

    public function tagVersion(string $tag): int
    {
        $this->loadTags();

        return isset($this->tags[$tag]) ? (int) $this->tags[$tag] : 0;
    }

    public function dir(): string
    {
        return $this->dir;
    }

    private function loadTags(): void
    {
        if ($this->tags === null) {
            $this->tags = $this->readTags(false);
        }
    }

    /**
     * @return array<string,int>
     */
    private function readTags(bool $recompile): array
    {
        $file = $this->dir . '/tags.php';
        if (!is_file($file)) {
            return [];
        }
        if ($recompile) {
            self::forget($file);
        }
        $tags = self::load($file);

        // Un fichero de versiones estropeado no puede dar por bueno lo guardado: generación nueva.
        return is_array($tags) ? $tags : [self::GENERATION => random_int(1, PHP_INT_MAX)];
    }

    /** Ejecuta la función con el cerrojo de las versiones (un fichero aparte, porque tags.php se cambia de nombre). */
    private function locked(callable $fn): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
        $lock = $this->dir . '/tags.lock';
        $handle = @fopen($lock, 'c');
        if ($handle === false) {
            $handle = @fopen($lock, 'r'); // de otro usuario del sistema: leerlo basta para el cerrojo
        }
        if ($handle !== false) {
            @flock($handle, LOCK_EX);
        }
        try {
            $fn();
        } finally {
            if ($handle !== false) {
                @flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    private function file(string $key): string
    {
        $hash = md5($key);

        return $this->dir . '/data/' . substr($hash, 0, 2) . '/' . $hash . '.php';
    }

    /**
     * @param mixed $value
     */
    private function write(string $file, $value): void
    {
        self::export($file, $value);
    }

    /**
     * Escribe un fichero PHP que devuelve un valor (`return [...];`), de forma atómica: se escribe a un temporal y se
     * cambia de nombre, así quien lo lee a la vez ve el viejo o el nuevo, nunca uno a medias. OPcache lo deja en memoria.
     * Lo usan las cachés del arranque (boot.php, settings.php, lang-xx.php). Devuelve false si no se pudo escribir.
     *
     * @param mixed $value escalares, null y arrays de ellos
     */
    public static function export(string $file, $value): bool
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $code = "<?php\n\$afStamp = '" . bin2hex(random_bytes(8)) . "';\nreturn " . var_export($value, true) . ";\n";
        if (@file_put_contents($tmp, $code, LOCK_EX) === false) {
            return false;
        }
        // En Windows no se puede cambiar de nombre sobre un fichero que otro proceso tiene abierto en ese instante.
        for ($try = 1; !@rename($tmp, $file); ++$try) {
            if ($try >= 20) {
                @unlink($tmp);

                return false;
            }
            usleep(2000);
        }
        self::forget($file);

        return true;
    }

    private static function forget(string $file): void
    {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    /**
     * Incluye un fichero de datos. Si OPcache puede ir por detrás del disco (validate_timestamps apagado, o dentro de su
     * margen de revalidación) y el sello compilado no es el del fichero, lo vuelve a compilar.
     *
     * @return mixed
     */
    private static function load(string $file)
    {
        $afStamp = '';
        $value = @include $file;
        if (self::compiledMayLag()) {
            $head = (string) @file_get_contents($file, false, null, 0, 36);
            if (strncmp($head, "<?php\n\$afStamp = '", 18) === 0 && substr($head, 18, 16) !== $afStamp) {
                self::forget($file);
                $value = @include $file;
            }
        }

        return $value;
    }

    private static function compiledMayLag(): bool
    {
        if (self::$mayLag === null) {
            self::$mayLag = function_exists('opcache_invalidate')
                && filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)
                && (!filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOLEAN) || (int) ini_get('opcache.revalidate_freq') > 0);
        }

        return self::$mayLag;
    }

    /**
     * Lee un fichero escrito con export(). Null si no existe o está dañado (a medias, con basura): quien lo pide lo rehace.
     *
     * @return mixed|null
     */
    public static function import(string $file)
    {
        if (!is_file($file)) {
            return null;
        }
        // Un fichero machacado con texto sin PHP se escribiría en la salida al incluirlo: se recoge y se tira.
        ob_start();
        try {
            $value = self::load($file);
        } catch (\Throwable $e) {
            $value = null;
        } finally {
            ob_end_clean();
        }

        return $value === false ? null : $value;
    }

    public static function removeDir(string $dir, bool $removeSelf = true): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach (is_array($items) ? $items : [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                self::removeDir($path, true);
            } else {
                @unlink($path);
            }
        }
        if ($removeSelf) {
            @rmdir($dir);
        }
    }
}
