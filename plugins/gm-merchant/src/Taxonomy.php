<?php
/**
 * AIFEC — GM Google Merchant Center: la lista oficial de categorías de producto de Google, en castellano, incluida en el
 * plugin para no depender de la red.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

final class Taxonomy
{
    private const SEPARATOR = ' > ';

    /** @var array<int,string>|null */
    private static $all;

    /** @return array<int,string> id => ruta completa */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            $lines = file(dirname(__DIR__) . '/data/taxonomy.es-ES.txt', FILE_IGNORE_NEW_LINES);
            foreach ($lines !== false ? $lines : [] as $line) {
                if (preg_match('/^(\d+) - (.+?)\s*$/u', $line, $m) === 1) {
                    self::$all[(int) $m[1]] = $m[2];
                }
            }
        }

        return self::$all;
    }

    public static function has(int $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function path(int $id): string
    {
        return self::all()[$id] ?? '';
    }

    /** Las ramas generales: los dos primeros niveles. @return array<int,string> */
    public static function branches(): array
    {
        return array_filter(self::all(), static function (string $path): bool {
            return substr_count($path, self::SEPARATOR) < 2;
        });
    }

    public static function top(int $id): string
    {
        return explode(self::SEPARATOR, self::path($id))[0];
    }

    /** Una categoría y todo lo que cuelga de ella. @return array<int,string> */
    public static function subtree(int $id): array
    {
        $root = self::path($id);
        if ($root === '') {
            return [];
        }

        return array_filter(self::all(), static function (string $path) use ($root): bool {
            return $path === $root || strpos($path, $root . self::SEPARATOR) === 0;
        });
    }

    /** Sin IA: la categoría de Google cuyo nombre final es el de la categoría de la tienda. Cero si no hay una sola. */
    public static function byName(string $name): int
    {
        $wanted = self::key($name);
        if ($wanted === '') {
            return 0;
        }
        $found = [];
        foreach (self::all() as $id => $path) {
            $parts = explode(self::SEPARATOR, $path);
            if (self::key((string) end($parts)) === $wanted) {
                $found[] = $id;
            }
        }

        return count($found) === 1 ? $found[0] : 0;
    }

    private static function key(string $name): string
    {
        $name = strtr(mb_strtolower(trim($name), 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $words = preg_split('/[^a-z0-9ñ]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($words !== false ? $words : [] as $word) {
            $out[] = strlen($word) > 3 ? (string) preg_replace('/(es|s)$/', '', $word) : $word;
        }

        return implode(' ', $out);
    }
}
