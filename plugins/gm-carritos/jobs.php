<?php
/**
 * AIFEC — GM abandoned carts: tareas programadas. Con el plugin apagado no anotan, no programan y no envían nada; ninguna
 * recorre pedidos ni clientes.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Gm\Carritos\Tasks;

return ['cron' => [
    'gm_carritos.scan' => ['every' => 300, 'run' => [Tasks::class, 'scan'], 'description' => 'Notes the carts left unfinished in the last 24 hours and schedules their reminders'],
    'gm_carritos.dispatch' => ['every' => 300, 'run' => [Tasks::class, 'dispatch'], 'description' => 'Sends the cart reminders that are due'],
    'gm_carritos.winback' => ['every' => 'daily@10:20', 'run' => [Tasks::class, 'winback'], 'description' => 'Writes to the customers who have not ordered for a while'],
    'gm_carritos.cleanup' => ['every' => 'daily@04:30', 'run' => [Tasks::class, 'cleanup'], 'description' => 'Deletes the cart data that has outlived its retention period'],
]];
