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
 * Delante puede ir un primer nivel en memoria (CacheStore; APCu): guarda lo leído con el sello del fichero del que salió, así
 * que el fichero sigue mandando y lo que escriba o borre cualquier otro proceso se nota en la lectura siguiente.
 *
 * Solo admite valores que se puedan escribir como código PHP: escalares, null y arrays de ellos.
 */
final class Cache
{
    /** @var string */
    private $dir;

    /** @var Clock */
    private $clock;

    /** @var CacheStore|null primer nivel en memoria */
    private $first;

    /** @var array<string,int>|null versiones de las etiquetas */
    private $tags;

    /** @var array<string,mixed> lo ya leído en esta petición */
    private $memory = [];

    /** @var bool|null ¿puede OPcache seguir ejecutando la copia anterior de un fichero reescrito? */
    private static $mayLag;

    /** La «etiqueta» que cambia al vaciar la caché: la llevan todas las entradas. */
    private const GENERATION = '@';

    public function __construct(string $dir, Clock $clock, ?CacheStore $first = null)
    {
        $this->dir = rtrim(str_replace('\\', '/', $dir), '/');
        $this->clock = $clock;
        $this->first = $first;
    }

    /** La caché de un sitio; con APCu delante si el sitio lo pide (config.php «apcu») y este proceso lo tiene encendido. */
    public static function forSite(Site $site, Clock $clock): self
    {
        return new self($site->path('cache'), $clock, $site->get('apcu') && ApcuStore::available() ? new ApcuStore() : null);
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
        $entry = $this->first === null ? self::load($file) : $this->throughFirst($file);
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
        $file = $this->file($key);
        $stamp = $this->write($file, $entry);
        if ($this->first !== null && $stamp !== null) {
            $this->keep($file, $stamp, $entry);
        }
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
        if ($this->first !== null) {
            $this->first->remove($file);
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
     * La entrada del primer nivel si sigue siendo la del fichero; si no, la del fichero, que sube al primer nivel.
     *
     * @return mixed
     */
    private function throughFirst(string $file)
    {
        $stamp = self::stampOf($file);
        $entry = $stamp === '' ? null : $this->first->fetch($file, $stamp);
        if ($entry !== null) {
            return $entry;
        }
        $entry = self::load($file, $seen);
        // Se guarda con el sello de lo que se ha leído de verdad: si OPcache diera una copia vieja, no coincidiría con el del fichero.
        if ($seen !== '' && is_array($entry) && isset($entry['e'], $entry['t']) && array_key_exists('v', $entry)) {
            $this->keep($file, $seen, $entry);
        }

        return $entry;
    }

    /**
     * @param array<string,mixed> $entry
     */
    private function keep(string $file, string $stamp, array $entry): void
    {
        $expires = (int) $entry['e'];
        $left = $expires === 0 ? 0 : $expires - $this->clock->now();
        if ($expires === 0 || $left > 0) {
            $this->first->store($file, $stamp, $entry, $left);
        }
    }

    /**
     * @param mixed $value
     *
     * @return string|null el sello con el que ha quedado escrito; null si no se pudo escribir
     */
    private function write(string $file, $value): ?string
    {
        return self::put($file, $value);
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
        return self::put($file, $value) !== null;
    }

    /**
     * @param mixed $value
     *
     * @return string|null el sello de esta escritura; null si no se pudo escribir
     */
    private static function put(string $file, $value): ?string
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $stamp = bin2hex(random_bytes(8));
        $code = "<?php\n\$afStamp = '" . $stamp . "';\nreturn " . var_export($value, true) . ";\n";
        if (@file_put_contents($tmp, $code, LOCK_EX) === false) {
            return null;
        }
        // En Windows no se puede cambiar de nombre sobre un fichero que otro proceso tiene abierto en ese instante.
        for ($try = 1; !@rename($tmp, $file); ++$try) {
            if ($try >= 20) {
                @unlink($tmp);

                return null;
            }
            usleep(2000);
        }
        self::forget($file);

        return $stamp;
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
     * @param string|null $seen sale con el sello de la copia que se ha ejecutado (vacío si no lo lleva)
     *
     * @return mixed
     */
    private static function load(string $file, ?string &$seen = null)
    {
        $afStamp = '';
        $value = @include $file;
        if (self::compiledMayLag()) {
            $onDisk = self::stampOf($file);
            if ($onDisk !== '' && $onDisk !== $afStamp) {
                self::forget($file);
                $value = @include $file;
            }
        }
        $seen = (string) $afStamp;

        return $value;
    }

    /** El sello que lleva la cabecera del fichero; vacío si no lo lleva o no se puede leer. */
    private static function stampOf(string $file): string
    {
        $head = (string) @file_get_contents($file, false, null, 0, 36);

        return strncmp($head, "<?php\n\$afStamp = '", 18) === 0 ? substr($head, 18, 16) : '';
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
