<?php
/**
 * AIFEC — GM Google Merchant Center: la tarea diaria (categorías nuevas) y el encargo del botón del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Kernel\App;

final class Tasks
{
    public static function daily(App $app): string
    {
        return Plugin::associate($app);
    }

    /** @param array<string,mixed> $payload */
    public static function job(array $payload, App $app): string
    {
        return Plugin::associate($app, !empty($payload['again']));
    }
}
