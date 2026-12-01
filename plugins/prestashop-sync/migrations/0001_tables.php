<?php
/**
 * AIFEC — PrestaShop sync: tablas.
 *
 * stock: lo último que se aplicó de cada producto y combinación del origen.
 * texts: la cola de textos que reescribe la IA y el resultado, para poder volver a ponerlo.
 * orders: la bandeja de salida de los pedidos que hay que apuntar en la tienda de origen.
 * failed: lo nuevo que no se pudo traer, para no reintentarlo sin parar.
 * locks: para que no haya dos pasadas del mismo trabajo a la vez.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Db\Db;
use Aifec\Db\Schema;
use Aifec\Db\TableDef;

return static function (Schema $schema, Db $db): void {
    $schema->create('prestashop_sync_stock', static function (TableDef $t): void {
        $t->integer('source_product');
        $t->integer('source_variant')->default(0);
        $t->integer('qty')->default(0);
        $t->boolean('active')->default(1);
        $t->datetime('updated_at');
        $t->primary(['source_product', 'source_variant']);
    });
    $schema->create('prestashop_sync_texts', static function (TableDef $t): void {
        $t->string('entity', 10)->default('product');
        $t->bigInteger('entity_id');
        $t->string('status', 12)->default('pending');
        $t->integer('attempts')->default(0);
        $t->string('error', 191)->nullable();
        $t->text('result')->nullable();
        $t->datetime('updated_at');
        $t->primary(['entity', 'entity_id']);
        $t->index(['status', 'updated_at'], 'ps_sync_texts_status');
    });
    $schema->create('prestashop_sync_orders', static function (TableDef $t): void {
        $t->bigInteger('order_id');
        $t->string('number', 40);
        $t->string('status', 16)->default('pending');
        $t->integer('attempts')->default(0);
        $t->datetime('event_at');
        $t->datetime('next_try_at')->nullable();
        $t->integer('ps_order_id')->nullable();
        $t->string('ps_reference', 40)->nullable();
        $t->string('error', 191)->nullable();
        $t->datetime('sent_at')->nullable();
        $t->timestamps();
        $t->primary(['order_id']);
        $t->index(['status', 'next_try_at'], 'ps_sync_orders_status');
    });
    $schema->create('prestashop_sync_failed', static function (TableDef $t): void {
        $t->integer('source_product');
        $t->integer('attempts')->default(0);
        $t->string('error', 191)->nullable();
        $t->datetime('updated_at');
        $t->primary(['source_product']);
    });
    $schema->create('prestashop_sync_locks', static function (TableDef $t): void {
        $t->string('name', 20);
        $t->datetime('until_at');
        $t->primary(['name']);
    });
};
