<?php
/**
 * AIFEC — GM Google Merchant Center en el panel: permisos y menú.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

return [
    'caps' => [
        'gm-merchant.view' => 'See the Google Merchant Center categories',
        'gm-merchant.manage' => 'Change the Google Merchant Center categories and rebuild the feed',
    ],
    'menu' => [
        ['group' => 'marketing', 'items' => [
            ['label' => 'Google Merchant Center', 'url' => '/admin/gm-merchant', 'cap' => 'gm-merchant.view', 'order' => 80],
        ]],
    ],
];
