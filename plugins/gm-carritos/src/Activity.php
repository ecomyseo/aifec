<?php
/**
 * AIFEC — GM abandoned carts: el registro de actividad del panel. Nunca lleva correos ni teléfonos.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;

final class Activity
{
    public static function log(App $app, string $event, string $message = '', ?int $refId = null, string $level = 'info'): void
    {
        try {
            $app->db()->insert('gm_carritos_events', [
                'level' => $level,
                'event' => substr($event, 0, 40),
                'message' => self::clean($message),
                'ref_id' => $refId,
                'created_at' => $app->clock()->sql(),
            ]);
        } catch (\Throwable $e) {
            $app->log()->exception($e, 'gm-carritos.activity');
        }
    }

    public static function error(App $app, string $event, \Throwable $e, ?int $refId = null): void
    {
        $app->log()->exception($e, 'gm-carritos.' . $event);
        self::log($app, $event, get_class($e) . ': ' . $e->getMessage(), $refId, 'error');
    }

    private static function clean(string $message): string
    {
        $message = (string) preg_replace('/[^\s<>()"\']+@[^\s<>()"\']+/', '[email]', $message);
        $message = (string) preg_replace('/\+?\d[\d .-]{7,}\d/', '[number]', $message);

        return function_exists('mb_substr') ? mb_substr($message, 0, 500) : substr($message, 0, 500);
    }
}
