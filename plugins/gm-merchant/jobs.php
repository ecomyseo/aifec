<?php
/**
 * AIFEC — GM Google Merchant Center: la asociación de categorías en segundo plano.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Gm\Merchant\Tasks;

return [
    'handlers' => ['gm_merchant.map' => [Tasks::class, 'job']],
    'cron' => [
        'gm_merchant.map' => ['every' => 'daily@03:10', 'run' => [Tasks::class, 'daily'], 'description' => 'Links the new categories with the Google product taxonomy'],
    ],
];
