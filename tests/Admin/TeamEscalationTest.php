<?php
/**
 * AIFEC — gestionar el equipo no es hacerse administrador: nadie reparte lo que no tiene, nadie toca una cuenta que puede más,
 * y lo que da acceso pide la contraseña otra vez.
 *
 * Fallo que cubre: con «team.edit» bastaba para darse permisos, crear administradores, cambiarles la contraseña o quitarles la
 * verificación en dos pasos (auditoría del 1/12/2026).
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Security\Crypto;
use Aifec\Security\Totp;

const TE_PASSWORD = 'clave-larga-1234';

/** Una tienda con un administrador y alguien que lleva el equipo sin serlo. @return array{0:App,1:int,2:TestClient,3:int} */
function teShop(): array
{
    $app = testApp();
    $boss = aifecAdmin($app, 'admin', 'jefa@tienda.test', 'Jefa');
    $app->db()->insert('roles', ['code' => 'rrhh', 'name' => 'Personal', 'caps' => json_encode(['dashboard.view', 'team.view', 'team.edit', 'content.*', 'media.*', 'seo.*', 'reviews.view', 'ai.use']), 'system' => 0]);
    $web = adminClient($app, 'rrhh');
    $me = (int) $app->db()->value("SELECT id FROM {users} WHERE email = 'rrhh@tienda.test'");

    return [$app, $boss, $web, $me];
}

/** @param array<string,mixed> $fields */
function teSaveUser(TestClient $web, ?int $id, array $fields, ?string $password = TE_PASSWORD): Aifec\Kernel\Response
{
    $web->get('/admin/r/users/new');
    $data = ['_token' => aifecToken($web), 'f' => $fields + ['name' => 'Luz', 'email' => 'luz@tienda.test', 'role' => 'editor', 'locale' => 'es', 'password' => '', 'active' => '1']];
    if ($password !== null) {
        $data['confirm_password'] = $password;
    }

    return $web->post('/admin/r/users/' . ($id !== null ? $id . '/' : '') . 'save', $data);
}

/** @param string[] $caps */
function teSaveRole(TestClient $web, ?int $id, string $code, array $caps, ?string $password = TE_PASSWORD): Aifec\Kernel\Response
{
    $web->get('/admin/r/roles/new');
    $data = ['_token' => aifecToken($web), 'f' => ['name' => ucfirst($code), 'code' => $code, 'caps' => $caps]];
    if ($password !== null) {
        $data['confirm_password'] = $password;
    }

    return $web->post('/admin/r/roles/' . ($id !== null ? $id . '/' : '') . 'save', $data);
}

function teRoleId(App $app, string $code): int
{
    return (int) $app->db()->value('SELECT id FROM {roles} WHERE code = ?', [$code]);
}

test('quien lleva el equipo sin ser administrador no crea administradores ni se asciende', function (): void {
    [$app, , $web, $me] = teShop();
    $r = teSaveUser($web, null, ['role' => 'admin', 'password' => 'una-clave-buena']);
    same(422, $r->status);
    contains('cuyos permisos tengas tú también', $r->body);
    $r = teSaveUser($web, null, ['role' => 'manager', 'password' => 'una-clave-buena']);
    same(422, $r->status, 'ni un papel con permisos que no tiene');
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {users} WHERE email = 'luz@tienda.test'"));

    foreach ([['*'], ['orders.view'], ['team.view', 'team.edit', 'settings.edit'], ['team.*']] as $caps) {
        $r = teSaveRole($web, teRoleId($app, 'rrhh'), 'rrhh', $caps);
        same(422, $r->status, 'no se da ' . implode(',', $caps));
    }
    $r = teSaveRole($web, null, 'jefecillo', ['*']);
    same(422, $r->status, 'ni creando un papel');
    $caps = (array) json_decode((string) $app->db()->value("SELECT caps FROM {roles} WHERE code = 'rrhh'"), true);
    same(8, count($caps), 'sus permisos no han cambiado');
    check(!in_array('*', $caps, true) && !in_array('orders.view', $caps, true));
    same(0, teRoleId($app, 'jefecillo'));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {audit} WHERE entity IN ('users', 'roles') AND user_id = ?", [$me]), 'lo rechazado no se apunta como hecho');
});

