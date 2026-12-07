<?php
/**
 * AIFEC — la página pública «Baja de correos».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Mail;

use Aifec\Kernel\App;
use Aifec\Kernel\RateLimiter;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

/**
 * Con el enlace de un correo se ve la dirección tapada y un botón (abrir el enlace no da de baja: los antivirus del correo
 * abren enlaces). Sin enlace se escribe la dirección. «Un clic» es lo que usan Gmail y compañía con la cabecera
 * List-Unsubscribe-Post: no viene de la propia web, así que se autentica solo con el dato cifrado.
 */
final class UnsubscribeController
{
    /** Cuántas bajas escritas a mano se admiten por IP y hora. */
    private const TYPED_PER_HOUR = 5;

    private App $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function show(Request $request, array $params): Response
    {
        $token = $request->str('d');
        $email = OptOut::read($this->app, $token);
        if ($email === '') {
            return $this->page($token === '' ? 'form' : 'invalid');
        }
        if (OptOut::has($this->app, $email)) {
            return $this->page('done');
        }

        return $this->page('ask', ['token' => $token, 'masked' => self::mask($email)]);
    }

    /** @param array<string,string> $params */
    public function confirm(Request $request, array $params): Response
    {
        $token = $request->str('d');
        if ($token !== '') {
            $email = OptOut::read($this->app, $token);
            if ($email === '') {
                return $this->page('invalid');
            }
            OptOut::add($this->app, $email, 'link');

            return $this->page('done');
        }
        $email = OptOut::normalise($request->str('email'));
        if ($email === '') {
            return $this->page('form', ['messages' => [['bad', t('That email address is not valid')]]]);
        }
        $limiter = new RateLimiter($this->app->db(), $this->app->clock());
        if (!$limiter->hit('mail.optout:' . $request->ip, self::TYPED_PER_HOUR, 3600)) {
            return $this->page('form', ['messages' => [['bad', t('Too many attempts. Please try again later.')]]], 429);
        }
        OptOut::add($this->app, $email, 'form');

        return $this->page('done');
    }

    /** @param array<string,string> $params */
    public function oneClick(Request $request, array $params): Response
    {
        $email = OptOut::read($this->app, $request->str('d'));
        if ($email === '') {
            return Response::text('Invalid link', 400);
        }
        OptOut::add($this->app, $email, 'one-click');

        return Response::text('OK');
    }

    private static function mask(string $email): string
    {
        $at = (int) strrpos($email, '@');

        return mb_substr($email, 0, min(2, max(1, $at - 1))) . '***' . substr($email, $at);
    }

    /** @param array<string,mixed> $data */
    private function page(string $state, array $data = [], int $status = 200): Response
    {
        $title = t('Unsubscribe from emails');
        $page = ['title' => $title, 'type' => 'account', 'robots' => 'noindex, nofollow', 'body_class' => 'af-account'];
        $response = $this->app->render('mail::front/unsubscribe', $data + [
            'page' => $page, 'title' => $title, 'state' => $state, 'messages' => [], 'token' => '', 'masked' => '',
            'deleteUrl' => $this->app->has('customers') ? $this->app->url()->to('/borrar-mis-datos') : '',
        ]);
        $response->status = $status;
        $response->headers['Cache-Control'] = 'no-store, private';
        $response->headers['X-Robots-Tag'] = 'noindex, nofollow';

        return $response;
    }
}
