<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

/*
 * Preguntas de devoluciones y plazos que nombran un producto (03/12/2026): «puedo devolver unas zapatillas» contestaba con un
 * producto y «como devuelvo un pedido», con nada.
 */

require_once __DIR__ . '/helpers.php';

test('preguntas de la tienda: la pregunta entera manda; con productos delante, se buscan y se contesta aparte', function (): void {
    $answers = searchService(searchApp())->asker()->answers();
    $cases = [
        // La frase entera es la pregunta, aunque nombre un producto.
        'puedo devolver unas zapatillas' => ['', 'returns'],
        'como devuelvo un pedido' => ['', 'returns'],
        'cuanto tarda en llegar' => ['', 'shipping'],
        'cuánto tarda en llegar y puedo devolverlo si no me queda la talla 42' => ['', 'shipping|returns'],
        'política de devoluciones de zapatillas trail' => ['', 'returns'],
        'si compro hoy me llega antes del viernes y puedo cambiar la talla' => ['', 'shipping|returns'],
        'gastos de devolución de un pedido de running' => ['', 'returns'],
        'puedo devolver unas zapatillas trail si no me queda la talla' => ['', 'returns'],
        '¿cuál es el plazo de devolución de zapatillas running?' => ['', 'returns'],
        'quién paga los gastos de devolución de un pedido de calzado' => ['', 'returns'],
        'si compro hoy zapatillas, cuándo las recibo y puedo cambiar la talla' => ['', 'shipping|returns'],
        'hola, cuánto tarda en llegar' => ['', 'shipping'],
        // Productos primero: se buscan sin la pregunta.
        'zapatillas trail talla 42 que se puedan devolver fácilmente' => ['zapatillas trail talla 42', 'returns'],
        'zapatillas trail con buena política de cambios' => ['zapatillas trail', 'returns'],
        'zapatillas trail hombre talla 42 y qué pasa si no me quedan' => ['zapatillas trail hombre talla 42', 'returns'],
        'busco zapatillas running baratas talla 38 y cómo funcionan las devoluciones' => ['busco zapatillas running baratas talla 38', 'returns'],
        'zapatillas de trail por menos de 100 € y plazos de entrega y devolución' => ['zapatillas de trail por menos de 100 €', 'shipping|returns'],
    ];
    foreach ($cases as $phrase => $expected) {
        $found = $answers->question($phrase, 'es');
        same($expected, $found === null ? null : [$found['rest'], implode('|', $found['topics'])], $phrase);
    }
    foreach (['sillas con envío gratis', 'zapatillas trail talla 42', 'zapatillas para cuando llueve'] as $phrase) {
        same(null, $answers->question($phrase, 'es'), $phrase);
    }
});

test('ask(): la pregunta sobre un producto se contesta con la tienda; la que acompaña a una búsqueda, en policy', function (): void {
    $app = searchApp(['assistant.returns_text' => 'Tienes 30 días para devolver tu pedido.']);
    $id = aifecProduct($app, ['name' => 'Zapatillas trail Ladera', 'price' => 8900]);
    $search = searchService($app);
    $search->reindexNow();

    $r = $search->ask('puedo devolver unas zapatillas trail', ['ai' => false]);
    same('shop', $r['answer_kind'], (string) json_encode($r));
    same('Tienes 30 días para devolver tu pedido.', $r['answer']);

    $r = $search->ask('zapatillas trail y cómo funcionan las devoluciones', ['ai' => false]);
    same('exact', $r['answer_kind'], (string) json_encode($r));
    same([$id], array_map(static function (array $p): int {
        return (int) $p['id'];
    }, $r['products']));
    same('Tienes 30 días para devolver tu pedido.', $r['policy']['text']);
    same(null, $r['shop']);
    same('zapatillas trail y cómo funcionan las devoluciones', $r['query']);

    same(false, isset($search->ask('zapatillas trail', ['ai' => false])['policy']));
});

test('devoluciones: la respuesta lleva el plazo y quién paga el envío de vuelta, si la tienda lo ha escrito', function (): void {
    // El módulo de devoluciones no viene encendido de serie: se enciende como lo haría el panel.
    $app = searchApp(['returns.days' => 14, 'returns.return_shipping_payer' => 'La vuelta la paga el cliente, <b>salvo</b> producto defectuoso.',
        'modules.active' => ['returns', 'orders', 'search', 'catalog', 'media', 'customers', 'tax', 'shipping', 'coupons', 'mail', 'jobs']], ['orders', 'returns']);
    $r = searchService($app)->ask('como devuelvo un pedido', ['ai' => false]);
    same('shop', $r['answer_kind'], (string) json_encode($r));
    contains('14', $r['answer']);
    contains('La vuelta la paga el cliente, salvo producto defectuoso.', $r['answer']);
});
