<?php
/**
 * AIFEC — SEO IA Connect: cada motivo por el que un cambio se aplica o no, y que deshacer devuelve el valor anterior.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Plugins\SeoIaConnect\Applier;
use Plugins\SeoIaConnect\Catalog;
use Plugins\SeoIaConnect\Config;
use Plugins\SeoIaConnect\Fields;
use Plugins\SeoIaConnect\History;
use Plugins\SeoIaConnect\Sync;

require_once __DIR__ . '/helpers.php';

function sicColumn(App $app, int $product, string $column): string
{
    return (string) $app->db()->value('SELECT ' . $column . ' FROM {product_i18n} WHERE product_id = ? AND lang = ?', [$product, 'es']);
}

/** Aplica un solo cambio y devuelve «estado motivo». @param array<string,mixed> $change */
function sicApplyOne(App $app, array $change): string
{
    $results = Applier::apply($app, [$change]);

    return $results === [] ? '' : $results[0]['estado'] . ' ' . $results[0]['motivo'];
}

test('seo-ia-connect rechaza con su motivo todo lo que no se debe aplicar', function (): void {
    $app = sicApp();
    $p = aifecProduct($app, ['name' => 'Botella', 'meta_title' => 'Antes']);
    $change = sicChange(1, 'producto', $p, 'meta_title', 'Antes', 'Después');

    Config::set($app, 'stop', 1);
    same('rechazada parada_total_activa', sicApplyOne($app, $change));
    Config::set($app, 'stop', 0);

    same('rechazada permiso_suggest', sicApplyOne($app, $change));
    sicAllow($app, ['producto.meta_title' => 'blocked']);
    same('rechazada permiso_blocked', sicApplyOne($app, $change));

    sicAllow($app, [
        'producto.meta_title' => 'approve', 'producto.name' => 'approve', 'producto.description' => 'approve',
        'producto.legend' => 'approve', 'producto.tags' => 'auto', 'categoria.description' => 'auto',
    ]);
    same('rechazada campo_no_permitido', sicApplyOne($app, ['campo' => 'price'] + $change));
    same('rechazada campo_no_permitido', sicApplyOne($app, ['tipo' => 'pedido'] + $change));
    same('rechazada permiso_blocked', sicApplyOne($app, ['campo' => 'tags'] + $change), 'sin servicio para escribirlo, ni en automático');
    same('rechazada permiso_blocked', sicApplyOne($app, ['tipo' => 'categoria', 'campo' => 'description'] + $change));
    same('rechazada datos_incompletos', sicApplyOne($app, ['valor' => null] + $change));
    same('rechazada datos_incompletos', sicApplyOne($app, ['iso' => 'xx'] + $change));
    same('rechazada datos_incompletos', sicApplyOne($app, ['campo' => 'legend'] + $change));
    same('rechazada no_existe', sicApplyOne($app, ['id_elemento' => 999999] + $change));
    same('rechazada no_existe', sicApplyOne($app, ['campo' => 'legend', 'id_sub' => 999999] + $change));
    same('aplicada ya_estaba', sicApplyOne($app, ['valor' => 'Antes'] + $change));
    same('desfasada el_valor_ha_cambiado', sicApplyOne($app, ['hash_anterior' => sha1('Otro')] + $change));
    same('rechazada validacion_html', sicApplyOne($app, ['valor' => 'Un <b>título</b>'] + $change));
    same('rechazada validacion_largo', sicApplyOne($app, ['valor' => str_repeat('a', 192)] + $change));
    same('rechazada validacion_vacio', sicApplyOne($app, sicChange(2, 'producto', $p, 'name', 'Botella', '   ')));
    $text = sicColumn($app, $p, 'description');
    foreach (['<p>x</p><script>1</script>', '<img src="a.png" onerror="x()">', '<a href="javascript:x()">y</a>', '<iframe src="//a.test"></iframe>'] as $html) {
        same('rechazada validacion_html_peligroso', sicApplyOne($app, sicChange(3, 'producto', $p, 'description', $text, $html)), $html);
    }
    same('Antes', sicColumn($app, $p, 'meta_title'));
    same($text, sicColumn($app, $p, 'description'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_history}'));
});

test('seo-ia-connect aplica, guarda lo anterior y deshacer lo devuelve', function (): void {
    $app = sicApp();
    $media = aifecMedia($app, 'Foto');
    $p = aifecProduct($app, ['name' => 'Botella', 'summary' => 'Corto', 'meta_title' => 'Antes', 'images' => [$media]]);
    $page = cmsInsertPage($app, ['title' => 'Envíos']);
    sicAllow($app, [
        'producto.meta_title' => 'approve', 'producto.description_short' => 'auto', 'producto.legend' => 'auto', 'cms.meta_description' => 'auto',
    ]);

    same('aplicada aprobada', sicApplyOne($app, sicChange(10, 'producto', $p, 'meta_title', 'Antes', "  Botella   de acero\n ")));
    same('Botella de acero', sicColumn($app, $p, 'meta_title'));
    same('aplicada automatico', sicApplyOne($app, sicChange(11, 'producto', $p, 'description_short', 'Corto', 'Botella de acero de medio litro')));
    contains('medio litro', sicColumn($app, $p, 'summary'));
    same('aplicada automatico', sicApplyOne($app, sicChange(12, 'producto', $p, 'legend', 'Foto', 'Botella azul', ['id_sub' => $media])));
    same('Botella azul', (string) $app->db()->value('SELECT alt FROM {media} WHERE id = ?', [$media]));
    same('aplicada automatico', sicApplyOne($app, sicChange(13, 'cms', $page, 'meta_description', '', 'Cómo enviamos')));
    same('Cómo enviamos', (string) $app->db()->value('SELECT meta_description FROM {page_i18n} WHERE page_id = ?', [$page]));

    // La misma propuesta otra vez (la respuesta no llegó): se contesta, pero no se vuelve a escribir.
    same('aplicada ya_estaba', sicApplyOne($app, sicChange(10, 'producto', $p, 'meta_title', 'Botella de acero', 'Otra cosa')));
    same('Botella de acero', sicColumn($app, $p, 'meta_title'));

    $row = History::ofProposal($app, 10);
    same('Antes', $row['old_value']);
    same('', History::undo($app, (int) $row['id']));
    same('Antes', sicColumn($app, $p, 'meta_title'));
    same('ya_deshecho', History::undo($app, (int) $row['id']));
    same('deshecha deshecho_en_la_web', sicApplyOne($app, sicChange(10, 'producto', $p, 'meta_title', 'Antes', 'Botella de acero')));

    same('', History::undo($app, (int) History::ofProposal($app, 12)['id']));
    same('Foto', (string) $app->db()->value('SELECT alt FROM {media} WHERE id = ?', [$media]));

    // Si alguien lo ha cambiado a mano después, no se pisa sin confirmarlo.
    $app->db()->update('page_i18n', ['meta_description' => 'Escrito a mano'], ['page_id' => $page]);
    $id = (int) History::ofProposal($app, 13)['id'];
    same('cambiado_despues', History::undo($app, $id));
    same('', History::undo($app, $id, true));
    same('', (string) $app->db()->value('SELECT meta_description FROM {page_i18n} WHERE page_id = ?', [$page]));
});

test('seo-ia-connect cambia la dirección de un producto y no pisa la de otro', function (): void {
    $app = sicApp();
    $a = aifecProduct($app, ['name' => 'Uno', 'slug' => 'uno']);
    aifecProduct($app, ['name' => 'Dos', 'slug' => 'dos']);
    sicAllow($app, ['producto.link_rewrite' => 'auto']);
    same('rechazada error_al_guardar', sicApplyOne($app, sicChange(20, 'producto', $a, 'link_rewrite', 'uno', 'dos')));
    same('rechazada validacion_url', sicApplyOne($app, sicChange(21, 'producto', $a, 'link_rewrite', 'uno', 'Con Espacios')));
    same('producto/uno', $app->slugs()->path('product', $a, 'es'));
    same('aplicada automatico', sicApplyOne($app, sicChange(22, 'producto', $a, 'link_rewrite', 'uno', 'botella-acero')));
    same('producto/botella-acero', $app->slugs()->path('product', $a, 'es'));
    check($app->slugs()->resolve('es', 'producto/uno') !== null, 'la dirección antigua sigue llevando a algún sitio');
    same('', History::undo($app, (int) History::ofProposal($app, 22)['id']));
    same('producto/uno', $app->slugs()->path('product', $a, 'es'));
});

test('seo-ia-connect respeta el tope diario: lo que no cabe se queda sin contestar', function (): void {
    $app = sicApp();
    $a = aifecProduct($app, ['name' => 'Uno', 'meta_title' => 'a']);
    $b = aifecProduct($app, ['name' => 'Dos', 'meta_title' => 'b']);
    sicAllow($app, ['producto.meta_title' => 'auto']);
    Config::set($app, 'daily_limit', 1);
    $results = Applier::apply($app, [sicChange(30, 'producto', $a, 'meta_title', 'a', 'A2'), sicChange(31, 'producto', $b, 'meta_title', 'b', 'B2')]);
    same([['id' => 30, 'estado' => 'aplicada', 'motivo' => 'automatico']], $results);
    same('b', sicColumn($app, $b, 'meta_title'));
});

test('seo-ia-connect pide los cambios, contesta y avisa de lo deshecho', function (): void {
    $app = sicApp();
    $p = aifecProduct($app, ['name' => 'Botella', 'meta_title' => 'Antes']);
    sicAllow($app, ['producto.meta_title' => 'auto']);
    $platform = sicPlatform($app, ['cambios' => ['cambios' => [sicChange(40, 'producto', $p, 'meta_title', 'Antes', 'Nuevo'), 'basura', ['id' => 0]]]]);
    Sync::pull($app);
    same([['id' => 40, 'estado' => 'aplicada', 'motivo' => 'automatico']], sicSent($app, 'resultado')[0]['resultados']);

    History::undo($app, (int) History::ofProposal($app, 40)['id']);
    $platform['cambios'] = ['cambios' => []];
    $platform['resultado'] = ['ok' => false];
    Sync::pull($app);
    same([40], History::pendingUndone($app), 'si no lo acepta, se repite');
    $platform['resultado'] = [];
    Sync::pull($app);
    $sent = sicSent($app, 'resultado');
    same([['id' => 40, 'estado' => 'deshecha', 'motivo' => 'deshecho_en_la_web']], $sent[count($sent) - 1]['resultados']);
    same([], History::pendingUndone($app));
});

test('seo-ia-connect declara bloqueado lo que la tienda no sabe escribir', function (): void {
    $app = sicApp();
    $permissions = Config::permissions($app);
    foreach (['producto.tags', 'producto.redirect', 'categoria.description', 'categoria.meta_title', 'marca.description', 'cms.content'] as $key) {
        same('blocked', $permissions[$key], $key);
    }
    same(null, Fields::read($app, 'marca', 'description', 1, 'es'));
    same(false, Fields::write($app, 'cms', 'content', Catalog::POST_OFFSET + 1, 'es', 0, 'x'));
});
