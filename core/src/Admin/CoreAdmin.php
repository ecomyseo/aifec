<?php
/**
 * AIFEC — reglas de las pantallas que trae el núcleo: equipo, papeles y registro de actividad.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Aifec\Admin;

use Aifec\Kernel\App;
use Aifec\Kernel\Clock;
use Aifec\Security\Passwords;

final class CoreAdmin
{
    private const CONFIRM_ATTEMPTS = 5;

    private const CONFIRM_WINDOW = 900;

    /**
     * @param array<string,mixed>      $values
     * @param array<string,mixed>|null $current
     *
     * @return array<string,mixed>|string
     */
    public static function userBeforeSave(array $values, ?array $current, App $app)
    {
        if ($current === null && (!isset($values['password']) || $values['password'] === '')) {
            return ['_errors' => ['password' => t('This field is required')]];
        }
        // Lo que da acceso: alta, contraseña, correo, papel o encendido de la cuenta. Nombre e idioma no piden confirmación.
        $access = $current === null || (isset($values['password']) && $values['password'] !== '')
            || strcasecmp((string) $values['email'], (string) $current['email']) !== 0
            || (string) $values['role'] !== (string) $current['role'] || empty($values['active']) !== empty($current['active']);
        if (isset($values['password']) && $values['password'] !== '') {
            $values['password'] = Passwords::hash((string) $values['password']);
        } else {
            unset($values['password']);
        }
        if ($current !== null) {
            $me = $app->auth()->adminId();
            $loses = empty($values['active']) || (string) $values['role'] !== (string) $current['role'];
            if ($loses && $me === (int) $current['id']) {
                return t('You cannot change your own role or lock yourself out. Ask another administrator.');
            }
            if ($loses && (string) $current['role'] === 'admin' && self::activeAdmins($app, (int) $current['id']) === 0) {
                return t('There must be at least one active administrator.');
            }
        }
        // Nadie toca una cuenta con más permisos que los suyos ni reparte los que no tiene.
        if ($current !== null && (int) $current['id'] !== $app->auth()->adminId() && !self::canManageRole($app, (string) $current['role'])) {
            return self::beyond();
        }
        if (!self::canManageRole($app, (string) $values['role'])) {
            return self::beyond();
        }
        if ($access) {
            $problem = self::confirmPassword($app);
            if ($problem !== null) {
                return $problem;
            }
        }

        return $values;
    }

    /** ¿Tiene quien ha entrado todos los permisos de este papel? */
    public static function canManageRole(App $app, string $code): bool
    {
        return self::holds($app, self::capsOf($app->db()->value('SELECT caps FROM {roles} WHERE code = ?', [$code])));
    }

    /**
     * Reautenticación: la contraseña de quien ha entrado, escrita en este mismo envío. Una sesión abierta no basta.
     *
     * @return string|null el motivo del rechazo, o null si es la buena
     */
    public static function confirmPassword(App $app): ?string
    {
        $given = (string) $app->request()->input('confirm_password', '');
        $me = $app->auth()->admin();
        if ($given === '' || $me === null) {
            return t('Write your password to confirm this change.');
        }
        $db = $app->db();
        $email = (string) $me['email'];
        $since = $app->clock()->sql($app->clock()->now() - self::CONFIRM_WINDOW);
        $failed = (int) $db->value("SELECT COUNT(*) FROM {login_attempts} WHERE guard = 'confirm' AND identifier = ? AND ok = 0 AND created_at >= ?", [$email, $since]);
        if ($failed >= self::CONFIRM_ATTEMPTS) {
            return t('Too many attempts. Wait fifteen minutes and try again.');
        }
        if (!Passwords::verify($given, (string) $db->value('SELECT password FROM {users} WHERE id = ?', [(int) $me['id']]))) {
            $db->insert('login_attempts', ['guard' => 'confirm', 'identifier' => substr($email, 0, 190), 'ip' => $app->request()->ip, 'ok' => 0, 'created_at' => $app->clock()->sql()]);

            return t('That is not your current password.');
        }
        $db->run("DELETE FROM {login_attempts} WHERE guard = 'confirm' AND identifier = ?", [$email]);

        return null;
    }

    /** La casilla de la contraseña que acompaña a las fichas de personas y papeles. */
    public static function confirmField(App $app): string
    {
        if (!$app->auth()->can('team.edit')) {
            return '';
        }

        return '<div class="af-card"><div class="af-card-head"><h2>' . e(t('Confirm with your password')) . '</h2></div><div class="af-card-body">'
            . '<p class="af-muted af-small" id="af-confirm-help">' . e(t('Needed to add people, change permissions or access, and turn off two-step verification.')) . '</p>'
            . '<label class="af-label" for="af-confirm-password">' . e(t('Your password')) . '</label>'
            . '<input type="password" name="confirm_password" id="af-confirm-password" class="af-input" autocomplete="current-password" aria-describedby="af-confirm-help">'
            . '</div></div>';
    }

    /**
     * @param array<string,mixed>|null $row
     */
    public static function roleSide(?array $row, App $app): string
    {
        return self::confirmField($app);
    }

    /**
     * Si cambia el correo de acceso, la contraseña, el papel o se le quita el acceso, sus sesiones abiertas dejan de valer.
     *
     * @param array<string,mixed>      $values
     * @param array<string,mixed>|null $current
     */
    public static function userAfterSave(int $id, array $values, ?array $current, App $app): void
    {
        if ($current === null || $id === $app->auth()->adminId()) {
            return;
        }
        if (isset($values['password']) || empty($values['active']) || (string) $values['role'] !== (string) $current['role']
            || strcasecmp((string) $values['email'], (string) $current['email']) !== 0) {
            $app->db()->delete('sessions', ['guard' => 'admin', 'user_id' => $id]);
        }
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function userBeforeDelete(array $row, App $app): ?string
    {
        if ((int) $row['id'] === $app->auth()->adminId()) {
            return t('You cannot delete your own account.');
        }
        if ((string) $row['role'] === 'admin' && self::activeAdmins($app, (int) $row['id']) === 0) {
            return t('There must be at least one active administrator.');
        }
        if (!self::canManageRole($app, (string) $row['role'])) {
            return self::beyond();
        }
        $app->db()->delete('sessions', ['guard' => 'admin', 'user_id' => (int) $row['id']]);

        return null;
    }

    /**
     * @param array<string,mixed>      $values
     * @param array<string,mixed>|null $current
     *
     * @return array<string,mixed>|string
     */
    public static function roleBeforeSave(array $values, ?array $current, App $app)
    {
        $caps = isset($values['caps']) && is_array($values['caps']) ? array_values(array_filter($values['caps'], 'is_string')) : [];
        if ($current !== null) {
            if (!empty($current['system'])) {
                $values['code'] = (string) $current['code'];
            } elseif ((string) $values['code'] !== (string) $current['code'] && (int) $app->db()->value('SELECT COUNT(*) FROM {users} WHERE role = ?', [(string) $current['code']]) > 0) {
                return t('This role is in use: its code cannot change.');
            }
            // Los permisos de módulos apagados no salen en la pantalla; no se pierden al guardar.
            $known = self::capabilityOptions($app);
            $before = json_decode((string) $current['caps'], true);
            foreach (is_array($before) ? $before : [] as $cap) {
                if (is_string($cap) && !isset($known[$cap]) && !in_array($cap, $caps, true)) {
                    $caps[] = $cap;
                }
            }
        }
        if ((string) $values['code'] === 'admin' && !in_array('*', $caps, true)) {
            $caps[] = '*';
        }
        foreach ($caps as $cap) {
            if (preg_match('/^(\*|[a-z0-9_-]+\.(\*|[a-z0-9_.-]+))$/', $cap) !== 1) {
                return t('This value is not valid');
            }
        }
        // Ni cambiar un papel que puede más que quien lo cambia, ni darle a uno lo que no se tiene.
        $before = $current !== null ? self::capsOf($current['caps']) : [];
        if (!self::holds($app, array_merge($before, $caps))) {
            return self::beyond();
        }
        if ($current === null || array_diff($before, $caps) !== [] || array_diff($caps, $before) !== []) {
            $problem = self::confirmPassword($app);
            if ($problem !== null) {
                return $problem;
            }
        }
        $values['caps'] = $caps;

        return $values;
    }

    /**
     * @param array<string,mixed> $row
     */
    public static function roleBeforeDelete(array $row, App $app): ?string
    {
        if (!empty($row['system'])) {
            return t('The built-in roles cannot be deleted.');
        }
        if (!self::holds($app, self::capsOf($row['caps']))) {
            return self::beyond();
        }
        if ((int) $app->db()->value('SELECT COUNT(*) FROM {users} WHERE role = ?', [(string) $row['code']]) > 0) {
            return t('There are people with this role. Give them another one first.');
        }

        return null;
    }

    /**
     * Casillas de permisos: «todo», y por cada área su comodín y los permisos que declaran los módulos.
     *
     * @return array<string,string>
     */
    public static function capabilityOptions(App $app): array
    {
        $options = ['*' => t('Everything, now and in the future')];
        $area = '';
        foreach (Admin::capabilities($app) as $cap => $label) {
            $prefix = (string) strstr($cap, '.', true);
            if ($prefix !== '' && $prefix !== $area) {
                $area = $prefix;
                $options[$area . '.*'] = t('{area}: everything', ['area' => $area]);
            }
            $options[$cap] = $area . ' · ' . t($label);
        }

        return $options;
    }

    /**
     * Ficha de una entrada del registro de actividad.
     *
     * @param array<string,mixed> $row
     */
    public static function auditShow(array $row, App $app): string
    {
        $when = Clock::parse((string) $row['created_at']);
        $html = '<div class="af-card"><div class="af-card-body"><dl class="af-kv">'
            . '<dt>' . e(t('When')) . '</dt><dd>' . e($app->i18n()->date($when, 'long', $app->site()->timezone())) . '</dd>'
            . '<dt>' . e(t('Who')) . '</dt><dd>' . e((string) $row['user_name']) . '</dd>'
            . '<dt>' . e(t('Action')) . '</dt><dd>' . e((string) $row['action']) . '</dd>'
            . '<dt>' . e(t('What')) . '</dt><dd>' . e(trim($row['entity'] . ' ' . $row['entity_id'])) . '</dd>'
            . '<dt>' . e(t('Summary')) . '</dt><dd>' . e((string) $row['summary']) . '</dd>'
            . '<dt>IP</dt><dd>' . e((string) $row['ip']) . '</dd></dl></div></div>';
        $changes = json_decode((string) $row['changes'], true);
        if (is_array($changes) && $changes !== []) {
            $html .= '<div class="af-card"><div class="af-card-head"><h2>' . e(t('Changes')) . '</h2></div><div class="af-table-wrap"><table class="af-table"><thead><tr><th>'
                . e(t('Field')) . '</th><th>' . e(t('Before')) . '</th><th>' . e(t('After')) . '</th></tr></thead><tbody>';
            foreach ($changes as $field => $pair) {
                $html .= '<tr><td class="af-mono">' . e((string) $field) . '</td><td>' . e(is_array($pair) && isset($pair[0]) ? (string) $pair[0] : '') . '</td><td>' . e(is_array($pair) && isset($pair[1]) ? (string) $pair[1] : '') . '</td></tr>';
            }
            $html .= '</tbody></table></div></div>';
        }

        return $html;
    }

    /**
     * @param mixed $json
     *
     * @return string[]
     */
    private static function capsOf($json): array
    {
        $caps = is_string($json) ? json_decode($json, true) : null;

        return is_array($caps) ? array_values(array_filter($caps, 'is_string')) : [];
    }

    /**
     * El «todo» solo lo reparte quien lo tiene; el comodín de un área, quien tiene el área entera.
     *
     * @param string[] $caps
     */
    private static function holds(App $app, array $caps): bool
    {
        foreach ($caps as $cap) {
            if ($cap === '*' ? !in_array('*', $app->auth()->caps(), true) : !$app->auth()->can($cap)) {
                return false;
            }
        }

        return true;
    }

    private static function beyond(): string
    {
        return t('You can only manage people and roles whose permissions you also have.');
    }

    /** Administradores activos, sin contar a uno. */
    private static function activeAdmins(App $app, int $exceptId): int
    {
        return (int) $app->db()->value("SELECT COUNT(*) FROM {users} WHERE role = 'admin' AND active = 1 AND id <> ?", [$exceptId]);
    }
}
