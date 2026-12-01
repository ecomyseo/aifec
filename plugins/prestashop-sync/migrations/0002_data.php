<?php
/**
 * AIFEC — PrestaShop sync: firma de los precios y datos de cada producto del origen.
 *
 * signature: la de la última vez que se copiaron; attempts: veces seguidas que ha fallado.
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
    $schema->create('prestashop_sync_data', static function (TableDef $t): void {
        $t->integer('source_product');
        $t->string('signature', 32)->default('');
        $t->integer('attempts')->default(0);
        $t->datetime('updated_at');
        $t->primary(['source_product']);
    });
};
