<?php
/**
 * AIFEC — GM abandoned carts en el panel: permisos y menú. Todas las pantallas cuelgan de una sola entrada, en pestañas.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

$screen = static function (string $label, string $path, int $order, string $tab, string $cap = 'gm-carritos.view'): array {
    return ['label' => $label, 'url' => '/admin/gm-carritos' . $path, 'cap' => $cap, 'order' => $order, 'tabs' => 'gm-carritos', 'tab' => $tab, 'menu_label' => 'Abandoned carts'];
};

return [
    'caps' => [
        'gm-carritos.view' => 'See the abandoned carts and what has been sent',
        'gm-carritos.manage' => 'Send reminders, change the texts, the legal settings and the configuration',
    ],
    'menu' => [
        ['group' => 'sales', 'items' => [
            $screen('Abandoned carts', '', 71, 'Summary'),
            $screen('Unfinished carts', '/carritos', 72, 'Carts'),
            $screen('Reminders sent', '/envios', 73, 'Reminders'),
            $screen('Customer win-back', '/reactivacion', 74, 'Win-back'),
            $screen('Cart email texts and designs', '/plantillas', 75, 'Texts and designs'),
            $screen('Cart reminder permissions', '/legal', 76, 'Legal and permissions'),
            $screen('Cart reminder log', '/registro', 77, 'Log'),
            $screen('How cart recovery works', '/ayuda', 78, 'Help'),
            ['label' => 'Abandoned cart settings', 'settings' => 'gm-carritos', 'cap' => 'gm-carritos.manage', 'order' => 79, 'tabs' => 'gm-carritos', 'tab' => 'Settings', 'menu_label' => 'Abandoned carts'],
        ]],
    ],
];
