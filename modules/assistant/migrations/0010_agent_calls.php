<?php
/** AIFEC — apuntes de las llamadas de los programas que compran (panel «Agent purchases»). */
declare(strict_types=1);
use Aifec\Db\Db;
use Aifec\Db\Schema;
use Aifec\Db\TableDef;

return static function (Schema $schema, Db $db): void {
    // door: mcp, api, links o search. flow = resumen irreversible del carrito o de la sesión. Sin IP, navegador ni lo pedido.
    $schema->create('assistant_agent_calls', static function (TableDef $t): void {
        $t->id();
        $t->datetime('created_at');
        $t->string('door', 8);
        $t->string('tool', 40);
        $t->boolean('ok')->default(1);
        $t->string('error', 190)->nullable();
        $t->string('agent', 16)->default('unknown');
        $t->boolean('keyed')->default(0);
        $t->string('flow', 20)->default('');
        $t->string('order_number', 32)->nullable();
        $t->index(['created_at']);
    });
};
