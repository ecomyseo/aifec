<?php
/**
 * AIFEC — SEO IA Connect: los cambios que llegan de la plataforma. Solo se aplica lo que el dueño ha permitido, sobre el
 * valor que la plataforma conocía, y queda el anterior en el historial.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Applier
{
    /**
     * @param array<int,mixed> $changes
     *
     * @return array<int,array{id:int,estado:string,motivo:string}>
     */
    public static function apply(App $app, array $changes): array
    {
        $results = [];
        foreach (array_slice($changes, 0, 100) as $change) {
            if (!is_array($change) || (int) ($change['id'] ?? 0) <= 0) {
                continue;
            }
            $id = (int) $change['id'];
            try {
                $result = self::one($app, $change);
            } catch (\Throwable $e) {
                $app->log()->exception($e, 'seo-ia-connect apply');
                $result = ['rechazada', 'error_al_guardar'];
            }
            // null = hoy ya no caben más: no se contesta y la plataforma lo volverá a mandar.
            if ($result !== null) {
                $results[] = ['id' => $id, 'estado' => $result[0], 'motivo' => $result[1]];
            }
        }

        return $results;
    }

    /**
     * @param array<string,mixed> $change
     *
     * @return array{0:string,1:string}|null
     */
    private static function one(App $app, array $change): ?array
    {
        $proposal = (int) $change['id'];
        $done = History::ofProposal($app, $proposal);
        if ($done !== null) {
            // Ya se hizo y la respuesta no llegó: se repite, no se vuelve a escribir.
            return (int) $done['undone'] === 1 ? ['deshecha', 'deshecho_en_la_web'] : ['aplicada', 'ya_estaba'];
        }
        if (Config::stopped($app)) {
            return ['rechazada', 'parada_total_activa'];
        }
        $type = is_string($change['tipo'] ?? null) ? $change['tipo'] : '';
        $field = is_string($change['campo'] ?? null) ? $change['campo'] : '';
        if (!isset(Config::FIELDS[$type][$field])) {
            return ['rechazada', 'campo_no_permitido'];
        }
        $mode = Config::mode($app, $type, $field);
        if ($mode !== 'approve' && $mode !== 'auto') {
            return ['rechazada', 'permiso_' . $mode];
        }
        $limit = Config::dailyLimit($app);
        if ($limit > 0 && History::todayCount($app) >= $limit) {
            return null;
        }
        $elementId = (int) ($change['id_elemento'] ?? 0);
        $subId = (int) ($change['id_sub'] ?? 0);
        $lang = is_string($change['iso'] ?? null) && $change['iso'] !== '' ? strtolower($change['iso']) : $app->defaultLang();
        if ($elementId <= 0 || !is_string($change['valor'] ?? null) || !in_array($lang, $app->languages(), true) || ($field === 'legend' && $subId <= 0)) {
            return ['rechazada', 'datos_incompletos'];
        }
        $current = Fields::read($app, $type, $field, $elementId, $lang, $subId);
        if ($current === null) {
            return ['rechazada', 'no_existe'];
        }
        $value = Fields::normalize($field, $change['valor']);
        if ($current === $value) {
            return ['aplicada', 'ya_estaba'];
        }
        if (!hash_equals(sha1($current), is_string($change['hash_anterior'] ?? null) ? $change['hash_anterior'] : '')) {
            return ['desfasada', 'el_valor_ha_cambiado'];
        }
        $invalid = Fields::validate($field, $value);
        if ($invalid !== '') {
            return ['rechazada', 'validacion_' . $invalid];
        }
        if (!Fields::write($app, $type, $field, $elementId, $lang, $subId, $value)) {
            return ['rechazada', 'error_al_guardar'];
        }
        $applied = $mode === 'auto' ? 'automatico' : 'aprobada';
        History::add($app, [
            'element_type' => $type,
            'element_id' => $elementId,
            'field' => $field,
            'sub_id' => $subId,
            'lang' => $lang,
            'old_value' => $current,
            'new_value' => (string) Fields::read($app, $type, $field, $elementId, $lang, $subId),
            'proposal_id' => $proposal,
            'mode' => $applied,
        ]);

        return ['aplicada', $applied];
    }
}
