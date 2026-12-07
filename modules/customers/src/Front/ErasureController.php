<?php
/**
 * AIFEC — la página pública «Borrar mis datos».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Customers\Front;

use Aifec\Kernel\App;
use Aifec\Kernel\RateLimiter;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;
use Aifec\Modules\Customers\Rules;

/**
 * Para quien tiene cuenta y para quien compró como invitado. Se escribe el correo, llega un enlace de un solo uso y en él se
 * confirma: así nadie borra los datos de otra persona. La respuesta al pedirlo es siempre la misma, haya datos o no.
 */
final class ErasureController
{
    private const PER_IP_HOUR = 5;
    private const PER_EMAIL_DAY = 3;

    private App $app;
    private Account $account;

    public function __construct(App $app)
    {
        $this->app = $app;
        $this->account = new Account($app);
    }

    /** @param array<string,string> $params */
    public function ask(Request $request, array $params): Response
    {
        if (!$request->isPost()) {
            return $this->page('form');
        }
        $email = Rules::email($request->str('email'));
        if ($email === '') {
            return $this->page('form', ['messages' => [['bad', t('That email address is not valid')]]]);
        }
        $limiter = new RateLimiter($this->app->db(), $this->app->clock());
        if (!$limiter->hit('customers.erasure.ip:' . $request->ip, self::PER_IP_HOUR, 3600)) {
            return $this->page('form', ['messages' => [['bad', t('Too many attempts. Please try again later.')]]], 429);
        }
        if ($limiter->hit('customers.erasure:' . hash('sha256', $email), self::PER_EMAIL_DAY, 86400)) {
            $this->account->customers()->requestErasure($email);
        }

        return $this->page('sent');
    }

    /** @param array<string,string> $params */
    public function confirm(Request $request, array $params): Response
    {
        $key = isset($params['token']) ? (string) $params['token'] : '';
        $customers = $this->account->customers();
        if ($request->isPost()) {
            return $this->page($customers->eraseByToken($key) ? 'done' : 'invalid');
        }
        $email = $customers->erasureEmail($key);

        return $email === null ? $this->page('invalid') : $this->page('confirm', ['key' => $key, 'email' => $email]);
    }

    /** @param array<string,mixed> $data */
    private function page(string $state, array $data = [], int $status = 200): Response
    {
        return $this->account->render('erase', t('Delete my data'), $data + ['state' => $state, 'key' => '', 'email' => ''], $status);
    }
}
