<?php
/**
 * AIFEC — PrestaShop sync: tareas programadas.
 *
 * Con el cron del servidor cada minuto, las existencias se revisan cada uno o dos minutos: un cambio llega antes de cinco.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Plugins\PrestashopSync\DataSync;
use Plugins\PrestashopSync\Deleted;
use Plugins\PrestashopSync\NewProducts;
use Plugins\PrestashopSync\Orders;
use Plugins\PrestashopSync\StockSync;
use Plugins\PrestashopSync\Texts;
use Plugins\PrestashopSync\Tidy;

return ['cron' => [
    'prestashop_sync.tidy' => ['every' => 600, 'run' => [Tidy::class, 'task'], 'description' => 'Removes the home category, the links and the source shop name from what was imported'],
    'prestashop_sync.orders' => ['every' => 60, 'run' => [Orders::class, 'task'], 'description' => 'Registers the paid orders in the PrestaShop source shop'],
    'prestashop_sync.stock' => ['every' => 60, 'run' => [StockSync::class, 'task'], 'description' => 'Brings stock changes from the PrestaShop source shop'],
    'prestashop_sync.products' => ['every' => 240, 'run' => [NewProducts::class, 'task'], 'description' => 'Brings new products and combinations from the PrestaShop source shop'],
    'prestashop_sync.data' => ['every' => 300, 'run' => [DataSync::class, 'task'], 'description' => 'Brings price and data changes from the PrestaShop source shop'],
    'prestashop_sync.deleted' => ['every' => 600, 'run' => [Deleted::class, 'task'], 'description' => 'Withdraws what has been deleted in the PrestaShop source shop'],
    'prestashop_sync.texts' => ['every' => 60, 'run' => [Texts::class, 'task'], 'description' => 'Rewrites the texts of imported products with AI'],
]];
