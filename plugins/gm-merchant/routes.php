<?php
/**
 * AIFEC — GM Google Merchant Center: las direcciones del panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

use Aifec\Kernel\App;
use Aifec\Kernel\Router;
use Gm\Merchant\AdminController;

return static function (Router $r, App $app): void {
    $r->group(['prefix' => '/admin/gm-merchant', 'middleware' => ['admin']], static function (Router $r): void {
        $r->get('', [AdminController::class, 'index'])->name('admin.gm_merchant');
        $r->post('', [AdminController::class, 'save']);
        $r->post('/asociar', [AdminController::class, 'associate']);
        $r->post('/feed', [AdminController::class, 'rebuild']);
    });
};
