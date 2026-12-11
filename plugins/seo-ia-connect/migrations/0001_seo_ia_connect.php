<?php
/**
 * AIFEC — SEO IA Connect: la cola de cambios, el historial, los nonces usados y lo que no se ha podido enviar.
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
    $schema->create('seo_ia_connect_queue', static function (TableDef $t): void {
        $t->id();
        $t->string('element_type', 16);
        $t->bigInteger('element_id');
        $t->datetime('created_at');
        $t->unique(['element_type', 'element_id']);
    });

    $schema->create('seo_ia_connect_history', static function (TableDef $t): void {
        $t->id();
        $t->string('element_type', 16);
        $t->bigInteger('element_id');
        $t->string('field', 40);
        $t->bigInteger('sub_id')->default(0);
        $t->string('lang', 8);
        $t->text('old_value')->nullable();
        $t->text('new_value')->nullable();
        $t->bigInteger('proposal_id');
        $t->string('mode', 16);
        $t->datetime('created_at');
        $t->boolean('undone')->default(0);
        $t->boolean('reported')->default(1);
        $t->index(['proposal_id']);
        $t->index(['created_at']);
    });

    $schema->create('seo_ia_connect_nonces', static function (TableDef $t): void {
        $t->id();
        $t->string('nonce', 64);
        $t->datetime('created_at');
        $t->unique(['nonce']);
    });

    $schema->create('seo_ia_connect_skipped', static function (TableDef $t): void {
        $t->id();
        $t->string('element_type', 16);
        $t->bigInteger('element_id');
        $t->string('reason', 160);
        $t->datetime('created_at');
        $t->unique(['element_type', 'element_id']);
    });
};
