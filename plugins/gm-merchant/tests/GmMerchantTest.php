<?php
/**
 * AIFEC — pruebas de GM Google Merchant Center: la lista de Google está entera, la IA asocia en dos pasos y lo puesto a
 * mano no se pisa, las subcategorías heredan, lo excluido no sale en el feed, el feed lleva categoría, talla, color, género
 * y edad, el panel pide permiso y guarda, y todo lo que se importa existe.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Ai\AiResult;
use Aifec\Ai\FakeProvider;
use Aifec\Kernel\App;
use Aifec\Modules\Semantic\Feeds;
use Gm\Merchant\AutoMap;
use Gm\Merchant\Plugin;
use Gm\Merchant\Taxonomy;

require_once dirname(__DIR__, 3) . '/modules/orders/tests/FrontKit.php';

/** @param array<string,mixed> $settings */
function gmMerchantShop(array $settings = [], array $extra = []): App
{
    $modules = array_merge(['plugins', 'catalog', 'semantic', 'media', 'jobs', 'gm-merchant'], $extra);
    $app = frontShop([
        'settings' => $settings + ['modules.active' => array_merge($modules, ['orders']), 'store.name' => 'Tienda de prueba'],
        'modules' => $modules,
    ]);
    $app->migrate(true);

    return $app;
}

/** Contesta a cada llamada con la siguiente lista. @param array<int,array<int,array<string,mixed>>> $answers */
function gmMerchantAi(App $app, array $answers): FakeProvider
{
    $fake = new FakeProvider();
    $script = [];
    foreach ($answers as $items) {
        $json = ['items' => $items];
        $script[] = new AiResult((string) json_encode($json), [], $json, 100, 50, 'stop', 'fake-model');
    }
    $fake->script(...$script);
    foreach (['economy', 'standard', 'advanced'] as $tier) {
        $app->bind('ai.provider.' . $tier, static function () use ($fake): FakeProvider {
            return $fake;
        });
    }

    return $fake;
}

/** @return array<string,mixed> */
function gmMerchantAiSettings(): array
{
    $settings = ['ai.enabled' => true, 'ai.daily_limit_cents' => 200];
    foreach (['economy', 'standard', 'advanced'] as $tier) {
        $settings += ['ai.' . $tier . '.price_in' => 100, 'ai.' . $tier . '.price_out' => 400];
    }

    return $settings;
}

/** @return array<string,array<string,string>> el feed de Google recién generado, por g:id */
function gmMerchantFeed(App $app): array
{
    Plugin::mapping($app)->forget();
    Feeds::generate($app->service('semantic'));
    $xml = simplexml_load_string((string) file_get_contents(Feeds::path($app, 'google')));
    $out = [];
    foreach ($xml->channel->item as $item) {
        $fields = [];
        foreach ($item->children('http://base.google.com/ns/1.0') as $name => $value) {
            $fields[$name] = (string) $value;
        }
        $out[$fields['id']] = $fields;
    }

    return $out;
}

test('la lista de Google está entera y cada rama tiene su subárbol', function (): void {
    gmMerchantShop();
    check(count(Taxonomy::all()) > 5500, 'faltan categorías');
    same('Ropa y accesorios', Taxonomy::path(166));
    check(isset(Taxonomy::branches()[166]));
    check(isset(Taxonomy::subtree(166)[187]), 'el calzado cuelga de ropa y accesorios');
    same('Ropa y accesorios', Taxonomy::top(187));
    same(187, Taxonomy::byName('Calzados'));
    same(0, Taxonomy::byName('Inicio'));
});

test('la IA asocia en dos pasos, no pisa lo puesto a mano y un número inventado se queda en la rama', function (): void {
    $app = gmMerchantShop(gmMerchantAiSettings(), ['ai']);
    $ropa = aifecCategory($app, 'Running');
    $zapas = aifecCategory($app, 'Zapatillas de running', $ropa);
    $servicios = aifecCategory($app, 'Servicios');
    frontProduct($app, ['name' => 'Zapatilla veloz', 'categories' => [$zapas]]);
    frontProduct($app, ['name' => 'Hora de soporte', 'categories' => [$servicios]]);

    $fake = gmMerchantAi($app, [
        [
            ['category' => $ropa, 'branch' => 166, 'excluded' => false],
            ['category' => $zapas, 'branch' => 166, 'excluded' => false],
            ['category' => $servicios, 'branch' => 0, 'excluded' => true],
        ],
        [['category' => $ropa, 'google' => 999999999], ['category' => $zapas, 'google' => 187]],
    ]);
    $result = AutoMap::run($app);
    same('', $result['error']);
    same(2, count($fake->requests));
    same(2, $result['mapped']);
    same(1, $result['excluded']);
    $mapping = Plugin::mapping($app);
    same(166, $mapping->google($ropa), 'número inventado: se queda la rama');
    same(187, $mapping->google($zapas));
    check($mapping->excluded($servicios));

    // Sin categorías nuevas no se vuelve a preguntar.
    $quiet = gmMerchantAi($app, []);
    AutoMap::run($app);
    same(0, count($quiet->requests));

    $mapping->save($zapas, 188, false, 'manual');
    gmMerchantAi($app, [[['category' => $ropa, 'branch' => 166, 'excluded' => false], ['category' => $servicios, 'branch' => 0, 'excluded' => true]], [['category' => $ropa, 'google' => 187]]]);
    AutoMap::run($app, true);
    same(188, Plugin::mapping($app)->google($zapas), 'lo puesto a mano no se pisa');
    same(187, Plugin::mapping($app)->google($ropa));
});

