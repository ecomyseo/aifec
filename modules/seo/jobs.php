<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Modules\Seo\IndexNow;

return [
    'cron' => [
        'seo.indexnow' => [
            'every' => 'daily@05:20',
            'run' => [IndexNow::class, 'task'],
            'description' => 'Tells the IndexNow search engines about the product pages changed in the last 24 hours (if the setting is on)',
        ],
    ],
];
