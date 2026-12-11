<?php
/**
 * AIFEC — SEO IA Connect: el aviso firmado de la plataforma y las pantallas del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\Router;
use Plugins\SeoIaConnect\AdminController;
use Plugins\SeoIaConnect\Ping;

return static function (Router $r, App $app): void {
    // Sin CSRF: no la llama un navegador; la autoriza la firma.
    $r->post('/seo-ia-connect/ping', [Ping::class, 'handle'])->name('seo_ia_connect.ping');

    $r->group(['prefix' => '/admin/seo-ia-connect', 'middleware' => ['admin']], static function (Router $r): void {
        $r->get('', [AdminController::class, 'dashboard'])->name('admin.seo_ia_connect');
        $r->post('/conectar', [AdminController::class, 'connect']);
        $r->post('/probar', [AdminController::class, 'test']);
        $r->post('/desconectar', [AdminController::class, 'disconnect']);
        $r->post('/enviar', [AdminController::class, 'run']);
        $r->post('/releer', [AdminController::class, 'reread']);
        $r->get('/permisos', [AdminController::class, 'permissions'])->name('admin.seo_ia_connect.permissions');
        $r->post('/permisos', [AdminController::class, 'savePermissions']);
        $r->get('/historial', [AdminController::class, 'history'])->name('admin.seo_ia_connect.history');
        $r->post('/historial/{id:\d+}/deshacer', [AdminController::class, 'undo']);
    });
};
