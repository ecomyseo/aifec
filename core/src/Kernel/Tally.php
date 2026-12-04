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
 * Lo que una página apunta para sumarlo después: contadores que no merecen una escritura en la base de datos mientras alguien
 * mira la tienda, y que hay que seguir contando cuando la página sale de la caché sin que la aplicación arranque.
 *
 * Cada apunte es una línea JSON en un fichero por canal (var/logs/tally-<canal>.jsonl); quien sabe sumarlos los recoge con
 * drain(), normalmente una tarea programada. En los apuntes no va nada de quien visita.
 */
final class Tally
{
    /** Con el fichero más grande que esto (la tarea que suma lleva mucho sin pasar) no se apunta nada más. */
    public const MAX_BYTES = 4194304;

    /**
     * @param array<int,mixed> $notes lista de [canal, datos], como en Response::$tally
     */
    public static function add(Site $site, array $notes, Clock $clock): void
    {
        try {
            $lines = [];
            foreach ($notes as $note) {
                if (!is_array($note) || !isset($note[0], $note[1]) || !is_array($note[1])
                    || preg_match('/^[a-z][a-z0-9-]{0,30}$/', (string) $note[0]) !== 1) {
                    continue;
                }
                $line = json_encode(['t' => $clock->now()] + $note[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($line !== false) {
                    $lines[(string) $note[0]][] = $line;
                }
            }
            foreach ($lines as $channel => $some) {
                $file = self::file($site, (string) $channel);
                clearstatcache(true, $file);
                if (is_file($file) && filesize($file) > self::MAX_BYTES) {
                    continue;
                }
                @file_put_contents($file, implode("\n", $some) . "\n", FILE_APPEND | LOCK_EX);
            }
        } catch (\Throwable $e) {
            // Contar nunca rompe una página.
        }
    }

    /**
     * Entrega a $apply los apuntes pendientes de un canal, en el orden en que se hicieron, y los borra. Si $apply lanza una
     * excepción, la tanda se queda para la próxima vez (por eso $apply tiene que aplicarla entera o nada).
     *
     * @param callable $apply function (array<int,array<string,mixed>> $rows): void; cada fila lleva «t», cuándo se apuntó
     *
     * @return int cuántos apuntes se entregaron
     */
    public static function drain(Site $site, string $channel, callable $apply): int
    {
        $file = self::file($site, $channel);
        $base = substr($file, 0, -strlen('.jsonl'));
        clearstatcache(true, $file);
        if (is_file($file)) {
            // Se aparta con un nombre que ordena por hora: lo que se apunte desde ahora va a un fichero nuevo.
            @rename($file, $base . '.' . sprintf('%017.6F', microtime(true)) . '-' . bin2hex(random_bytes(3)) . '.work');
        }
        $pending = glob($base . '.*.work') ?: [];
        sort($pending, SORT_STRING);
        $done = 0;
        foreach ($pending as $work) {
            $handle = @fopen($work, 'r+b');
            if ($handle === false) {
                continue;
            }
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                // Lo está sumando otro proceso, o aún lo está escribiendo alguien.
                fclose($handle);
                continue;
            }
            try {
                $rows = [];
                while (($line = fgets($handle)) !== false) {
                    $row = json_decode($line, true);
                    if (is_array($row)) {
                        $rows[] = $row;
                    }
                }
                if ($rows !== []) {
                    $apply($rows);
                }
                // Vaciado antes de soltar el bloqueo: quien lo tuviera ya abierto no vuelve a sumar lo mismo.
                ftruncate($handle, 0);
                $done += count($rows);
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            @unlink($work);
        }

        return $done;
    }

    private static function file(Site $site, string $channel): string
    {
        return $site->path('logs', true) . '/tally-' . $channel . '.jsonl';
    }
}
