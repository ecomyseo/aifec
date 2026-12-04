<?php
/**
 * AIFEC — APCu de mentira para las pruebas: el PHP con el que se prueban no trae la extensión. Solo las cuatro funciones que
 * usa ApcuStore. Está apagada salvo mientras una prueba define $GLOBALS['aifecApcuFake'].
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

if (!function_exists('apcu_enabled')) {
    /** Más estricta que la de verdad: usar APCu sin haber preguntado si está encendido es un fallo. */
    function aifecApcuMustBeOn(): void
    {
        if (!apcu_enabled()) {
            throw new \Error('Se ha llamado a APCu estando apagado');
        }
    }

    function apcu_enabled(): bool
    {
        return isset($GLOBALS['aifecApcuFake']);
    }

    /**
     * @param string $key
     * @param bool   $success
     *
     * @return mixed
     */
    function apcu_fetch($key, &$success = null)
    {
        aifecApcuMustBeOn();
        $success = isset($GLOBALS['aifecApcuFake'][$key]);

        return $success ? $GLOBALS['aifecApcuFake'][$key] : false;
    }

    /**
     * @param string $key
     * @param mixed  $value
     * @param int    $ttl
     */
    function apcu_store($key, $value, $ttl = 0): bool
    {
        aifecApcuMustBeOn();
        $GLOBALS['aifecApcuFake'][$key] = $value;

        return true;
    }

    /**
     * @param string $key
     */
    function apcu_delete($key): bool
    {
        aifecApcuMustBeOn();
        unset($GLOBALS['aifecApcuFake'][$key]);

        return true;
    }
}
