<?php
/**
 * AIFEC — GM abandoned carts: los enlaces de los correos, la casilla de la caja y las pantallas del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\Router;
use Gm\Carritos\AdminController;
use Gm\Carritos\FrontController;

return static function (Router $r, App $app): void {
    // Recuperar el carrito: el enlace del correo solo enseña la página; el carrito se toca al pulsar o con la sesión del dueño.
    $r->group(['prefix' => '/gm-carritos', 'middleware' => ['orders.cart']], static function (Router $r): void {
        $r->get('/volver', [FrontController::class, 'restore'])->name('gm.carts.restore');
    });
    $r->group(['prefix' => '/gm-carritos', 'middleware' => ['orders.cart', 'csrf']], static function (Router $r): void {
        $r->post('/volver', [FrontController::class, 'restore']);
    });

    $r->get('/gm-carritos/abierto', [FrontController::class, 'opened'])->name('gm.carts.opened');
    // La baja: abrir el enlace no da de baja a nadie; hace falta pulsar el botón.
    $r->get('/gm-carritos/baja', [FrontController::class, 'unsubscribe'])->name('gm.carts.unsubscribe');
    $r->group(['prefix' => '/gm-carritos', 'middleware' => ['csrf']], static function (Router $r): void {
        $r->post('/baja', [FrontController::class, 'unsubscribe']);
        $r->post('/permiso', [FrontController::class, 'consent'])->name('gm.carts.consent');
    });

    $r->group(['prefix' => '/admin/gm-carritos', 'middleware' => ['admin']], static function (Router $r): void {
        $r->get('', [AdminController::class, 'dashboard'])->name('admin.gm_carts');
        $r->get('/carritos', [AdminController::class, 'carts'])->name('admin.gm_carts.list');
        $r->post('/carritos/enviar', [AdminController::class, 'send']);
        $r->post('/carritos/actualizar', [AdminController::class, 'refresh']);
        $r->post('/carritos/limpiar', [AdminController::class, 'clean']);
        $r->post('/importar', [AdminController::class, 'import']);
        $r->get('/envios', [AdminController::class, 'sends'])->name('admin.gm_carts.sends');
        $r->get('/reactivacion', [AdminController::class, 'winback'])->name('admin.gm_carts.winback');
        $r->get('/plantillas', [AdminController::class, 'templates'])->name('admin.gm_carts.templates');
        $r->post('/plantillas', [AdminController::class, 'saveTemplates']);
        $r->post('/preguntas', [AdminController::class, 'saveFaqs']);
        $r->post('/vista', [AdminController::class, 'preview']);
        $r->post('/prueba', [AdminController::class, 'test']);
        $r->post('/whatsapp', [AdminController::class, 'whatsapp']);
        $r->get('/registro', [AdminController::class, 'log'])->name('admin.gm_carts.log');
        $r->get('/legal', [AdminController::class, 'legal'])->name('admin.gm_carts.legal');
        $r->post('/legal', [AdminController::class, 'saveLegal']);
        $r->get('/ayuda', [AdminController::class, 'help'])->name('admin.gm_carts.help');
    });
};
