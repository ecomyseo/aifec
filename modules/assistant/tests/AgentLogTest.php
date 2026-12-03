<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * El panel «Compras de agentes»: lo que se apunta de cada puerta (MCP, API, enlaces y buscador en texto), lo que NO se
 * guarda, las cifras y la pantalla.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Modules\Assistant\AgentLog;
use Aifec\Modules\Assistant\AgentReport;
use Aifec\Modules\Assistant\AssistantTasks;

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../../mcp/tests/helpers.php';
require_once __DIR__ . '/../../api/tests/helpers.php';

/** @return array<int,array<string,mixed>> */
function agentRows(App $app): array
{
    return $app->db()->select('SELECT * FROM {assistant_agent_calls} ORDER BY id');
}

/** Un apunte suelto, para las cifras. */
function agentRow(App $app, string $tool, bool $ok, string $flow, array $more = []): void
{
    $app->db()->insert(AgentLog::TABLE, $more + [
        'created_at' => $app->clock()->sql(), 'door' => 'mcp', 'tool' => $tool, 'ok' => $ok ? 1 : 0,
        'error' => $ok ? null : 'no', 'agent' => 'claude', 'keyed' => 0, 'flow' => $flow, 'order_number' => null,
    ]);
}

test('cada llamada del MCP deja su apunte: herramienta, programa, si salió bien y el recorrido de la sesión, sin dirección ni navegador', function (): void {
    $app = mcpApp();
    $ids = assistantShop($app);
    $session = mcpSession($app);
    $ua = ['user-agent' => 'Claude-User/1.0 (+https://anthropic.com)'];

    mcpTool($app, 'search_products', ['query' => 'silla roja'], $session, $ua);
    mcpTool($app, 'cart_add', ['product_id' => $ids['silla_roja']], $session, $ua);
    $review = mcpTool($app, 'checkout_review', ['email_confirmed' => true], $session, $ua);

    $rows = agentRows($app);
    same(['search_products', 'cart_add', 'checkout_review'], array_column($rows, 'tool'), json_encode($rows));
    same(['mcp', 'mcp', 'mcp'], array_column($rows, 'door'));
    same(['claude', 'claude', 'claude'], array_column($rows, 'agent'));
    same([1, 1, 0], array_map('intval', array_column($rows, 'ok')), 'una revisión sin datos no es una revisión: ' . json_encode($review));
    check((string) $rows[2]['error'] !== '', 'y dice por qué');
    check((string) $rows[0]['flow'] !== '' && $rows[0]['flow'] === $rows[2]['flow'], 'las tres son del mismo recorrido');
    notContains($session, (string) json_encode($rows), 'la sesión no se guarda');
    notContains('anthropic.com', (string) json_encode($rows), 'ni cómo se presenta el programa');
    notContains('127.0.0.1', (string) json_encode($rows), 'ni la dirección');
    notContains('silla', (string) json_encode($rows), 'ni lo que buscó');
});

test('la API apunta los aciertos y los fallos con su motivo; un navegador de persona rechazado y el buscador sin frase no cuentan', function (): void {
    $app = apiApp();
    $ids = assistantShop($app);

    same(200, apiCall($app, 'GET', '/api/v1/products/' . $ids['silla_roja'], null, ['user-agent' => 'curl/8.4'])->status);
    same(404, apiCall($app, 'GET', '/api/v1/products/999999', null, ['user-agent' => 'curl/8.4'])->status);
    $rows = agentRows($app);
    same(2, count($rows), json_encode($rows));
    same(['api', 'api'], array_column($rows, 'door'));
    same([1, 0], array_map('intval', array_column($rows, 'ok')));
    same('script', $rows[0]['agent']);
    check((string) $rows[1]['error'] !== '', 'el fallo lleva el motivo que dio la tienda');

    same(403, apiCall($app, 'POST', '/api/v1/carts', null, ['user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140.0 Safari/537.36'])->status);
    same(200, apiCall($app, 'GET', '/buscar.json', null, ['user-agent' => 'curl/8.4'])->status);
    same(2, count(agentRows($app)), 'ni el navegador rechazado ni el buscador sin frase');

    $request = \Aifec\Kernel\Request::create('GET', '/buscar.json', ['q' => 'silla'], [], ['user-agent' => 'ChatGPT-User/1.0']);
    $request->host = 'tienda.test';
    $request->secure = true;
    same(200, $app->handle($request)->status);
    $last = agentRows($app)[2];
    same(['search', 'search_products', 'chatgpt'], [$last['door'], $last['tool'], $last['agent']]);
});

