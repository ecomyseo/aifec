<?php
/**
 * AIFEC — SEO IA Connect: lo que se ha cambiado, con el valor anterior, para poder deshacerlo.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class History
{
    /** @param array<string,mixed> $row */
    public static function add(App $app, array $row): void
    {
        $app->db()->insert('seo_ia_connect_history', $row + ['created_at' => $app->clock()->sql(), 'undone' => 0, 'reported' => 1]);
    }

    public static function todayCount(App $app): int
    {
        return (int) $app->db()->value('SELECT COUNT(*) FROM {seo_ia_connect_history} WHERE created_at >= ?', [$app->clock()->sql(Config::midnight($app))]);
    }

    /** @return array<string,mixed>|null */
    public static function ofProposal(App $app, int $proposalId): ?array
    {
        return $app->db()->row('SELECT * FROM {seo_ia_connect_history} WHERE proposal_id = ? ORDER BY id DESC LIMIT 1', [$proposalId]);
    }

    /** @return int[] propuestas deshechas de las que la plataforma aún no sabe nada */
    public static function pendingUndone(App $app): array
    {
        return array_map('intval', $app->db()->column('SELECT proposal_id FROM {seo_ia_connect_history} WHERE undone = 1 AND reported = 0 ORDER BY id LIMIT 100'));
    }

    /** @param int[] $proposalIds */
    public static function markReported(App $app, array $proposalIds): void
    {
        foreach ($proposalIds as $id) {
            $app->db()->update('seo_ia_connect_history', ['reported' => 1], ['proposal_id' => $id, 'undone' => 1]);
        }
    }

    /** @return string '' = deshecho; si no, el motivo */
    public static function undo(App $app, int $historyId, bool $force = false): string
    {
        $row = $app->db()->row('SELECT * FROM {seo_ia_connect_history} WHERE id = ?', [$historyId]);
        if ($row === null) {
            return 'no_existe';
        }
        if ((int) $row['undone'] === 1) {
            return 'ya_deshecho';
        }
        $type = (string) $row['element_type'];
        $field = (string) $row['field'];
        $id = (int) $row['element_id'];
        $lang = (string) $row['lang'];
        $sub = (int) $row['sub_id'];
        $current = Fields::read($app, $type, $field, $id, $lang, $sub);
        if ($current === null) {
            return 'el_elemento_ya_no_existe';
        }
        if ($current !== (string) $row['new_value'] && !$force) {
            return 'cambiado_despues';
        }
        if (!Fields::write($app, $type, $field, $id, $lang, $sub, (string) $row['old_value'])) {
            return 'error_al_guardar';
        }
        $app->db()->update('seo_ia_connect_history', ['undone' => 1, 'reported' => 0], ['id' => $historyId]);

        return '';
    }
}
