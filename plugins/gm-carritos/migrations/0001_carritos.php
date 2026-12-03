<?php
/**
 * AIFEC — GM abandoned carts: las seis tablas del plugin.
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
    // La foto de un carrito con correo. cart_id: el carrito del núcleo; restored_cart_id: el que se rehízo al pulsar el enlace
    // del recordatorio en otro navegador (así el pedido se sigue atribuyendo a la misma fila). status: active/recovered/closed.
    $schema->create('gm_carritos_cart', static function (TableDef $t): void {
        $t->id();
        $t->bigInteger('cart_id');
        $t->bigInteger('restored_cart_id')->nullable();
        $t->bigInteger('customer_id')->nullable();
        $t->string('lang', 8)->default('');
        $t->string('email', 191)->default('');
        $t->string('phone', 40)->default('');
        $t->string('name', 120)->default('');
        $t->integer('total')->default(0);
        $t->string('currency', 3)->default('EUR');
        $t->integer('items')->default(0);
        $t->text('snapshot')->nullable();
        $t->string('category', 191)->default('');
        $t->string('status', 16)->default('active');
        $t->bigInteger('order_id')->nullable();
        $t->integer('order_total')->default(0);
        $t->string('source', 16)->default('cart');
        $t->datetime('created_at');
        $t->datetime('updated_at');
        $t->datetime('recovered_at')->nullable();
        $t->unique(['cart_id']);
        $t->index(['status', 'updated_at']);
        $t->index(['email']);
        $t->index(['restored_cart_id']);
    });

    // Un envío por carrito, etapa (horas) y canal. La clave única es la que impide mandar dos veces lo mismo.
    $schema->create('gm_carritos_sends', static function (TableDef $t): void {
        $t->id();
        $t->bigInteger('ref_id');
        $t->integer('step');
        $t->string('channel', 12)->default('email');
        $t->string('status', 12)->default('pending');
        $t->string('reason', 40)->default('');
        $t->string('design', 32)->default('');
        $t->string('subject', 255)->default('');
        $t->boolean('ai')->default(0);
        $t->datetime('scheduled_at');
        $t->datetime('claimed_at')->nullable();
        $t->datetime('sent_at')->nullable();
        $t->datetime('opened_at')->nullable();
        $t->datetime('clicked_at')->nullable();
        $t->bigInteger('mail_id')->nullable();
        $t->string('message_ref', 64)->default('');
        $t->datetime('created_at');
        $t->unique(['ref_id', 'step', 'channel']);
        $t->index(['status', 'scheduled_at']);
    });

    // El permiso dado (o retirado) en la caja. Solo se añaden filas: es la prueba de lo que se aceptó y cuándo. Sin IP.
    $schema->create('gm_carritos_consents', static function (TableDef $t): void {
        $t->id();
        $t->string('email', 191)->default('');
        $t->string('phone', 40)->default('');
        $t->string('channel', 12)->default('email');
        $t->boolean('granted')->default(0);
        $t->text('wording')->nullable();
        $t->string('source', 24)->default('checkout');
        $t->bigInteger('cart_id')->nullable();
        $t->datetime('created_at');
        $t->index(['email']);
        $t->index(['phone']);
        $t->index(['cart_id']);
    });

    // Las bajas. No caducan.
    $schema->create('gm_carritos_unsub', static function (TableDef $t): void {
        $t->id();
        $t->string('kind', 8);
        $t->string('value', 191);
        $t->string('source', 24)->default('link');
        $t->datetime('created_at');
        $t->unique(['kind', 'value']);
    });

    // «Hace tiempo que no te vemos»: se apunta al cobrar un pedido, para dentro de N días. Nunca se rellena con lo ya vendido.
    $schema->create('gm_carritos_winback', static function (TableDef $t): void {
        $t->id();
        $t->string('email', 191);
        $t->bigInteger('customer_id')->nullable();
        $t->string('lang', 8)->default('');
        $t->string('name', 120)->default('');
        $t->bigInteger('order_id')->nullable();
        $t->datetime('due_at');
        $t->string('status', 12)->default('pending');
        $t->string('reason', 40)->default('');
        $t->boolean('ai')->default(0);
        $t->bigInteger('mail_id')->nullable();
        $t->datetime('sent_at')->nullable();
        $t->datetime('last_contact_at')->nullable();
        $t->datetime('created_at');
        $t->datetime('updated_at');
        $t->unique(['email']);
        $t->index(['status', 'due_at']);
    });

    // El registro de actividad que se ve en el panel. Sin correos ni teléfonos: solo identificadores.
    $schema->create('gm_carritos_events', static function (TableDef $t): void {
        $t->id();
        $t->string('level', 8)->default('info');
        $t->string('event', 40);
        $t->string('message', 500)->default('');
        $t->bigInteger('ref_id')->nullable();
        $t->datetime('created_at');
        $t->index(['created_at']);
    });
};
