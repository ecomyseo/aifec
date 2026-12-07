<?php
/**
 * AIFEC — contenidos y datos personales: los mensajes de formulario de quien pide que se le olvide.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Modules\Cms;

use Aifec\Kernel\App;

final class FormPrivacy
{
    /** Borra los mensajes en los que algún campo es exactamente esa dirección de correo. */
    public static function forget(App $app, string $email): int
    {
        $email = strtolower(trim($email));
        if ($email === '' || strpos($email, '@') === false) {
            return 0;
        }
        $db = $app->db();
        // En el JSON guardado la arroba y las letras van tal cual; el filtro fino se hace campo a campo.
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $email) . '%';
        $deleted = 0;
        foreach ($db->select("SELECT id, data FROM {form_entries} WHERE LOWER(data) LIKE ? ESCAPE '!'", [$like]) as $row) {
            $data = json_decode((string) $row['data'], true);
            $found = false;
            if (is_array($data)) {
                array_walk_recursive($data, static function ($value) use ($email, &$found): void {
                    if (is_string($value) && strtolower(trim($value)) === $email) {
                        $found = true;
                    }
                });
            }
            if ($found) {
                $deleted += $db->delete('form_entries', ['id' => (int) $row['id']]);
            }
        }

        return $deleted;
    }
}
