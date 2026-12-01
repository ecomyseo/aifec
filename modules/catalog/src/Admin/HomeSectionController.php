<?php
/**
 * AIFEC — «Modificar» una sección del catálogo en la portada: título por idioma, cuántos se ven, en qué orden y cuáles salen.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Catalog\Admin;

use Aifec\Admin\Admin;
use Aifec\Admin\Form;
use Aifec\Kernel\App;
use Aifec\Kernel\HttpError;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;
use Aifec\Modules\Catalog\Front\HomeSections;

final class HomeSectionController
{
    private App $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('appearance.edit');
        $section = $this->section($params);
        $config = HomeSections::config($this->app, $section);
        $pick = [];
        foreach ($config['pick'] as $id) {
            $pick[] = ['item' => (string) $id];
        }

        return $this->page($section, [
            'title' => $config['title'],
            'limit' => $config['limit'] > 0 ? $config['limit'] : '',
            'sort' => $config['sort'],
            'pick' => $pick,
        ], []);
    }

    /** @param array<string,string> $params */
    public function save(Request $request, array $params): Response
    {
        $this->app->auth()->requireCap('appearance.edit');
        $section = $this->section($params);
        $posted = $request->arr('f');
        $ids = [];
        foreach (isset($posted['pick']) && is_array($posted['pick']) ? $posted['pick'] : [] as $row) {
            $ids[] = is_array($row) && isset($row['item']) && is_scalar($row['item']) ? (int) $row['item'] : 0;
        }
        [$values, $errors] = $this->form($section, $ids)->validate($request);
        if ($errors !== []) {
            return $this->page($section, $values, $errors);
        }

        $titles = [];
        foreach (isset($values['title']) && is_array($values['title']) ? $values['title'] : [] as $lang => $title) {
            if (trim((string) $title) !== '') {
                $titles[(string) $lang] = mb_substr(trim((string) $title), 0, 80, 'UTF-8');
            }
        }
        $pick = [];
        foreach (isset($values['pick']) && is_array($values['pick']) ? $values['pick'] : [] as $row) {
            $id = isset($row['item']) ? (int) $row['item'] : 0;
            if ($id > 0 && !in_array($id, $pick, true)) {
                $pick[] = $id;
            }
        }
        $config = [
            'title' => $titles,
            'limit' => max(0, min(HomeSections::MAX, (int) (isset($values['limit']) ? $values['limit'] : 0))),
            'sort' => (string) (isset($values['sort']) ? $values['sort'] : ''),
            'pick' => array_slice($pick, 0, HomeSections::MAX),
        ];

        $all = $this->app->settings()->arr(HomeSections::SETTING);
        unset($all['catalog.' . $section]);
        if ($titles !== [] || $config['limit'] > 0 || $config['sort'] !== '' || $pick !== []) {
            $all['catalog.' . $section] = $config;
        }
        $this->app->settings()->set(HomeSections::SETTING, $all);
        $this->app->invalidate(['pages', 'home', 'catalog', 'settings']);
        Admin::audit($this->app, 'theme.home', 'home', 'catalog.' . $section, 'Home section changed');
        Admin::flash($this->app, 'ok', t('Saved'));

        return Response::redirect($this->app->url()->plain('/admin/themes/home'));
    }

    /** @param array<string,string> $params */
    private function section(array $params): string
    {
        $section = isset($params['section']) ? (string) $params['section'] : '';
        if (!in_array($section, HomeSections::SECTIONS, true)) {
            throw HttpError::notFound();
        }

        return $section;
    }

    /**
     * @param int[] $ids los elegidos que hay que nombrar en las listas
     */
    private function form(string $section, array $ids): Form
    {
        $categories = $section === 'categories';
        if ($categories) {
            $labels = [];
            $ids = array_values(array_filter($ids));
            foreach ($ids !== [] ? CategoryPicker::paths($this->app, $ids) : [] as $id => $path) {
                $labels[(string) $id] = (string) $path;
            }
        } else {
            $labels = ProductForm::productLabels($this->app, $ids);
        }
        $sorts = ['' => t('Usual order')];
        foreach (HomeSections::sorts($section) as $value => $label) {
            $sorts[$value] = t($label);
        }

        return new Form($this->app, ['fields' => [
            'title' => [
                'type' => 'text', 'label' => 'Title', 'i18n' => true, 'maxlength' => 80, 'placeholder' => HomeSections::title($section),
                'hint' => 'Leave it empty to use the standard title.',
            ],
            'limit' => [
                'type' => 'number', 'label' => 'How many are shown', 'min' => 0, 'max' => HomeSections::MAX,
                'hint' => $categories
                    ? 'Empty: 12 categories, or all the ones chosen by hand. A category without a photo (its own or from a product) is not shown.'
                    : 'Empty: 8 products, or all the ones chosen by hand.',
            ],
            'sort' => [
                'type' => 'select', 'label' => 'Sort by', 'options' => $sorts, 'translate' => false,
                'hint' => 'With the usual order, what you choose by hand is shown in the order of your list.',
            ],
            'pick' => [
                'type' => 'repeater',
                'label' => $categories ? 'Categories chosen by hand' : 'Products chosen by hand',
                'add' => $categories ? 'Add a category' : 'Add a product',
                'hint' => 'Leave the list empty to fill the section automatically. Drag the rows to order them.',
                'fields' => [
                    'item' => [
                        'type' => 'select', 'label' => $categories ? 'Category' : 'Product', 'options' => $labels, 'free' => true, 'translate' => false,
                        'empty' => $categories ? 'Search a category' : 'Search a product', 'rules' => 'int',
                        'attrs' => ['data-af-relation' => $this->app->url()->plain('/admin/r/' . ($categories ? 'categories' : 'products') . '/search.json')],
                    ],
                ],
            ],
        ]]);
    }

    /**
     * @param array<string,mixed>  $values
     * @param array<string,string> $errors
     */
    private function page(string $section, array $values, array $errors): Response
    {
        $ids = [];
        foreach (isset($values['pick']) && is_array($values['pick']) ? $values['pick'] : [] as $row) {
            $ids[] = isset($row['item']) ? (int) $row['item'] : 0;
        }
        $back = $this->app->url()->plain('/admin/themes/home');

        return Admin::page($this->app, 'catalog::admin/home_section', [
            'form' => $this->form($section, $ids)->render($values, $errors, [
                'action' => $this->app->url()->plain('/admin/catalog/home/' . $section),
                'cancel' => $back,
            ]),
        ], [
            'title' => HomeSections::title($section),
            'crumbs' => [[t('Home page'), $back]],
            'active' => '/admin/themes/home',
        ], $errors === [] ? 200 : 422);
    }
}
