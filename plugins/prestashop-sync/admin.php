<?php
/**
 * AIFEC — PrestaShop sync en el panel: permisos, menú y la lista de pedidos enviados a la tienda de origen.
 *
 * La lista es de solo lectura: sirve para ver qué pedido no ha llegado y por qué.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

return [
    'caps' => [
        'pssync.view' => 'See the orders sent to the source shop',
        'pssync.edit' => 'Change the PrestaShop sync settings',
    ],
    'menu' => [
        ['group' => 'sales', 'items' => [
            ['label' => 'Orders sent to PrestaShop', 'resource' => 'prestashop_sync_orders', 'cap' => 'pssync.view', 'order' => 75],
        ]],
        ['group' => 'settings', 'items' => [
            ['label' => 'PrestaShop sync', 'settings' => 'prestashop-sync', 'cap' => 'pssync.edit', 'order' => 75],
        ]],
    ],
    'resources' => [
        'prestashop_sync_orders' => [
            'table' => 'prestashop_sync_orders', 'key' => 'order_id', 'title' => 'Orders sent to PrestaShop', 'singular' => 'Order', 'label_field' => 'number', 'cap' => 'pssync',
            'readonly' => true, 'can_create' => false, 'can_delete' => false, 'timestamps' => false,
            'list' => [
                'columns' => [
                    'number' => ['label' => 'Order', 'sort' => true],
                    'status' => ['label' => 'Status', 'type' => 'badge', 'sort' => true, 'map' => [
                        'pending' => ['To send', 'info'], 'sent' => ['Registered', 'ok'], 'cancel_pending' => ['Cancellation to send', 'warn'],
                        'cancelled' => ['Cancelled', 'info'], 'stale' => ['Not delivered', 'bad'],
                    ]],
                    'ps_reference' => ['label' => 'Reference in PrestaShop'],
                    'attempts' => ['label' => 'Attempts', 'hide_sm' => true],
                    'event_at' => ['label' => 'Date', 'type' => 'datetime', 'sort' => true, 'hide_sm' => true],
                    'error' => ['label' => 'Last error', 'limit' => 80, 'hide_sm' => true],
                ],
                'search' => ['number', 'ps_reference'],
                'filters' => ['status' => ['label' => 'Status', 'options' => [
                    'pending' => 'To send', 'sent' => 'Registered', 'cancel_pending' => 'Cancellation to send', 'cancelled' => 'Cancelled', 'stale' => 'Not delivered',
                ]]],
                'sort' => ['order_id', 'desc'],
                'per_page' => 50,
            ],
            'help' => 'Each paid order is registered in the PrestaShop shop the catalogue came from. What cannot be delivered in 24 hours stays here as not delivered: register it there by hand.',
        ],
    ],
];