test('el feed lleva la categoría heredada, talla, color, género y edad, y lo excluido no sale', function (): void {
    $app = gmMerchantShop();
    $inicio = aifecCategory($app, 'Inicio');
    $ropa = aifecCategory($app, 'Ropa');
    $camisetas = aifecCategory($app, 'Camisetas', $ropa);
    $servicios = aifecCategory($app, 'Servicios');
    $camiseta = frontProduct($app, [
        'name' => 'Camiseta técnica junior', 'categories' => [$camisetas], 'images' => 1,
        'variants' => [['stock' => 3, 'values' => ['tallas' => '10', 'color' => 'Rojo']]],
    ]);
    $suelto = frontProduct($app, ['name' => 'Camiseta de portada', 'categories' => [$inicio, $camisetas], 'images' => 1]);
    $servicio = frontProduct($app, ['name' => 'Hora de soporte', 'categories' => [$servicios], 'images' => 1]);
    $mapping = Plugin::mapping($app);
    $mapping->save($ropa, 1604, false, 'manual');
    $mapping->save($servicios, 0, true, 'manual');

    $feed = gmMerchantFeed($app);
    $variant = (int) $app->db()->value('SELECT id FROM {variants} WHERE product_id = ?', [$camiseta]);
    $item = $feed[$camiseta . '-' . $variant] ?? [];
    same('1604', $item['google_product_category'] ?? null);
    same('10', $item['size'] ?? null);
    same('Rojo', $item['color'] ?? null);
    same('kids', $item['age_group'] ?? null);
    same('1604', $feed[(string) $suelto]['google_product_category'] ?? null, '«Inicio» no tiene: vale la otra categoría');
    same('adult', $feed[(string) $suelto]['age_group'] ?? null);
    check(!isset($feed[(string) $servicio]), 'el servicio no va en el feed');
});

test('el panel pide permiso, guarda a mano y rechaza una categoría que no existe', function (): void {
    $app = gmMerchantShop();
    $ropa = aifecCategory($app, 'Ropa');
    $otra = aifecCategory($app, 'Otra');
    frontProduct($app, ['categories' => [$ropa]]);
    frontProduct($app, ['categories' => [$otra]]);

    $nobody = new TestClient($app);
    check($nobody->get('/admin/gm-merchant')->status !== 200, 'sin sesión no se entra');

    $web = adminClient($app);
    $page = $web->get('/admin/gm-merchant');
    same(200, $page->status);
    contains('google[' . $ropa . ']', $page->body);
    contains('/feeds/google.xml', $page->body);

    $web->post('/admin/gm-merchant', ['_token' => aifecToken($web),'google' => [$ropa => '166 - Ropa y complementos', $otra => '999999999']]);
    $mapping = Plugin::mapping($app);
    $mapping->forget();
    same(166, $mapping->google($ropa));
    same('manual', $mapping->rows()[$ropa]['source']);
    check(!isset($mapping->rows()[$otra]), 'la que no existe no se guarda');
});

test('todo lo que importa el plugin existe', function (): void {
    gmMerchantShop();
    $root = dirname(__DIR__);
    $files = array_merge(glob($root . '/*.php') ?: [], glob($root . '/src/*.php') ?: [], glob($root . '/views/*/*.php') ?: []);
    foreach ($files as $file) {
        preg_match_all('/^use ([A-Za-z0-9_\\\\]+);/m', (string) file_get_contents($file), $m);
        foreach ($m[1] as $class) {
            check(class_exists($class) || interface_exists($class), basename($file) . ' importa ' . $class . ', que no existe');
        }
    }
});
