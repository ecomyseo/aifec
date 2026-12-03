<?php
/**
 * AIFEC — GM abandoned carts: los ajustes del plugin, con sus valores de serie.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Kernel\Clock;

final class Config
{
    public const ID = 'gm-carritos';
    public const STEPS = [8, 24, 48, 72];
    public const DESIGNS = [
        'hero_visual', 'grid_catalog', 'single_focus', 'editorial', 'minimal_text',
        'bold_promo', 'soft_card', 'dark_mode', 'magazine', 'polaroid',
    ];
    /** Horas de margen a partir de las cuales un envío atrasado ya no se manda. */
    public const LATE_HOURS = 12;

    public const DEFAULTS = [
        'enabled' => false,
        'use_ai' => true,
        'day_start' => 8,
        'day_end' => 21,
        'stage_8' => true,
        'stage_24' => true,
        'stage_48' => true,
        'stage_72' => true,
        'holidays' => '01-01,01-06,05-01,08-15,10-12,11-01,12-06,12-08,12-25',
        'throttle' => 30,
        'reply_to' => '',
        'test_mode' => false,
        'test_email' => '',
        'design' => 'auto',
        'brand_color' => '#2563eb',
        'brand_text' => '#ffffff',
        'track_opens' => false,
        'retention_days' => 90,
        'newsletter' => true,
        'checkbox' => true,
        'legitimate' => false,
        'consent_text' => '',
        'purpose_notice' => '',
        'privacy_url' => '',
        'faq' => true,
        'winback' => false,
        'winback_days' => 60,
        'wa_enabled' => false,
        'wa_consent' => true,
        'wa_text' => '',
        'wa_step' => '24',
    ];

    public static function bool(App $app, string $key): bool
    {
        return $app->settings()->bool('gm_carritos.' . $key, (bool) self::DEFAULTS[$key]);
    }

    public static function int(App $app, string $key, int $min, int $max): int
    {
        $value = $app->settings()->int('gm_carritos.' . $key, (int) self::DEFAULTS[$key]);

        return max($min, min($max, $value));
    }

    public static function str(App $app, string $key): string
    {
        return trim($app->settings()->str('gm_carritos.' . $key, (string) self::DEFAULTS[$key]));
    }

    /** @return int[] las etapas encendidas */
    public static function steps(App $app): array
    {
        $out = [];
        foreach (self::STEPS as $step) {
            if (self::bool($app, 'stage_' . $step)) {
                $out[] = $step;
            }
        }

        return $out;
    }

    /** @return array{0:int,1:int} hora de inicio y de fin del horario de envío; una pareja imposible vale 8 y 21 */
    public static function window(App $app): array
    {
        $start = self::int($app, 'day_start', 0, 23);
        $end = self::int($app, 'day_end', 1, 24);

        return $start < $end ? [$start, $end] : [8, 21];
    }

    public static function shopName(App $app, string $lang): string
    {
        $name = trim($app->settings()->str('store.name', (string) $app->site()->get('name', '')));
        if ($name === '') {
            $name = GenericCopy::label($lang, 'our_store');
        }

        return $name;
    }

    public static function brandColor(App $app, string $key): string
    {
        $color = self::str($app, $key);

        return preg_match('/^#[0-9a-fA-F]{6}$/D', $color) === 1 ? $color : (string) self::DEFAULTS[$key];
    }

    /**
     * El momento desde el que se miran los carritos. Se apunta al encender el plugin y se borra al apagarlo: así al
     * encenderlo no se escribe a nadie por lo que dejó antes.
     */
    public static function since(App $app): int
    {
        return Clock::parse($app->settings()->str('gm_carritos.since', ''));
    }

    /**
     * Pone al día la marca anterior. Devuelve true si el plugin está encendido.
     * Se llama desde las tareas y al guardar los ajustes: vale también si se enciende desde la consola.
     */
    public static function gate(App $app): bool
    {
        $enabled = self::bool($app, 'enabled');
        $since = self::since($app);
        if ($enabled && $since === 0) {
            self::reset($app);
            $app->settings()->set('gm_carritos.since', $app->clock()->sql());
        } elseif (!$enabled && $since > 0) {
            self::reset($app);
            $app->settings()->delete('gm_carritos.since');
        }

        return $enabled;
    }

    /** Anula todo lo programado y cierra los carritos en marcha: lo que quedó de antes no se manda nunca. */
    private static function reset(App $app): void
    {
        $db = $app->db();
        $db->run("UPDATE {gm_carritos_sends} SET status = 'expired', reason = 'switched_off' WHERE status IN ('pending', 'sending')");
        $db->run("UPDATE {gm_carritos_winback} SET status = 'expired', reason = 'switched_off', updated_at = ? WHERE status = 'pending'", [$app->clock()->sql()]);
        $db->run("UPDATE {gm_carritos_cart} SET status = 'closed' WHERE status = 'active'");
    }
}
