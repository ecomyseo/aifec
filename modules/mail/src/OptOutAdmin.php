<?php
/**
 * AIFEC — bajas apuntadas a mano en el panel.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Mail;

use Aifec\Kernel\App;

final class OptOutAdmin
{
    /**
     * La dirección se guarda siempre en minúsculas, que es como se busca.
     *
     * @param array<string,mixed>      $values
     * @param array<string,mixed>|null $current
     *
     * @return array<string,mixed>
     */
    public static function beforeSave(array $values, ?array $current, App $app): array
    {
        $values['email'] = strtolower(trim((string) ($values['email'] ?? '')));

        return $values;
    }

    /**
     * Los demás módulos se enteran como en cualquier baja; al dueño no se le avisa de lo que acaba de escribir.
     *
     * @param array<string,mixed>      $values
     * @param array<string,mixed>|null $current
     */
    public static function afterSave(int $id, array $values, ?array $current, App $app): void
    {
        $email = OptOut::normalise((string) ($values['email'] ?? ''));
        if ($email !== '') {
            $app->hooks()->fire('mail.optout', $email, 'panel');
        }
    }
}
