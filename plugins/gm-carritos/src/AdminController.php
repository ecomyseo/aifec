<?php
/**
 * AIFEC — GM abandoned carts: las pantallas del panel (resumen, carritos, envíos, reactivación, textos, registro, legal y
 * ayuda). Ver pide «gm-carritos.view»; cambiar o enviar, «gm-carritos.manage». Ninguna pantalla borra ni envía al abrirse.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Gm\Carritos;

use Aifec\Admin\Admin;
use Aifec\Kernel\App;
use Aifec\Kernel\Request;
use Aifec\Kernel\Response;

final class AdminController
{
    private const PER_PAGE = 50;

    private const BASE = '/admin/gm-carritos';

    /** @var App */
    private $app;

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    /** @param array<string,string> $params */
    public function dashboard(Request $request, array $params): Response
    {
        $this->view();
        $db = $this->app->db();
        $carts = ['total' => 0, 'active' => 0, 'recovered' => 0, 'closed' => 0];
        foreach ($db->select('SELECT status, COUNT(*) AS n FROM {gm_carritos_cart} GROUP BY status') as $row) {
            $carts[(string) $row['status']] = (int) $row['n'];
            $carts['total'] += (int) $row['n'];
        }
        $revenue = $db->select("SELECT currency, SUM(order_total) AS total FROM {gm_carritos_cart} WHERE status = 'recovered' GROUP BY currency ORDER BY currency");
        $mail = $db->row(
            "SELECT COUNT(*) AS sent, COUNT(opened_at) AS opened, COUNT(clicked_at) AS clicked, MAX(sent_at) AS last
             FROM {gm_carritos_sends} WHERE channel = 'email' AND status = 'sent'"
        );

        return $this->render('dashboard', t('Abandoned carts'), [
            'enabled' => Config::bool($this->app, 'enabled'),
            'test_mode' => Config::bool($this->app, 'test_mode'),
            'track' => Config::bool($this->app, 'track_opens'),
            // De fábrica la tienda retiene los correos: sin avisarlo, parecería que el plugin no hace nada.
            'mail_held' => $this->app->service('mailer')->mode() === 'hold',
            'carts' => $carts,
            'revenue' => $revenue,
            'sent' => (int) ($mail['sent'] ?? 0),
            'opened' => (int) ($mail['opened'] ?? 0),
            'clicked' => (int) ($mail['clicked'] ?? 0),
            'last' => (string) ($mail['last'] ?? ''),
            'whatsapp_sent' => (int) $db->value("SELECT COUNT(*) FROM {gm_carritos_sends} WHERE channel = 'whatsapp' AND status = 'sent'"),
            'whatsapp_ready' => Whatsapp::configured($this->app),
            'can' => $this->app->auth()->can('gm-carritos.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function carts(Request $request, array $params): Response
    {
        $this->view();
        $db = $this->app->db();
        $status = $this->pick($request->str('status'), ['active', 'recovered', 'closed', 'unsubscribed']);
        $sends = $this->pick($request->str('sends'), ['none', 'some', '8', '24', '48', '72']);
        $q = trim($request->str('q'));
        $where = [];
        $args = [];
        $unsubscribed = "r.email IN (SELECT u.value FROM {gm_carritos_unsub} u WHERE u.kind = 'email')";
        if ($status === 'unsubscribed') {
            $where[] = $unsubscribed;
        } elseif ($status !== '') {
            $where[] = 'r.status = ?';
            $args[] = $status;
        }
        if ($sends !== '') {
            $sub = 'SELECT 1 FROM {gm_carritos_sends} s WHERE s.ref_id = r.id AND s.sent_at IS NOT NULL';
            if ($sends !== 'none' && $sends !== 'some') {
                $sub .= ' AND s.step = ?';
                $args[] = (int) $sends;
            }
            $where[] = ($sends === 'none' ? 'NOT ' : '') . 'EXISTS (' . $sub . ')';
        }
        if ($q !== '') {
            if (ctype_digit($q)) {
                $where[] = '(r.id = ? OR r.cart_id = ?)';
                $args[] = (int) $q;
                $args[] = (int) $q;
            } else {
                $where[] = 'LOWER(r.email) LIKE ?';
                $args[] = '%' . strtolower($q) . '%';
            }
        }
        $sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $db->value('SELECT COUNT(*) FROM {gm_carritos_cart} r' . $sql, $args);
        $page = $this->page($request, $total);
        $rows = $db->select(
            'SELECT r.* FROM {gm_carritos_cart} r' . $sql . ' ORDER BY r.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $args
        );
        $badges = [];
        if ($rows !== []) {
            $ids = [];
            $in = $db->in(array_map('intval', array_column($rows, 'id')), $ids);
            foreach ($db->select('SELECT ref_id, step, channel FROM {gm_carritos_sends} WHERE sent_at IS NOT NULL AND ref_id IN (' . $in . ') ORDER BY step, channel', $ids) as $send) {
                $badges[(int) $send['ref_id']][] = $send;
            }
        }
        foreach ($rows as $i => $row) {
            $rows[$i]['permission'] = Permissions::status($this->app, $row);
            $rows[$i]['wa'] = Permissions::phone($this->app, (string) $row['phone']);
            $rows[$i]['badges'] = isset($badges[(int) $row['id']]) ? $badges[(int) $row['id']] : [];
        }
        $counts = ['' => 0, 'active' => 0, 'recovered' => 0, 'closed' => 0];
        foreach ($db->select('SELECT status, COUNT(*) AS n FROM {gm_carritos_cart} GROUP BY status') as $row) {
            $counts[(string) $row['status']] = (int) $row['n'];
            $counts[''] += (int) $row['n'];
        }
        $counts['unsubscribed'] = (int) $db->value('SELECT COUNT(*) FROM {gm_carritos_cart} r WHERE ' . $unsubscribed);

        return $this->render('carts', t('Carts'), [
            'rows' => $rows,
            'counts' => $counts,
            'filters' => ['status' => $status, 'sends' => $sends, 'q' => $q],
            'pager' => $this->pager('carritos', ['status' => $status, 'sends' => $sends, 'q' => $q], $page, $total),
            'can' => $this->app->auth()->can('gm-carritos.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function send(Request $request, array $params): Response
    {
        $this->manage();
        $id = $request->int('id', 0);
        $step = $request->int('step', 0);
        $result = Sequence::manual($this->app, $id, $step);
        Admin::audit($this->app, 'gm_carritos_send', 'gm_carritos_cart', (string) $id, $step . 'h ' . $result['status']);
        if ($result['ok']) {
            $text = $result['status'] === 'sent' ? t('Email sent.') : ($result['status'] === 'held' ? t('The email is held in the mail queue.') : t('The email is in the mail queue.'));
            if ($result['whatsapp'] !== '') {
                $text .= ' ' . Labels::whatsapp($result['whatsapp']);
            }
            Admin::flash($this->app, 'ok', $text);
        } else {
            Admin::flash($this->app, 'bad', Labels::reason($result['reason'] !== '' ? $result['reason'] : 'error'));
        }

        return $this->back($request, 'carritos');
    }

    /** Vuelve a leer del carrito de la tienda lo que hay ahora en él. @param array<string,string> $params */
    public function refresh(Request $request, array $params): Response
    {
        $this->manage();
        $row = Carts::find($this->app, $request->int('id', 0));
        if ($row === null) {
            Admin::flash($this->app, 'bad', Labels::reason('not_found'));
        } else {
            $row = Carts::refresh($this->app, $row);
            Admin::flash($this->app, 'ok', t('Updated: {items} items, total {total}.', [
                'items' => (int) $row['items'],
                'total' => $this->app->i18n()->money((int) $row['total'], (string) $row['currency']),
            ]));
        }

        return $this->back($request, 'carritos');
    }

    /** @param array<string,string> $params */
    public function clean(Request $request, array $params): Response
    {
        $this->manage();
        $count = Sequence::deleteEmpty($this->app);
        Admin::audit($this->app, 'gm_carritos_clean', 'gm_carritos_cart', '', (string) $count);
        Admin::flash($this->app, 'ok', t('Carts worth nothing deleted: {count}.', ['count' => $count]));

        return $this->back($request, 'carritos');
    }

    /** @param array<string,string> $params */
    public function import(Request $request, array $params): Response
    {
        $this->manage();
        if (!Config::bool($this->app, 'enabled')) {
            Admin::flash($this->app, 'warn', t('Switch the plugin on in its settings before importing.'));
        } else {
            $count = Sequence::import($this->app);
            Admin::audit($this->app, 'gm_carritos_import', 'gm_carritos_cart', '', (string) $count);
            Admin::flash($this->app, 'ok', t('Import finished: {count} carts from the last 24 hours. The stages whose time had passed will not be sent.', ['count' => $count]));
        }

        return $this->back($request, '');
    }

    /** @param array<string,string> $params */
    public function sends(Request $request, array $params): Response
    {
        $this->view();
        $db = $this->app->db();
        $show = $this->pick($request->str('show'), ['pending', 'sent', 'opened', 'clicked']);
        $step = $this->pick($request->str('step'), ['8', '24', '48', '72']);
        $where = [];
        $args = [];
        if ($show === 'pending') {
            $where[] = "s.status = 'pending'";
        } elseif ($show === 'sent') {
            $where[] = "s.status = 'sent'";
        } elseif ($show === 'opened') {
            $where[] = 's.opened_at IS NOT NULL';
        } elseif ($show === 'clicked') {
            $where[] = 's.clicked_at IS NOT NULL';
        }
        if ($step !== '') {
            $where[] = 's.step = ?';
            $args[] = (int) $step;
        }
        $sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $total = (int) $db->value('SELECT COUNT(*) FROM {gm_carritos_sends} s' . $sql, $args);
        $page = $this->page($request, $total);
        $rows = $db->select(
            'SELECT s.*, r.cart_id, r.email, r.phone FROM {gm_carritos_sends} s LEFT JOIN {gm_carritos_cart} r ON r.id = s.ref_id'
            . $sql . ' ORDER BY s.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
            $args
        );

        return $this->render('sends', t('Reminders sent'), [
            'rows' => $rows,
            'filters' => ['show' => $show, 'step' => $step],
            'track' => Config::bool($this->app, 'track_opens'),
            'pager' => $this->pager('envios', ['show' => $show, 'step' => $step], $page, $total),
        ]);
    }

    /** @param array<string,string> $params */
    public function winback(Request $request, array $params): Response
    {
        $this->view();
        $db = $this->app->db();
        $total = (int) $db->value('SELECT COUNT(*) FROM {gm_carritos_winback}');
        $page = $this->page($request, $total);
        $rows = $db->select('SELECT * FROM {gm_carritos_winback} ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));

        return $this->render('winback', t('Customer win-back'), [
            'enabled' => Winback::enabled($this->app),
            'days' => Winback::days($this->app),
            'pending' => (int) $db->value("SELECT COUNT(*) FROM {gm_carritos_winback} WHERE status = 'pending'"),
            'sent' => (int) $db->value("SELECT COUNT(*) FROM {gm_carritos_winback} WHERE status = 'sent'"),
            'rows' => $rows,
            'pager' => $this->pager('reactivacion', [], $page, $total),
        ]);
    }

    /** @param array<string,string> $params */
    public function templates(Request $request, array $params): Response
    {
        $this->view();
        $lang = $this->lang($request->str('lang'));
        $texts = [];
        $faqs = [];
        foreach (array_keys(Labels::stages()) as $step) {
            $texts[(string) $step] = Content::base($this->app, $lang, (string) $step === 'winback' ? 'winback' : (int) $step);
        }
        foreach (Config::STEPS as $step) {
            $faqs[(string) $step] = Content::faqs($this->app, $lang, $step);
        }
        $design = Config::str($this->app, 'design');
        $design = in_array($design, Config::DESIGNS, true) ? $design : 'auto';

        return $this->render('templates', t('Email texts and designs'), [
            'lang' => $lang,
            'languages' => $this->app->languages(),
            'texts' => $texts,
            'faqs' => $faqs,
            'faq_on' => Config::bool($this->app, 'faq'),
            'design' => $design,
            'preview' => Mails::preview($this->app, $lang, 8, [], $design),
            'email' => (string) ($this->app->auth()->admin()['email'] ?? ''),
            'can' => $this->app->auth()->can('gm-carritos.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function saveTemplates(Request $request, array $params): Response
    {
        $this->manage();
        $lang = $this->lang($request->str('lang'));
        $texts = $request->arr('texts');
        foreach (array_keys(Labels::stages()) as $step) {
            if (!isset($texts[$step]) || !is_array($texts[$step])) {
                continue;
            }
            $fields = [];
            foreach (GenericCopy::FIELDS as $field) {
                $fields[$field] = isset($texts[$step][$field]) && is_string($texts[$step][$field]) ? $texts[$step][$field] : '';
            }
            Content::save($this->app, $lang, (string) $step === 'winback' ? 'winback' : (int) $step, $fields);
        }
        $design = $request->str('design');
        if ($design === 'auto' || in_array($design, Config::DESIGNS, true)) {
            $this->app->settings()->set('gm_carritos.design', $design);
        }
        Admin::audit($this->app, 'gm_carritos_texts', 'gm_carritos', $lang, $design);
        Admin::flash($this->app, 'ok', t('Texts and design saved.'));

        return $this->toTemplates($lang);
    }

    /** @param array<string,string> $params */
    public function saveFaqs(Request $request, array $params): Response
    {
        $this->manage();
        $lang = $this->lang($request->str('lang'));
        $step = $request->int('step', 0);
        if (!in_array($step, Config::STEPS, true)) {
            return $this->toTemplates($lang);
        }
        $action = $request->str('action');
        $rows = [];
        foreach ($request->arr('faq') as $row) {
            if (is_array($row)) {
                $rows[] = [(string) ($row['q'] ?? ''), (string) ($row['a'] ?? '')];
            }
        }
        if ($action === 'copy24') {
            Content::saveFaqs($this->app, $lang, $step, Content::faqs($this->app, $lang, 24));
        } elseif ($action === 'all') {
            foreach (Config::STEPS as $each) {
                Content::saveFaqs($this->app, $lang, $each, $rows);
            }
        } else {
            Content::saveFaqs($this->app, $lang, $step, $rows);
        }
        Admin::audit($this->app, 'gm_carritos_faqs', 'gm_carritos', $lang, $step . ' ' . $action);
        Admin::flash($this->app, 'ok', t('Questions saved.'));

        return $this->toTemplates($lang);
    }

    /** La vista previa de lo que se está escribiendo: HTML del correo con los enlaces muertos. @param array<string,string> $params */
    public function preview(Request $request, array $params): Response
    {
        $this->view();
        $copy = [];
        foreach (GenericCopy::FIELDS as $field) {
            $copy[$field] = $request->str($field);
        }
        $response = Response::html(Mails::preview($this->app, $this->lang($request->str('lang')), $this->step($request->str('step')), $copy, $request->str('design')));
        $response->headers['Cache-Control'] = 'no-store, private';
        $response->headers['X-Robots-Tag'] = 'noindex, nofollow';

        return $response;
    }

    /** @param array<string,string> $params */
    public function test(Request $request, array $params): Response
    {
        $this->manage();
        $lang = $this->lang($request->str('lang'));
        $email = trim($request->str('email'));
        $status = Mails::sendTest($this->app, $email, $lang, $this->step($request->str('step')), $request->str('design'));
        if ($status === 'invalid_email') {
            Admin::flash($this->app, 'bad', t('The email is not valid.'));
        } elseif ($status === 'failed') {
            Admin::flash($this->app, 'bad', t('The test email could not be sent: see the mail queue.'));
        } else {
            Admin::flash($this->app, 'ok', $status === 'sent' ? t('Test email sent to {email}.', ['email' => $email]) : t('Test email for {email} left in the mail queue.', ['email' => $email]));
        }

        return $this->toTemplates($lang);
    }

    /** @param array<string,string> $params */
    public function whatsapp(Request $request, array $params): Response
    {
        $this->manage();
        $result = Whatsapp::test($this->app, $request->str('phone'), $this->app->defaultLang());
        if ($result['ok']) {
            Admin::flash($this->app, 'ok', t('Test WhatsApp sent. Reference: {ref}', ['ref' => $result['ref'] !== '' ? $result['ref'] : '—']));
        } else {
            Admin::flash($this->app, 'bad', Labels::reason($result['error']));
        }

        return $this->back($request, '');
    }

    /** @param array<string,string> $params */
    public function log(Request $request, array $params): Response
    {
        $this->view();
        $level = $this->pick($request->str('level'), ['error']);
        $sql = $level === '' ? '' : " WHERE level = 'error'";
        $total = (int) $this->app->db()->value('SELECT COUNT(*) FROM {gm_carritos_events}' . $sql);
        $page = $this->page($request, $total);
        $rows = $this->app->db()->select('SELECT * FROM {gm_carritos_events}' . $sql . ' ORDER BY id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));

        return $this->render('log', t('Activity log'), [
            'rows' => $rows,
            'level' => $level,
            'pager' => $this->pager('registro', ['level' => $level], $page, $total),
        ]);
    }

    /** @param array<string,string> $params */
    public function legal(Request $request, array $params): Response
    {
        $this->view();

        return $this->render('legal', t('Legal and permissions'), [
            'values' => [
                'newsletter' => Config::bool($this->app, 'newsletter'),
                'checkbox' => Config::bool($this->app, 'checkbox'),
                'legitimate' => Config::bool($this->app, 'legitimate'),
                'consent_text' => Config::str($this->app, 'consent_text'),
                'purpose_notice' => Config::str($this->app, 'purpose_notice'),
                'privacy_url' => Config::str($this->app, 'privacy_url'),
            ],
            'consent_default' => Content::consentWording($this->app),
            'purpose_default' => Content::purposeNotice($this->app),
            'clause' => $this->clause(),
            'can' => $this->app->auth()->can('gm-carritos.manage'),
        ]);
    }

    /** @param array<string,string> $params */
    public function saveLegal(Request $request, array $params): Response
    {
        $this->manage();
        $settings = $this->app->settings();
        $changes = [];
        foreach (['newsletter', 'checkbox', 'legitimate'] as $key) {
            $changes[$key] = $request->str($key) === '1';
            $settings->set('gm_carritos.' . $key, $changes[$key]);
        }
        $settings->set('gm_carritos.consent_text', Content::cut(trim($request->str('consent_text')), 300));
        $settings->set('gm_carritos.purpose_notice', Content::cut(trim($request->str('purpose_notice')), 500));
        $url = trim($request->str('privacy_url'));
        // Solo una dirección web o una ruta de la propia tienda.
        if ($url !== '' && preg_match('#^(https?://|/(?!/))#i', $url) !== 1) {
            Admin::flash($this->app, 'warn', t('The privacy page must start with http://, https:// or /. It has not been changed.'));
        } else {
            $settings->set('gm_carritos.privacy_url', Content::cut($url, 300));
        }
        Admin::audit($this->app, 'gm_carritos_legal', 'gm_carritos', '', (string) json_encode($changes));
        Admin::flash($this->app, 'ok', t('Legal settings saved.'));

        return Response::redirect($this->url('legal'));
    }

    /** @param array<string,string> $params */
    public function help(Request $request, array $params): Response
    {
        $this->view();
        $window = Config::window($this->app);

        return $this->render('help', t('How it works'), [
            'start' => $window[0],
            'end' => $window[1],
            'days' => Winback::days($this->app),
            'ai' => Content::aiReady($this->app),
        ]);
    }

    /** La cláusula que se copia a la política de privacidad. Cuenta lo que el plugin hace con la configuración de ahora. */
    private function clause(): string
    {
        $app = $this->app;
        $lang = $app->defaultLang();
        $email = $app->settings()->str('store.email', '');
        $vars = [
            'shop' => Config::shopName($app, $lang),
            'email' => $email !== '' ? $email : '[' . t('CONTACT EMAIL') . ']',
            'days' => max(90, Config::int($app, 'retention_days', 7, 730)),
        ];
        $parts = [t('Reminders of unfinished purchases')];
        $parts[] = t('Controller: {shop} - [TAX ID] - [POSTAL ADDRESS] - {email}.', $vars);
        $parts[] = t('Purpose: if you give your email address during a purchase and do not finish it, we may send you up to four automatic reminders (after 8, 24, 48 and 72 hours) so that you can resume it.', $vars);
        if (Config::bool($app, 'winback')) {
            $parts[] = t('If you are a customer and have accepted our news, we may also write to you some time after your last order.', $vars);
        }
        if (Config::bool($app, 'wa_enabled')) {
            $parts[] = t('If you give us your phone number and allow it, one of those reminders may also reach you by WhatsApp, through the messaging service mensajero.gmartos.es.', $vars);
        }
        $basis = [];
        if (Config::bool($app, 'checkbox')) {
            $basis[] = t('your consent when you tick the box during checkout (art. 6.1.a GDPR)', $vars);
        }
        if (Config::bool($app, 'newsletter')) {
            $basis[] = t('your consent to receive our news', $vars);
        }
        if (Config::bool($app, 'legitimate')) {
            $basis[] = t('our legitimate interest in recovering the sale (art. 6.1.f GDPR), which you can object to at any time', $vars);
        }
        $parts[] = t('Legal basis: {basis}.', ['basis' => $basis === [] ? '[' . t('LEGAL BASIS') . ']' : implode('; ', $basis)]);
        $parts[] = t('Data used: email address, name, phone number if you give it, contents and amount of the cart, and whether the link of a reminder is used.', $vars);
        if (Config::bool($app, 'track_opens')) {
            $parts[] = t('The reminders carry a small image that tells us whether they have been opened.', $vars);
        }
        if (Content::aiReady($app)) {
            $parts[] = t('An artificial intelligence service chosen by the shop writes the text of the reminder from the products in the cart: [NAME OF THE SERVICE].', $vars);
        }
        $parts[] = t('Storage: the data of the cart and of the reminders are deleted no later than {days} days after their last change. If you unsubscribe, we keep your address or number in an exclusion list so as not to write to you again.', $vars);
        $parts[] = t('Rights: you can access, rectify, erase, restrict, port and object to the processing of your data by writing to {email}, and you can complain to the data protection authority.', $vars);
        $parts[] = t('Unsubscribing: every reminder email carries a link to unsubscribe.', $vars);

        return implode("\n\n", $parts);
    }

    /** @param array<string,mixed> $data */
    private function render(string $view, string $title, array $data): Response
    {
        return Admin::page($this->app, 'gm-carritos::admin/' . $view, $data, [
            'title' => $title,
            'crumbs' => [],
        ]);
    }

    private function view(): void
    {
        $this->app->auth()->requireCap('gm-carritos.view');
    }

    private function manage(): void
    {
        $this->app->auth()->requireCap('gm-carritos.manage');
    }

    private function url(string $path): string
    {
        return $this->app->url()->plain(self::BASE . ($path !== '' ? '/' . $path : ''));
    }

    private function back(Request $request, string $path): Response
    {
        return Admin::back($this->app, $request, $this->url($path));
    }

    private function toTemplates(string $lang): Response
    {
        return Response::redirect($this->app->url()->plain(self::BASE . '/plantillas', ['lang' => $lang]));
    }

    private function lang(string $lang): string
    {
        return in_array($lang, $this->app->languages(), true) ? $lang : $this->app->defaultLang();
    }

    /** @return int|string */
    private function step(string $step)
    {
        if ($step === 'winback') {
            return 'winback';
        }

        return in_array((int) $step, Config::STEPS, true) ? (int) $step : 8;
    }

    /** @param string[] $allowed */
    private function pick(string $value, array $allowed): string
    {
        return in_array($value, $allowed, true) ? $value : '';
    }

    private function page(Request $request, int $total): int
    {
        return max(1, min($request->int('page', 1), max(1, (int) ceil($total / self::PER_PAGE))));
    }

    /**
     * @param array<string,string> $query
     *
     * @return array{total:int,page:int,pages:int,prev:string,next:string}
     */
    private function pager(string $path, array $query, int $page, int $total): array
    {
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $query = array_filter($query, static function (string $v): bool {
            return $v !== '';
        });
        $link = function (int $to) use ($path, $query): string {
            return $this->app->url()->plain(self::BASE . '/' . $path, $query + ['page' => $to]);
        };

        return [
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'prev' => $page > 1 ? $link($page - 1) : '',
            'next' => $page < $pages ? $link($page + 1) : '',
        ];
    }
}
