<?php
/**
 * AIFEC — AI-First E-Commerce.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Http;

/** La respuesta pasaba del tamaño que admitía la petición y se cortó la descarga. */
final class HttpTooLargeException extends HttpException
{
}