test('comprando solo con enlaces, el recorrido llega del carrito al pedido, con los códigos falsos como fallo; pagado solo cuando el pedido lo está', function (): void {
    $app = linksApp();
    $ids = assistantShop($app);
    [, $guide] = linksOpen($app, 'https://tienda.test/api/v1/go');
    [, $start] = linksOpen($app, linksNext($guide, '/go/start'));
    [$status, $added] = linksOpen($app, str_replace('product_id=ID', 'product_id=' . $ids['silla_roja'], linksNext($start, '/go/add')));
    same(200, $status, json_encode($added));
    $customer = str_replace(rawurlencode('NAME, STREET AND NUMBER, POSTCODE CITY, PHONE, EMAIL'), rawurlencode(CHAT_DATA), str_replace(',', '%2C', linksNext($added, '/go/customer')));
    [, $saved] = linksOpen($app, $customer);
    [, $shipping] = linksOpen($app, linksNext($saved, '/go/shipping-options'));
    [, $shipped] = linksOpen($app, linksNext($shipping, '/go/shipping?'));
    [, $payments] = linksOpen($app, linksNext($shipped, '/go/payment-options'));
    [, $paid] = linksOpen($app, linksNext($payments, 'method=transfer'));
    [$status, $review] = linksOpen($app, linksNext($paid, '/go/review'));
    same(200, $status, json_encode($review));
    $code = linksCode($app);
    $place = linksNext($review, '/go/place');
    [$status] = linksOpen($app, str_replace('buyer_code=CODE', 'buyer_code=' . ($code === '000000' ? '000001' : '000000'), $place));
    same(403, $status);
    [$status, $order] = linksOpen($app, str_replace('buyer_code=CODE', 'buyer_code=' . $code, $place));
    same(200, $status, json_encode($order));

    $report = AgentReport::build($app, 30);
    same(['cart' => 1, 'review' => 1, 'code' => 1, 'order' => 1, 'paid' => 0], array_slice($report['funnel'], 1, null, true), json_encode(agentRows($app)));
    $tools = array_column($report['tools'], null, 'name');
    same([2, 1], [$tools['buyer_code']['calls'], $tools['buyer_code']['errors']], 'el código falso y el bueno');
    same([2, 1], [$tools['checkout_place']['calls'], $tools['checkout_place']['errors']]);
    same(['links'], array_column($report['doors'], 'name'), 'todo entró por enlaces: ' . json_encode($report['doors']));
    $rows = agentRows($app);
    same(count($rows) - 2, $report['calls'], 'la comprobación del código no cuenta como otra llamada');
    notContains($code, (string) json_encode($rows), 'el código no se guarda');
    notContains('ana@correo.test', (string) json_encode($rows), 'ni el correo');
    notContains((string) $start['data']['cart'], (string) json_encode($rows), 'ni la ficha del carrito');

    $app->db()->update('orders', ['payment_status' => 'paid'], ['number' => (string) $order['data']['number']]);
    same(1, AgentReport::build($app, 30)['funnel']['paid']);
});

test('las cifras: fallos por cada cien, la primera herramienta que falla en cada recorrido y el periodo pedido', function (): void {
    $app = assistantApp();
    $app->boot();
    agentRow($app, 'search_products', true, 'a');
    agentRow($app, 'cart_add', false, 'a');
    agentRow($app, 'checkout_review', false, 'a');
    agentRow($app, 'cart_add', true, 'b', ['agent' => 'chatgpt', 'keyed' => 1]);
    agentRow($app, 'checkout_review', false, 'b', ['agent' => 'chatgpt', 'keyed' => 1]);
    agentRow($app, 'cart_add', false, 'c', ['created_at' => $app->clock()->sql($app->clock()->now() - 40 * 86400)]);

    $report = AgentReport::build($app, 30);
    same([5, 3, 60.0], [$report['calls'], $report['errors'], $report['rate']]);
    $first = $report['first'];
    ksort($first);
    same(['cart_add' => 1, 'checkout_review' => 1], $first, 'en «a» falló antes el carrito; en «b», la revisión; «c» queda fuera del periodo');
    $agents = array_column($report['agents'], null, 'name');
    same(66.7, $agents['claude']['rate']);
    same(50.0, $agents['chatgpt']['rate']);
    same(6, AgentReport::build($app, 90)['calls'], 'a 90 días entra el viejo');
    same(30, AgentReport::build($app, 12345)['days'], 'un periodo inventado es el de 30');
    same(0.0, AgentReport::rate(0, 0));
});

test('el motivo de un fallo se guarda sin correos, direcciones, fichas ni números largos', function (): void {
    $text = AgentLog::mask('Wrong code 123456 for ana@cliente.test, see https://tienda.test/x?cart=1 token ' . str_repeat('ab', 24) . ' phone +44 7700 900123');
    foreach (['123456', 'ana@cliente.test', 'https://', str_repeat('ab', 24), '900123'] as $hidden) {
        notContains($hidden, $text);
    }
    contains('Wrong code', $text);
    same(190, mb_strlen(AgentLog::mask(str_repeat('a b ', 200)), 'UTF-8'));
});

test('la pantalla enseña el embudo y los fallos con permiso, 403 sin él; la limpieza diaria borra los apuntes de más de 90 días', function (): void {
    $app = assistantApp();
    $web = adminClient($app);
    contains('Ningún programa ha llamado a la tienda en este periodo', $web->get('/admin/assistant/agents')->body);
    contains('role="tab" href="/admin/assistant/agents"', $web->get('/admin/assistant')->body);

    agentRow($app, 'cart_add', false, 'a', ['error' => 'Out of stock']);
    agentRow($app, 'cart_add', true, 'b');
    agentRow($app, 'search_products', true, '', ['created_at' => $app->clock()->sql($app->clock()->now() - 91 * 86400)]);
    $page = $web->get('/admin/assistant/agents?days=7');
    same(200, $page->status);
    foreach (['Compras de agentes', 'Hasta dónde llegan las compras', 'data-step="cart">1<', '1 fallos en 2 llamadas: 50,0 por cada 100.', 'Out of stock', 'Primera herramienta que falla'] as $expected) {
        contains($expected, $page->body);
    }
    same(403, adminClient($app, 'editor')->get('/admin/assistant/agents')->status);

    same('1 program calls', AssistantTasks::purge($app));
    same(2, count(agentRows($app)));
});
