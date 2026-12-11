<?php
/**
 * AIFEC — SEO IA Connect: constantes, ajustes y permisos por campo. Los permisos solo se editan en la tienda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Config
{
    public const VERSION = '1.0.0';

    /** El único servidor con el que habla el plugin (el mismo de contract.hosts). */
    public const HOST = 'seotools.gmartos.es';

    public const MODES = ['blocked', 'suggest', 'approve', 'auto'];

    public const DEFAULT_DAILY_LIMIT = 50;

    private const PREFIX = 'seo-ia-connect.';

    /**
     * Los campos que conoce la plataforma. Un valor false = AIFEC no ofrece un servicio para escribirlo: va siempre «blocked».
     */
    public const FIELDS = [
        'producto' => [
            'meta_title' => true, 'meta_description' => true, 'name' => true, 'description_short' => true,
            'description' => true, 'legend' => true, 'tags' => false, 'link_rewrite' => true, 'redirect' => false,
        ],
        'categoria' => [
            'meta_title' => false, 'meta_description' => false, 'description' => false, 'link_rewrite' => true, 'redirect' => false,
        ],
        'marca' => ['meta_title' => false, 'meta_description' => false, 'description' => false],
        'cms' => ['meta_title' => true, 'meta_description' => true, 'content' => false],
    ];

    /**
     * @param mixed $default
     *
     * @return mixed
     */
    public static function get(App $app, string $key, $default = null)
    {
        return $app->settings()->get(self::PREFIX . $key, $default);
    }

    /** @param mixed $value */
    public static function set(App $app, string $key, $value): void
    {
        $app->settings()->set(self::PREFIX . $key, $value);
    }

    public static function delete(App $app, string $key): void
    {
        $app->settings()->delete(self::PREFIX . $key);
    }

    /** @return array<string,mixed> */
    public static function arr(App $app, string $key): array
    {
        $value = self::get($app, $key, []);

        return is_array($value) ? $value : [];
    }

    public static function int(App $app, string $key, int $default = 0): int
    {
        $value = self::get($app, $key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function str(App $app, string $key): string
    {
        $value = self::get($app, $key, '');

        return is_scalar($value) ? (string) $value : '';
    }

    public static function stopped(App $app): bool
    {
        return self::int($app, 'stop') === 1;
    }

    /** Tope de cambios al día; 0 = sin tope. */
    public static function dailyLimit(App $app): int
    {
        return max(0, self::int($app, 'daily_limit', self::DEFAULT_DAILY_LIMIT));
    }

    public static function writable(string $type, string $field): bool
    {
        return !empty(self::FIELDS[$type][$field]);
    }

    public static function mode(App $app, string $type, string $field): string
    {
        if (!self::writable($type, $field)) {
            return 'blocked';
        }
        $stored = self::arr($app, 'permissions');
        $mode = isset($stored[$type . '.' . $field]) ? (string) $stored[$type . '.' . $field] : '';
        if (in_array($mode, self::MODES, true)) {
            return $mode;
        }

        // Cambiar direcciones tiene consecuencias: hay que encenderlo a mano.
        return $field === 'link_rewrite' ? 'blocked' : 'suggest';
    }

    /** @return array<string,string> «tipo.campo» => modo */
    public static function permissions(App $app): array
    {
        $all = [];
        foreach (self::FIELDS as $type => $fields) {
            foreach (array_keys($fields) as $field) {
                $all[$type . '.' . $field] = self::mode($app, $type, $field);
            }
        }

        return $all;
    }

    public static function timezone(App $app): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) $app->site()->get('timezone', 'Europe/Madrid'));
        } catch (\Exception $e) {
            return new \DateTimeZone('UTC');
        }
    }

    /** Medianoche de hoy en la tienda (o la de mañana), como marca de tiempo. */
    public static function midnight(App $app, int $plusDays = 0): int
    {
        $date = (new \DateTime('@' . $app->clock()->now()))->setTimezone(self::timezone($app));
        $date->setTime(0, 0, 0);
        if ($plusDays !== 0) {
            $date->modify('+' . $plusDays . ' day');
        }

        return $date->getTimestamp();
    }
}
