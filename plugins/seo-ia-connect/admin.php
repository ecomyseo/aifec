<?php
/**
 * AIFEC — SEO IA Connect: permisos y menú del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

$screen = static function (string $label, string $path, int $order, string $tab): array {
    return ['label' => $label, 'url' => '/admin/seo-ia-connect' . $path, 'cap' => 'seo-ia-connect.view', 'order' => $order, 'tabs' => 'seo-ia-connect', 'tab' => $tab, 'menu_label' => 'SEO IA Connect'];
};

return [
    'caps' => [
        'seo-ia-connect.view' => 'See the connection with Sistema SEO IA and its change history',
        'seo-ia-connect.manage' => 'Connect the shop, choose what Sistema SEO IA may change and undo changes',
    ],
    'menu' => [
        ['group' => 'marketing', 'items' => [
            $screen('SEO IA Connect', '', 91, 'Connection'),
            $screen('SEO change permissions', '/permisos', 92, 'Permissions'),
            $screen('SEO change history', '/historial', 93, 'History'),
        ]],
    ],
];
