<?php
/**
 * AIFEC — correo: direcciones que han pedido no recibir más publicidad.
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
    $schema->create('mail_optouts', static function (TableDef $t): void {
        $t->id();
        $t->string('email', 191);
        $t->string('source', 20)->default('panel');
        $t->timestamps();
        $t->unique(['email']);
    });
};
