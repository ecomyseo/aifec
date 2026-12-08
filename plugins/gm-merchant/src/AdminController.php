<?php
/**
 * AIFEC — GM Google Merchant Center: la pantalla del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Merchant;

use Aifec\Admin\Admin;
use Aifec\Kernel\App;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

final class AdminController
{
    private const PER_PAGE = 50;

    private const BASE = '/admin/gm-merchant';

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('gm-merchant.view');
        $mapping = Plugin::mapping($this->app);
        $rows = $mapping->rows();
        $search = $request->str('q');
        $show = $request->str('show');
        $show = in_array($show, ['unmapped', 'excluded', 'manual'], true) ? $show : '';

        $list = [];
        $totals = ['categories' => 0, 'mapped' => 0, 'unmapped' => 0, 'excluded' => 0];
        foreach (Categories::used($this->app, $mapping) as $id => $category) {
            $excluded = $mapping->excluded($id);
            $google = $mapping->google($id);
            ++$totals['categories'];
            ++$totals[$excluded ? 'excluded' : ($google > 0 ? 'mapped' : 'unmapped')];
            $row = $rows[$id] ?? ['google_id' => 0, 'excluded' => false, 'source' => ''];
            if ($search !== '' && mb_stripos($category['path'], $search, 0, 'UTF-8') === false) {
                continue;
            }
            if (($show === 'unmapped' && ($google > 0 || $excluded)) || ($show === 'excluded' && !$excluded) || ($show === 'manual' && $row['source'] !== 'manual')) {
                continue;
            }
            $list[] = $category + [
                'own' => $row['google_id'],
                'own_excluded' => $row['excluded'],
                'source' => $row['source'],
                'google' => $google,
                'excluded' => $excluded,
            ];
        }
        $pages = max(1, (int) ceil(count($list) / self::PER_PAGE));
        $page = max(1, min($request->int('page', 1), $pages));

        return Admin::page($this->app, 'gm-merchant::admin/categories', [
            'rows' => array_slice($list, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'totals' => $totals,
            'search' => $search,
            'show' => $show,
            'page' => $page,
            'pages' => $pages,
            'taxonomy' => Taxonomy::all(),
            'feed_url' => $this->app->url()->abs('/feeds/google.xml', [], ''),
            'feed_time' => Plugin::feedTime($this->app),
            'ai' => $this->app->has('ai') && $this->app->service('ai')->enabled(),
            'can' => $this->app->auth()->can('gm-merchant.manage'),
        ], ['title' => t('Google Merchant Center'), 'crumbs' => []]);
    }

    /** Guarda solo las filas que han cambiado: esas pasan a ser «a mano» y ya no las toca la asociación automática. @param array<string,string> $params */
    public function save(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('gm-merchant.manage');
        $mapping = Plugin::mapping($this->app);
        $rows = $mapping->rows();
        $google = $request->arr('google');
        $excluded = $request->arr('excluded');
        $changed = 0;
        $wrong = 0;
        foreach ($google as $category => $value) {
            $category = (int) $category;
            if ($category <= 0 || !is_string($value) || $mapping->chain($category) === []) {
                continue;
            }
            $value = trim($value);
            $id = preg_match('/^(\d+)/', $value, $m) === 1 ? (int) $m[1] : 0;
            if ($value !== '' && !Taxonomy::has($id)) {
                ++$wrong;
                continue;
            }
            $out = !empty($excluded[$category]);
            $before = $rows[$category] ?? ['google_id' => 0, 'excluded' => false];
            if ($before['google_id'] !== $id || $before['excluded'] !== $out) {
                $mapping->save($category, $id, $out, 'manual');
                ++$changed;
            }
        }
        if ($changed > 0) {
            Plugin::rebuild($this->app);
            Admin::audit($this->app, 'gm_merchant_save', 'category', '', (string) $changed);
        }
        Admin::flash($this->app, 'ok', t('Changes saved: {n}. The feed is rebuilt in a few minutes.', ['n' => $changed]));
        if ($wrong > 0) {
            Admin::flash($this->app, 'bad', t('{n} rows were not saved: that Google category does not exist.', ['n' => $wrong]));
        }

        return $this->back($request);
    }

    /** @param array<string,string> $params */
    public function associate(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('gm-merchant.manage');
        $this->app->service('jobs')->push('gm_merchant.map', ['again' => $request->int('again', 0) === 1], ['unique' => 'gm_merchant.map']);
        Admin::audit($this->app, 'gm_merchant_associate', 'category', '', (string) $request->int('again', 0));
        Admin::flash($this->app, 'ok', t('The categories are being linked. Come back in a few minutes.'));

        return $this->back($request);
    }

    /** @param array<string,string> $params */
    public function rebuild(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('gm-merchant.manage');
        Plugin::rebuild($this->app);
        Admin::flash($this->app, 'ok', t('The feed is rebuilt in a few minutes.'));

        return $this->back($request);
    }

    private function back(Request $request): Response
    {
        return Admin::back($this->app, $request, $this->app->url()->plain(self::BASE));
    }
}