test('tampoco toca a un administrador: ni contraseña, ni correo, ni borrado, ni su segundo paso, ni su papel', function (): void {
    [$app, $boss, $web] = teShop();
    $app->db()->update('users', ['totp_secret' => (new Crypto($app->site()->secret()))->encrypt(Totp::generateSecret())], ['id' => $boss]);
    $before = $app->db()->row('SELECT email, password, role, active, totp_secret FROM {users} WHERE id = ?', [$boss]);
    $fields = ['name' => 'Jefa', 'email' => 'jefa@tienda.test', 'role' => 'admin'];

    same(422, teSaveUser($web, $boss, ['password' => 'ahora-es-mia-1234'] + $fields)->status);
    same(422, teSaveUser($web, $boss, ['email' => 'otra@tienda.test'] + $fields)->status);
    same(422, teSaveUser($web, $boss, ['role' => 'editor'] + $fields)->status);
    same(422, teSaveUser($web, $boss, ['name' => 'Otro nombre'] + $fields)->status);
    $web->get('/admin/r/users/' . $boss);
    notContains('/two-step/remove', $web->last->body, 'ni se le ofrece');
    $token = aifecToken($web);
    $web->post('/admin/team/' . $boss . '/two-step/remove', ['_token' => $token, 'confirm_password' => TE_PASSWORD]);
    $web->post('/admin/r/users/' . $boss . '/delete', ['_token' => $token]);
    $web->post('/admin/r/users/bulk', ['_token' => $token, 'action' => 'delete', 'ids' => [$boss]]);
    same($before, $app->db()->row('SELECT email, password, role, active, totp_secret FROM {users} WHERE id = ?', [$boss]));

    same(422, teSaveRole($web, teRoleId($app, 'admin'), 'admin', ['dashboard.view'])->status, 'ni le recorta el papel');
    $web->get('/admin/r/roles/' . teRoleId($app, 'manager'));
    $web->post('/admin/r/roles/' . teRoleId($app, 'support') . '/delete', ['_token' => aifecToken($web)]);
    check(teRoleId($app, 'support') > 0);
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {audit} WHERE action = 'team.two_step_removed'"));
});

test('dentro de sus permisos sí gestiona, con su contraseña; al cambiar el papel se cierran las sesiones de la persona', function (): void {
    [$app, , $web, $me] = teShop();
    $r = teSaveUser($web, null, ['password' => 'una-clave-buena'], null);
    same(422, $r->status, 'sin la contraseña no');
    contains('Escribe tu contraseña para confirmar este cambio.', $r->body);
    contains('name="confirm_password"', $r->body);
    same(422, teSaveUser($web, null, ['password' => 'una-clave-buena'], 'no-es-esta')->status);
    same(302, teSaveUser($web, null, ['password' => 'una-clave-buena'])->status);
    $luz = (int) $app->db()->value("SELECT id FROM {users} WHERE email = 'luz@tienda.test'");
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM {audit} WHERE action = 'create' AND entity = 'users' AND user_id = ?", [$me]));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {login_attempts} WHERE guard = 'confirm'"), 'al acertar se olvidan los fallos');

    $her = new TestClient($app);
    aifecLogin($her, 'luz@tienda.test', 'una-clave-buena');
    same(200, $her->get('/admin')->status);
    same(302, teSaveUser($web, $luz, ['name' => 'Luz Gil'], null)->status, 'el nombre no pide contraseña');
    same(200, $her->get('/admin')->status);

    same(302, teSaveRole($web, null, 'lector', ['content.view'])->status);
    same(422, teSaveUser($web, $luz, ['role' => 'lector'], null)->status);
    same(302, teSaveUser($web, $luz, ['role' => 'lector'])->status);
    same(302, $her->get('/admin')->status, 'su sesión se cerró con el cambio de papel');
    same(302, teSaveRole($web, teRoleId($app, 'lector'), 'lector', ['content.view'], null)->status, 'guardar sin cambiar permisos no la pide');
    same(422, teSaveRole($web, teRoleId($app, 'lector'), 'lector', ['media.view'], null)->status);

    $app->db()->update('users', ['totp_secret' => (new Crypto($app->site()->secret()))->encrypt(Totp::generateSecret())], ['id' => $luz]);
    $web->get('/admin/r/users/' . $luz);
    contains('/two-step/remove', $web->last->body);
    $token = aifecToken($web);
    $web->post('/admin/team/' . $luz . '/two-step/remove', ['_token' => $token]);
    check((string) $app->db()->value('SELECT totp_secret FROM {users} WHERE id = ?', [$luz]) !== '', 'sin contraseña sigue puesto');
    $web->post('/admin/team/' . $luz . '/two-step/remove', ['_token' => $token, 'confirm_password' => TE_PASSWORD]);
    same(null, $app->db()->value('SELECT totp_secret FROM {users} WHERE id = ?', [$luz]));
});

