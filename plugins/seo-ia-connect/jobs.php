<?php
/**
 * AIFEC — SEO IA Connect: tareas programadas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Plugins\SeoIaConnect\Tasks;

return ['cron' => [
    'seo_ia_connect.work' => ['every' => 300, 'run' => [Tasks::class, 'work'], 'description' => 'Sends the catalogue and the sales totals to Sistema SEO IA and applies the allowed changes'],
]];
