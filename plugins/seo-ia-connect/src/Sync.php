<?php
/**
 * AIFEC — SEO IA Connect: la tienda tira. Envía el catálogo por tandas, la cola de lo cambiado, pide los cambios y contesta.
 * El cursor solo avanza cuando la plataforma acepta la tanda.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

namespace Plugins\SeoIaConnect;

use Aifec\Kernel\App;

final class Sync
{
    public const BATCH = 25;

    public const MAX_BYTES = 4194304;

    private const FULL_EVERY = 604800;

    private const LOCK = 90;

    private const QUEUE_BATCH = 60;

    /** Los datos de la tienda que acompañan a cada llamada. @return array<string,mixed> */
    public static function meta(App $app): array
    {
        $meta = [
            'plataforma' => 'aifec',
            'version_ps' => App::VERSION,
            'version_modulo' => Config::VERSION,
            'id_tienda' => 1,
            'idiomas' => array_values($app->languages()),
            'config' => Catalog::config($app),
            'permisos' => Config::permissions($app),
            'aplicacion' => self::application($app),
        ];
        $ping = self::pingUrl($app);
        if ($ping !== '') {
            $meta['url_ping'] = $ping;
        }

        return $meta;
    }

    /** '' si la tienda no tiene dirección https fijada. */
    public static function pingUrl(App $app): string
    {
        $origin = (string) $app->url()->trustedOrigin();
        if (strpos($origin, 'https://') !== 0) {
            return '';
        }

        return $app->url()->origin() . $app->url()->plain('/seo-ia-connect/ping');
    }

    /** @return array<string,mixed> */
    private static function application(App $app): array
    {
        $limit = Config::dailyLimit($app);
        $today = History::todayCount($app);

        return [
            'protocolo' => 1,
            'parada_total' => Config::stopped($app) ? 1 : 0,
            'limite_diario' => $limit,
            'aplicados_hoy' => $today,
            'reanudar_ts' => $limit > 0 && $today >= $limit ? Config::midnight($app, 1) : 0,
            'confirmaciones_pendientes' => count(History::pendingUndone($app)),
            'zona_horaria' => Config::timezone($app)->getName(),
        ];
    }

    /**
     * @param array<string,mixed> $data
     *
     * @return array{ok:bool,status:int,data:array<string,mixed>,error:string}
     */
    public static function call(App $app, string $action, array $data): array
    {
        $result = Client::call($app, $action, $action === 'resultado' ? $data : $data + self::meta($app));
        if ($result['ok']) {
            self::remember($app, $result['data']);
        }

        return $result;
    }

    /** «Probar conexión»: pregunta el estado del servicio. */
    public static function test(App $app): array
    {
        $result = self::call($app, 'estado', []);
        if ($result['ok']) {
            $state = [];
            foreach (['sitio', 'nombre', 'nivel', 'plan', 'lim_productos', 'sitemaps_error', 'panel', 'hora'] as $key) {
                if (isset($result['data'][$key]) && is_scalar($result['data'][$key])) {
                    $state[$key] = mb_substr((string) $result['data'][$key], 0, 255, 'UTF-8');
                }
            }
            Config::set($app, 'remote', $state + Config::arr($app, 'remote'));
        }

        return $result;
    }

    /** @param array<string,mixed> $data lo que puede venir en cualquier respuesta */
    private static function remember(App $app, array $data): void
    {
        if (!empty($data['releer'])) {
            // La plataforma sigue pidiéndolo hasta que empieza la lectura: no se reinicia una que ya está en marcha.
            if (empty(Config::arr($app, 'progress')['active'])) {
                self::startFull($app);
            }
        }
        $version = isset($data['modulo_ultima']) && is_string($data['modulo_ultima']) ? $data['modulo_ultima'] : '';
        if (preg_match('/^\d+(\.\d+){1,3}$/D', $version) === 1) {
            $download = isset($data['modulo_descarga']) && is_string($data['modulo_descarga']) ? $data['modulo_descarga'] : '';
            // Solo se enlaza lo que cuelga de la plataforma conectada.
            if (strpos($download, Config::str($app, 'url') . '/') !== 0) {
                $download = '';
            }
            $notice = ['version' => $version, 'download' => $download];
            if (Config::arr($app, 'notice') !== $notice) {
                Config::set($app, 'notice', $notice);
            }
        }
    }

    public static function startFull(App $app): void
    {
        $total = 0;
        foreach (Catalog::TYPES as $type) {
            $total += Catalog::count($app, $type);
        }
        $app->db()->run('DELETE FROM {seo_ia_connect_skipped}');
        Config::set($app, 'progress', ['active' => 1, 'idx' => 0, 'cursor' => 0, 'total' => $total, 'read' => 0, 'first' => 1, 'sent' => 0]);
    }

    /** Envía una tanda de la lectura completa. false = no se ha aceptado o no queda nada. */
    public static function sendBatch(App $app): bool
    {
        $progress = Config::arr($app, 'progress');
        if (empty($progress['active'])) {
            return false;
        }
        $idx = (int) $progress['idx'];
        $cursor = (int) $progress['cursor'];
        $ids = [];
        while ($idx < count(Catalog::TYPES)) {
            $ids = Catalog::ids($app, Catalog::TYPES[$idx], $cursor, self::BATCH);
            if ($ids !== []) {
                break;
            }
            ++$idx;
            $cursor = 0;
        }

        if ($idx >= count(Catalog::TYPES)) {
            $data = ['elementos' => [], 'leidos' => 0, 'fin' => 1, 'total' => (int) $progress['total']];
            if (!empty($progress['first'])) {
                $data['inicio'] = 1;
            }
            if (!self::call($app, 'sync', $data)['ok']) {
                return false;
            }
            $progress['active'] = 0;
            Config::set($app, 'progress', $progress);
            Config::set($app, 'last_full', $app->clock()->now());
            Config::set($app, 'last_sync', $app->clock()->now());
            Config::set($app, 'sent', (int) $progress['sent']);

            return false;
        }

        $type = Catalog::TYPES[$idx];
        [$elements, $skipped, $done] = self::build($app, array_map(static function (int $id) use ($type): array {
            return [$type, $id];
        }, $ids));
        $data = ['elementos' => $elements, 'leidos' => count($done), 'total' => (int) $progress['total']];
        if ($skipped !== []) {
            $data['saltados'] = $skipped;
        }
        if (!empty($progress['first'])) {
            $data['inicio'] = 1;
        }
        $result = self::call($app, 'sync', $data);
        if (!$result['ok']) {
            return false;
        }
        // «releer» puede haber llegado en esta misma respuesta: no se pisa la lectura nueva.
        $progress['idx'] = $idx;
        $progress['cursor'] = $done === [] ? $cursor : $ids[count($done) - 1];
        $progress['read'] = (int) $progress['read'] + count($done);
        $progress['sent'] = (int) $progress['sent'] + count($elements);
        $progress['first'] = 0;
        $progress['warning'] = isset($result['data']['aviso']) && is_string($result['data']['aviso']) ? $result['data']['aviso'] : '';
        Config::set($app, 'progress', $progress);
        Config::set($app, 'last_sync', $app->clock()->now());

        return true;
    }

    /**
     * Monta una tanda sin pasar de MAX_BYTES. Lo que no cabe ni solo se salta y se anota: nunca detiene la cola.
     *
     * @param array<int,array{0:string,1:int}> $wanted [tipo, id]
     *
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>,2:array<int,array{0:string,1:int,2:bool}>}
     *         elementos, saltados y lo despachado [tipo, id, ya no existe]
     */
    private static function build(App $app, array $wanted): array
    {
        $elements = [];
        $skipped = [];
        $done = [];
        $bytes = 0;
        foreach ($wanted as [$type, $id]) {
            $reason = '';
            $size = 0;
            $element = null;
            try {
                $element = Catalog::element($app, $type, $id);
                if ($element !== null) {
                    $json = json_encode($element, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if ($json === false) {
                        $reason = 'texto_no_valido';
                    } elseif (strlen($json) > self::MAX_BYTES) {
                        $reason = 'demasiado_grande';
                    } else {
                        $size = strlen($json);
                    }
                }
            } catch (\Throwable $e) {
                $app->log()->exception($e, 'seo-ia-connect element ' . $type . ':' . $id);
                $reason = 'error_al_leer';
            }
            if ($reason !== '') {
                $app->db()->upsert('seo_ia_connect_skipped', ['element_type' => $type, 'element_id' => $id, 'reason' => $reason, 'created_at' => $app->clock()->sql()], ['element_type', 'element_id']);
                $skipped[] = ['tipo' => $type, 'id' => $id, 'motivo' => $reason, 'fecha' => $app->clock()->sql()];
                $done[] = [$type, $id, false];
                continue;
            }
            if ($bytes + $size > self::MAX_BYTES) {
                break;
            }
            if ($element !== null) {
                $elements[] = $element;
                $bytes += $size;
            }
            $done[] = [$type, $id, $element === null];
        }

        return [$elements, $skipped, $done];
    }

    /** Apunta un elemento cambiado para enviarlo en la próxima pasada. */
    public static function queue(App $app, string $type, int $id): void
    {
        if ($id <= 0 || !Client::connected($app)) {
            return;
        }
        $app->db()->upsert('seo_ia_connect_queue', ['element_type' => $type, 'element_id' => $id, 'created_at' => $app->clock()->sql()], ['element_type', 'element_id']);
    }

    public static function sendQueue(App $app): void
    {
        $rows = $app->db()->select('SELECT * FROM {seo_ia_connect_queue} ORDER BY id LIMIT ' . self::QUEUE_BATCH);
        if ($rows === []) {
            return;
        }
        [$elements, $skipped, $done] = self::build($app, array_map(static function (array $row): array {
            return [(string) $row['element_type'], (int) $row['element_id']];
        }, $rows));
        $deleted = [];
        foreach ($done as [$type, $id, $gone]) {
            if ($gone) {
                $deleted[] = ['tipo' => $type, 'id' => $id];
            }
        }
        $data = ['elementos' => $elements, 'borrados' => $deleted, 'incremental' => 1, 'leidos' => count($done)];
        if ($skipped !== []) {
            $data['saltados'] = $skipped;
        }
        if (!self::call($app, 'sync', $data)['ok']) {
            return;
        }
        foreach (array_slice($rows, 0, count($done)) as $row) {
            // Si se ha vuelto a cambiar mientras se enviaba, tiene otra fecha y se queda.
            $app->db()->delete('seo_ia_connect_queue', ['id' => (int) $row['id'], 'created_at' => $row['created_at']]);
        }
        Config::set($app, 'last_sync', $app->clock()->now());
    }

    /** Pide los cambios, los aplica y contesta. */
    public static function pull(App $app): void
    {
        $response = self::call($app, 'cambios', []);
        if (!$response['ok']) {
            return;
        }
        $changes = isset($response['data']['cambios']) && is_array($response['data']['cambios']) ? $response['data']['cambios'] : [];
        $results = Applier::apply($app, $changes);
        $answered = array_column($results, 'id');
        $undone = History::pendingUndone($app);
        foreach ($undone as $id) {
            if (!in_array($id, $answered, true)) {
                $results[] = ['id' => $id, 'estado' => 'deshecha', 'motivo' => 'deshecho_en_la_web'];
            }
        }
        if ($results === []) {
            return;
        }
        if (self::call($app, 'resultado', ['resultados' => $results])['ok']) {
            History::markReported($app, $undone);
        }
    }

    /** Una pasada de trabajo de, como mucho, $seconds segundos. false = otra pasada está en marcha o no hay conexión. */
    public static function work(App $app, int $seconds = 20): bool
    {
        if (!Client::connected($app) || !self::lock($app)) {
            return false;
        }
        $deadline = microtime(true) + max(3, $seconds - 5);
        try {
            $progress = Config::arr($app, 'progress');
            $lastFull = Config::int($app, 'last_full');
            if (empty($progress['active']) && ($lastFull === 0 || $app->clock()->now() - $lastFull > self::FULL_EVERY)) {
                self::startFull($app);
            }
            while (self::sendBatch($app) && microtime(true) < $deadline) {
                continue;
            }
            self::sendQueue($app);
            $reading = !empty(Config::arr($app, 'progress')['active']);
            self::pull($app);
            if (!$reading && !empty(Config::arr($app, 'progress')['active'])) {
                self::sendBatch($app);
            }
            while (microtime(true) < $deadline && Sales::step($app)) {
                continue;
            }
        } finally {
            $app->db()->delete('seo_ia_connect_nonces', ['nonce' => 'lock']);
        }

        return true;
    }

    private static function lock(App $app): bool
    {
        $db = $app->db();
        $db->run("DELETE FROM {seo_ia_connect_nonces} WHERE nonce = 'lock' AND created_at < ?", [$app->clock()->sql($app->clock()->now() - self::LOCK)]);

        return $db->insertIgnore('seo_ia_connect_nonces', ['nonce' => 'lock', 'created_at' => $app->clock()->sql()]);
    }
}
