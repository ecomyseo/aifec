<?php
/**
 * AIFEC — GM abandoned carts: lo que se abre desde el correo (volver al carrito, píxel de apertura y baja) y el permiso
 * que se marca en la caja.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Kernel\App;
use Aifec\Kernel\RateLimiter;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

final class FrontController
{
    private const PIXEL = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /**
     * El enlace del correo. Si el visitante ya tiene otro carrito con productos, se le pregunta antes de tocarlo.
     *
     * @param array<string,string> $params
     */
    public function restore(Request $request, array $params): Response
    {
        $token = (string) $request->input('t');
        $payload = Links::read($this->app, $token, 'r');
        if ($payload === null) {
            return $this->notice(t('Your cart'), t('This link is not valid or has expired.'));
        }
        $rowId = (int) ($payload['c'] ?? 0);
        $sendId = (int) ($payload['s'] ?? 0);
        if ($sendId > 0) {
            $this->app->db()->run(
                'UPDATE {gm_carritos_sends} SET clicked_at = ? WHERE id = ? AND ref_id = ? AND clicked_at IS NULL',
                [$this->app->clock()->sql(), $sendId, $rowId]
            );
        }
        if ($rowId === 0) {
            return $this->notice(t('Your cart'), t('This was a test email: there is no cart behind it.'));
        }
        $row = Carts::find($this->app, $rowId);
        if ($row === null) {
            return Response::redirect($this->app->url()->to('/'));
        }
        $core = Carts::coreCart($this->app, $row);
        if ($core !== null && $core['order_id'] !== null) {
            return $this->notice(t('Your cart'), t('This cart has already become an order. Thank you!'));
        }
        if ($core === null) {
            return $this->notice(t('Your cart'), t('This cart is no longer saved.'));
        }
        $cart = $this->app->service('cart');
        if ($cart->count() > 0) {
            $current = (int) ($cart->summary()['id'] ?? 0);
            if ($current === (int) $row['cart_id'] || $current === (int) ($row['restored_cart_id'] ?? 0)) {
                return $this->toCart();
            }
            if (!$request->isPost()) {
                return $this->page('gm-carritos::front/restore', t('Your cart'), ['token' => $token]);
            }
        }
        $added = $this->rebuild($row, $core);
        if ($added === 0) {
            return $this->notice(t('Your cart'), t('Those products are not available any more.'));
        }

        return $this->toCart();
    }

    /**
     * El píxel de apertura. Siempre devuelve la imagen; solo anota si el seguimiento está encendido.
     *
     * @param array<string,string> $params
     */
    public function opened(Request $request, array $params): Response
    {
        if (Config::bool($this->app, 'track_opens')) {
            $payload = Links::read($this->app, (string) $request->input('t'), 'o');
            if ($payload !== null) {
                $this->app->db()->run(
                    'UPDATE {gm_carritos_sends} SET opened_at = ? WHERE id = ? AND opened_at IS NULL',
                    [$this->app->clock()->sql(), (int) ($payload['s'] ?? 0)]
                );
            }
        }

        return new Response((string) base64_decode(self::PIXEL, true), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * La baja. Abrir el enlace no da de baja (los antivirus del correo abren enlaces): hay que pulsar el botón.
     *
     * @param array<string,string> $params
     */
    public function unsubscribe(Request $request, array $params): Response
    {
        $token = (string) $request->input('t');
        $pair = Links::readUnsubscribe($this->app, $token);
        if ($pair === null) {
            return $this->page('gm-carritos::front/unsubscribe', t('Unsubscribe'), ['state' => 'invalid', 'token' => '']);
        }
        if (!$request->isPost()) {
            return $this->page('gm-carritos::front/unsubscribe', t('Confirm unsubscription'), ['state' => 'ask', 'token' => $token]);
        }
        try {
            Permissions::unsubscribe($this->app, $pair[0], $pair[1], 'link');
        } catch (\Throwable $e) {
            Activity::error($this->app, 'unsubscribe', $e);

            return $this->page('gm-carritos::front/unsubscribe', t('Unsubscribe'), ['state' => 'error', 'token' => $token]);
        }
        Activity::log($this->app, 'unsubscribed');

        return $this->page('gm-carritos::front/unsubscribe', t('Unsubscription confirmed'), ['state' => 'done', 'token' => '']);
    }

    /**
     * La casilla de la caja: guarda lo que se ha marcado y, si es un sí, anota el carrito. El texto que se acepta lo pone
     * siempre el servidor.
     *
     * @param array<string,string> $params
     */
    public function consent(Request $request, array $params): Response
    {
        if (!Config::bool($this->app, 'enabled')) {
            return Response::json(['ok' => false], 404);
        }
        $limiter = new RateLimiter($this->app->db(), $this->app->clock());
        if (!$limiter->hit('gm_carritos.consent:' . $request->ip, 20, 600)) {
            return Response::json(['ok' => false], 429);
        }
        $channel = (string) $request->input('channel') === 'whatsapp' ? 'whatsapp' : 'email';
        if ($channel === 'email' && !Config::bool($this->app, 'checkbox')) {
            return Response::json(['ok' => false], 404);
        }
        if ($channel === 'whatsapp' && !(Whatsapp::enabled($this->app) && Config::bool($this->app, 'wa_consent'))) {
            return Response::json(['ok' => false], 404);
        }
        $cartId = (int) ($this->app->service('cart')->summary()['id'] ?? 0);
        $core = $cartId > 0 ? $this->app->db()->find('carts', ['id' => $cartId]) : null;
        if ($core === null || $core['order_id'] !== null) {
            return Response::json(['ok' => false], 409);
        }
        $granted = in_array((string) $request->input('granted'), ['1', 'true', 'on'], true);
        $contact = Carts::contact($this->app, $core);
        $email = Permissions::email((string) $request->input('email'));
        if ($email === '') {
            $email = $contact['email'];
        }
        $phone = trim((string) $request->input('phone'));
        if ($phone === '' || strlen($phone) > 40) {
            $phone = $contact['phone'];
        }
        $wording = $channel === 'whatsapp' ? Content::whatsappWording($this->app) : Content::consentWording($this->app);
        Permissions::consent($this->app, $email, $phone, $channel, $granted, $wording, $cartId, 'checkout');
        if ($granted && $email !== '') {
            $typed = $core;
            $typed['email'] = $email;
            $row = Carts::capture($this->app, $typed, 'checkout');
            if ($row !== null && $phone !== '') {
                $this->app->db()->update('gm_carritos_cart', ['phone' => Content::cut($phone, 40)], ['id' => (int) $row['id']]);
            }
        }

        return Response::json(['ok' => true]);
    }

    /**
     * Añade al carrito del visitante lo que había en el del correo, con los precios y las existencias de ahora.
     *
     * @param array<string,mixed> $row
     * @param array<string,mixed> $core
     */
    private function rebuild(array $row, array $core): int
    {
        $cart = $this->app->service('cart');
        $items = json_decode((string) ($core['items'] ?? ''), true);
        $added = 0;
        foreach (is_array($items) ? $items : [] as $item) {
            if (!is_array($item) || !isset($item['product_id'], $item['qty'])) {
                continue;
            }
            $result = $cart->add(
                (int) $item['product_id'],
                (int) ($item['variant_id'] ?? 0),
                (int) $item['qty'],
                isset($item['data']) && is_array($item['data']) ? $item['data'] : []
            );
            if (!empty($result['ok'])) {
                $added++;
            }
        }
        if ($added === 0) {
            return 0;
        }
        $current = (int) ($cart->summary()['id'] ?? 0);
        if ($current > 0 && $current !== (int) $row['cart_id']) {
            $other = $this->app->db()->value('SELECT id FROM {gm_carritos_cart} WHERE cart_id = ? AND id <> ?', [$current, (int) $row['id']]);
            if ($other === null) {
                $this->app->db()->update('gm_carritos_cart', ['restored_cart_id' => $current], ['id' => (int) $row['id']]);
            }
        }
        Activity::log($this->app, 'restored', 'Lines added: ' . $added, (int) $row['id']);

        return $added;
    }

    private function toCart(): Response
    {
        $response = Response::redirect($this->app->url()->route('cart'));
        $response->headers['Cache-Control'] = 'no-store, private';

        return $response;
    }

    private function notice(string $title, string $text): Response
    {
        return $this->page('gm-carritos::front/notice', $title, ['text' => $text]);
    }

    /** @param array<string,mixed> $data */
    private function page(string $view, string $title, array $data): Response
    {
        $page = ['title' => $title, 'type' => 'account', 'robots' => 'noindex, nofollow', 'body_class' => 'af-account'];
        $response = $this->app->render($view, $data + ['page' => $page, 'messages' => [], 'title' => $title]);
        $response->headers['Cache-Control'] = 'no-store, private';
        $response->headers['X-Robots-Tag'] = 'noindex, nofollow';

        return $response;
    }
}
