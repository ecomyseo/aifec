<?php
/**
 * AIFEC — GM Google Merchant Center: la categoría de Google de cada categoría de la tienda.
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
    // source: «ai» (la eligió la IA), «auto» (por el nombre), «none» (no se encontró) o «manual» (la puso una persona y
    // ninguna asociación automática la vuelve a tocar). excluded: sus productos no van al feed de Google.
    $schema->create('gm_merchant_categories', static function (TableDef $t): void {
        $t->id();
        $t->bigInteger('category_id');
        $t->integer('google_id')->default(0);
        $t->integer('excluded')->default(0);
        $t->string('source', 8)->default('none');
        $t->datetime('updated_at');
        $t->unique(['category_id']);
    });
};