test('una sesión abierta no sirve para probar contraseñas: cinco fallos y espera un cuarto de hora', function (): void {
    [$app, , $web] = teShop();
    $new = ['password' => 'una-clave-buena'];
    for ($i = 0; $i < 5; $i++) {
        same(422, teSaveUser($web, null, $new, 'mala-' . $i)->status);
    }
    $r = teSaveUser($web, null, $new);
    same(422, $r->status, 'ni con la buena');
    contains('Demasiados intentos', $r->body);
    $app->clock()->advance(901);
    same(302, teSaveUser($web, null, $new)->status);
});

test('el propio correo y contraseña por la pantalla del equipo piden la contraseña, y el listado no enseña secretos', function (): void {
    $app = testApp();
    $web = adminClient($app);
    $me = (int) $app->db()->value("SELECT id FROM {users} WHERE email = 'admin@tienda.test'");
    $mine = ['name' => 'Admin', 'email' => 'admin@tienda.test', 'role' => 'admin'];
    same(422, teSaveUser($web, $me, ['password' => 'otra-clave-larga'] + $mine, null)->status);
    same(422, teSaveUser($web, $me, ['email' => 'cambio@tienda.test'] + $mine, null)->status);
    same(302, teSaveUser($web, $me, $mine, null)->status);

    $app->db()->update('users', ['totp_secret' => 'secreto-cifrado-de-prueba'], ['id' => $me]);
    foreach (['/admin/r/users', '/admin/r/users/export.csv', '/admin/r/users/' . $me] as $path) {
        $body = $web->get($path)->body;
        notContains('secreto-cifrado-de-prueba', $body, $path);
        notContains('$2y$', $body, $path);
    }
});

test('al cambiar el correo de otra cuenta se cierran sus sesiones, sin expulsar al administrador', function (): void {
    $app = testApp();
    $boss = adminClient($app, 'admin');
    $editor = adminClient($app, 'editor');
    $id = (int) $app->db()->value("SELECT id FROM {users} WHERE email = 'editor@tienda.test'");
    same(200, $editor->get('/admin')->status);
    same(302, teSaveUser($boss, $id, ['name' => 'Luz', 'email' => 'editor@tienda.test'])->status);
    same(200, $editor->get('/admin')->status);
    same(302, teSaveUser($boss, $id, ['name' => 'Luz', 'email' => 'nuevo@tienda.test'])->status);
    same('nuevo@tienda.test', $app->db()->value('SELECT email FROM {users} WHERE id = ?', [$id]));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {sessions} WHERE guard = 'admin' AND user_id = ?", [$id]));
    same(302, $editor->get('/admin')->status);
    same(200, $boss->get('/admin')->status);
});
