<?php
/**
 * AIFEC — PrestaShop sync: ajustes. Todos los interruptores nacen apagados.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

return [
    'title' => 'PrestaShop sync',
    'description' => 'Stock, new products, AI texts and orders with the PrestaShop shop the catalogue came from',
    'icon' => 'refresh',
    'cap' => 'pssync.edit',
    'help' => "The source shop rules the stock and the on or off state of each product. Names and descriptions are not copied again.\nOrders are changed here, not in the source shop. An order cancelled or refunded in full here is cancelled there too; partial refunds are not sent.\nThe source database is only read.",
    'tabs' => [
        'pssyncwhat' => ['label' => 'What it does', 'fields' => [
            'prestashop_sync.stock' => ['type' => 'toggle', 'label' => 'Keep the stock up to date', 'default' => false, 'hint' => 'Every minute the stock and the on or off state of the products are copied from the source shop. Every night, the products and combinations deleted there are switched off here.'],
            'prestashop_sync.data' => ['type' => 'toggle', 'label' => 'Keep the prices and data up to date', 'default' => false, 'hint' => 'Every five minutes, what has changed in the source shop is copied: prices, offers, references, barcodes, weight and size, brand, categories, photos and combinations. Names, descriptions, search engine texts and addresses are not touched. The first pass goes over the whole catalogue little by little.'],
            'prestashop_sync.new_products' => ['type' => 'toggle', 'label' => 'Bring new products and combinations', 'default' => false, 'hint' => 'About every four minutes. It needs a first import.'],
            'prestashop_sync.tidy' => ['type' => 'toggle', 'label' => 'Tidy what comes from the source shop', 'default' => false, 'hint' => 'The home category of the source shop is taken out of the menu and the breadcrumbs, and the links and the shop name are taken out of the imported texts.'],
            'prestashop_sync.rewrite' => ['type' => 'toggle', 'label' => 'Rewrite the texts with AI', 'default' => false, 'hint' => 'Name, summary, description, search engine texts and photo texts of every imported product, and the description of every category. It uses the AI of the shop and its daily limits.'],
            'prestashop_sync.orders' => ['type' => 'toggle', 'label' => 'Register paid orders in the source shop', 'default' => false, 'hint' => 'Only orders paid with this on. Their stock goes down there; no invoice and no emails are created there.'],
        ]],
        'pssyncsource' => ['label' => 'Source shop', 'fields' => [
            'prestashop_sync.db_host' => ['type' => 'text', 'label' => 'Database server', 'default' => '127.0.0.1', 'rules' => 'max:191'],
            'prestashop_sync.db_port' => ['type' => 'number', 'label' => 'Database port', 'default' => 3306, 'rules' => 'int|min:1|max:65535', 'width' => 'sm'],
            'prestashop_sync.db_name' => ['type' => 'text', 'label' => 'Database name', 'default' => '', 'rules' => 'max:191'],
            'prestashop_sync.db_user' => ['type' => 'text', 'label' => 'Database user', 'default' => '', 'rules' => 'max:191', 'hint' => 'A user that can only read the catalogue tables.'],
            'prestashop_sync.db_password' => ['type' => 'secret', 'label' => 'Database password'],
            'prestashop_sync.prefix' => ['type' => 'text', 'label' => 'Table prefix', 'default' => 'ps_', 'rules' => 'max:30', 'width' => 'sm'],
            'prestashop_sync.shop' => ['type' => 'number', 'label' => 'Shop number', 'default' => 1, 'rules' => 'int|min:1|max:100000', 'width' => 'sm', 'hint' => 'In a multishop source, the shop whose catalogue is copied.'],
            'prestashop_sync.base_url' => ['type' => 'text', 'label' => 'Shop address', 'default' => '', 'rules' => 'max:191', 'hint' => 'Used to bring the photos.'],
        ]],
        'pssyncorders' => ['label' => 'Orders', 'fields' => [
            'prestashop_sync.order_key' => ['type' => 'secret', 'label' => 'Order key', 'hint' => 'The same key as in the receiving module of the source shop, at least 32 characters. It is stored encrypted.'],
        ]],
    ],
];
