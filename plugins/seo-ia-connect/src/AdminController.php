<?php
/**
 * AIFEC — SEO IA Connect: las pantallas del panel. Ver pide «seo-ia-connect.view»; cambiar algo, «seo-ia-connect.manage».
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Admin\Admin;
use Aifec\Kernel\App;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

final class AdminController
{
    private const BASE = '/admin/seo-ia-connect';

    private const PER_PAGE = 50;

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function dashboard(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('seo-ia-connect.view');
        $db = $this->app->db();

        return $this->render('dashboard', t('SEO IA Connect'), [
            'connected' => Client::connected($this->app),
            'can' => $this->app->auth()->can('seo-ia-connect.manage'),
            'site' => Config::int($this->app, 'site'),
            'remote' => Config::arr($this->app, 'remote'),
            'progress' => Config::arr($this->app, 'progress'),
            'lastSync' => Config::int($this->app, 'last_sync'),
            'sent' => Config::int($this->app, 'sent'),
            'error' => Config::arr($this->app, 'last_error'),
            'notice' => Config::arr($this->app, 'notice'),
            'queued' => (int) $db->value('SELECT COUNT(*) FROM {seo_ia_connect_queue}'),
            'skippedCount' => (int) $db->value('SELECT COUNT(*) FROM {seo_ia_connect_skipped}'),
            'skipped' => $db->select('SELECT * FROM {seo_ia_connect_skipped} ORDER BY id DESC LIMIT 20'),
            'stopped' => Config::stopped($this->app),
            'secure' => Sync::pingUrl($this->app) !== '',
        ]);
    }

    /** @param array<string,string> $params */
    public function connect(Request $request, array $params): Response
    {
        $this->manage();
        if (!Client::connect($this->app, $request->str('key'))) {
            return $this->back('', 'error', t('That key is not valid. Copy it again from your Sistema SEO IA panel.'));
        }
        Admin::audit($this->app, 'seo-ia-connect.connect', 'seo-ia-connect', '', 'Connected with Sistema SEO IA');
        $result = Sync::test($this->app);

        return $this->back('', $result['ok'] ? 'ok' : 'error', $result['ok'] ? t('The shop is connected.') : t('The key is saved, but the platform did not accept the test call.') . ' ' . self::reason($result['error']));
    }

    /** @param array<string,string> $params */
    public function test(Request $request, array $params): Response
    {
        $this->manage();
        $result = Sync::test($this->app);

        return $this->back('', $result['ok'] ? 'ok' : 'error', $result['ok'] ? t('The connection works.') : self::reason($result['error']));
    }

    /** @param array<string,string> $params */
    public function disconnect(Request $request, array $params): Response
    {
        $this->manage();
        Client::disconnect($this->app);
        Admin::audit($this->app, 'seo-ia-connect.disconnect', 'seo-ia-connect', '', 'Disconnected from Sistema SEO IA');

        return $this->back('', 'ok', t('The shop is disconnected and the key has been deleted.'));
    }

    /** @param array<string,string> $params */
    public function run(Request $request, array $params): Response
    {
        $this->manage();
        if (!Sync::work($this->app, 20)) {
            return $this->back('', 'error', t('Another send is already running. Try again in a minute.'));
        }
        $error = Config::arr($this->app, 'last_error');

        return $this->back('', $error === [] ? 'ok' : 'error', $error === [] ? t('Done. What is left will go with the next scheduled run.') : self::reason((string) $error['code']));
    }

    /** @param array<string,string> $params */
    public function reread(Request $request, array $params): Response
    {
        $this->manage();
        Sync::startFull($this->app);

        return $this->back('', 'ok', t('The whole catalogue will be sent again.'));
    }

    /** @param array<string,string> $params */
    public function permissions(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('seo-ia-connect.view');

        return $this->render('permissions', t('SEO change permissions'), [
            'permissions' => Config::permissions($this->app),
            'stopped' => Config::stopped($this->app),
            'limit' => Config::dailyLimit($this->app),
            'today' => History::todayCount($this->app),
            'can' => $this->app->auth()->can('seo-ia-connect.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function savePermissions(Request $request, array $params): Response
    {
        $this->manage();
        $stored = [];
        foreach (Config::FIELDS as $type => $fields) {
            foreach ($fields as $field => $writable) {
                $mode = $request->str('p_' . $type . '_' . $field);
                if ($writable && in_array($mode, Config::MODES, true)) {
                    $stored[$type . '.' . $field] = $mode;
                }
            }
        }
        Config::set($this->app, 'permissions', $stored);
        Config::set($this->app, 'stop', $request->str('stop') === '1' ? 1 : 0);
        Config::set($this->app, 'daily_limit', max(0, min(10000, (int) $request->str('daily_limit'))));
        Admin::audit($this->app, 'seo-ia-connect.permissions', 'seo-ia-connect', '', 'Changed what Sistema SEO IA may change', $stored);

        return $this->back('/permisos', 'ok', t('Saved.'));
    }

    /** @param array<string,string> $params */
    public function history(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('seo-ia-connect.view');
        $db = $this->app->db();
        $total = (int) $db->value('SELECT COUNT(*) FROM {seo_ia_connect_history}');
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, (int) $request->str('p')));

        return $this->render('history', t('SEO change history'), [
            'rows' => $db->select('SELECT * FROM {seo_ia_connect_history} ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)),
            'page' => $page,
            'pages' => $pages,
            'can' => $this->app->auth()->can('seo-ia-connect.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function undo(Request $request, array $params): Response
    {
        $this->manage();
        $id = (int) ($params['id'] ?? 0);
        $error = History::undo($this->app, $id, $request->str('force') === '1');
        if ($error === '') {
            Admin::audit($this->app, 'seo-ia-connect.undo', 'seo-ia-connect', (string) $id, 'Undid a SEO change');

            return $this->back('/historial', 'ok', t('The previous value is back.'));
        }
        $messages = [
            'ya_deshecho' => t('That change was already undone.'),
            'el_elemento_ya_no_existe' => t('That item no longer exists.'),
            'cambiado_despues' => t('The value was changed afterwards, so it has not been touched. Use “Undo anyway” to overwrite it.'),
            'error_al_guardar' => t('The previous value could not be saved.'),
        ];

        return $this->back('/historial', 'error', $messages[$error] ?? t('That change does not exist.'));
    }

    public static function reason(string $code): string
    {
        $messages = [
            'not_connected' => t('The shop is not connected.'),
            'no_response' => t('The platform did not answer.'),
            'invalid_signature' => t('The answer was not correctly signed and has been ignored.'),
            'plan' => t('The service is not active for this site.'),
        ];

        return $messages[$code] ?? t('The platform answered: {code}', ['code' => $code]);
    }

    private function manage(): void
    {
        $this->app->auth()->requireCap('seo-ia-connect.manage');
    }

    /** @param array<string,mixed> $data */
    private function render(string $view, string $title, array $data): Response
    {
        return Admin::page($this->app, 'seo-ia-connect::admin/' . $view, $data, ['title' => $title, 'crumbs' => [], 'active' => self::BASE]);
    }

    private function back(string $path, string $kind, string $message): Response
    {
        Admin::flash($this->app, $kind, $message);

        return Response::redirect($this->app->url()->plain(self::BASE . $path));
    }
}
