# SEO IA Connect 1.0.0: documentación técnica

Plugin de AIFEC (`Plugins\SeoIaConnect`) para PHP 7.4 o superior, sin Composer. Requiere un núcleo AIFEC actualizado y los módulos `catalog`, `orders`, `jobs`, `ai` y `cms`.

## Contrato

- Host: `seotools.gmartos.es` (única salida, siempre por `$app->http()`, sin redirecciones, 30 s).
- Datos personales: `orders` (solo se leen para sumar totales).
- Tablas propias: `seo_ia_connect_queue`, `seo_ia_connect_history`, `seo_ia_connect_nonces`, `seo_ia_connect_skipped`.
- No escribe en tablas del comercio: los cambios pasan por los servicios de catálogo y contenidos.

## Ficheros

| Fichero | Función |
|---|---|
| `src/Config.php` | Ajustes, campos escribibles, permisos y topes |
| `src/Signer.php` | Firma HMAC |
| `src/Client.php` | Clave de conexión y llamadas firmadas |
| `src/Catalog.php` | Convierte el catálogo en elementos |
| `src/Sync.php` | Envío completo, cola, cambios y resultados |
| `src/Sales.php` | Totales de ventas |
| `src/Fields.php` | Lectura, validación y escritura de cada campo |
| `src/Applier.php` | Aplica las propuestas |
| `src/History.php` | Historial y deshacer |
| `src/Ping.php` | Aviso de la plataforma |
| `src/Tasks.php`, `jobs.php` | Tarea `seo_ia_connect.work`, cada 300 s |
| `src/AdminController.php`, `views/admin/` | Panel |
| `hooks.php` | Encola lo que cambia en la tienda |

## Clave y firma

- Clave: `SEOIA1.` + base64url de `{"u": URL, "s": sitio, "k": 64 hex}`. Se exige https y el host exacto del contrato. El secreto se guarda con `setSecret` y no se vuelve a mostrar.
- Firma: `HMAC-SHA256(secreto, MÉTODO\nRUTA\nTS\nNONCE\nsha256(cuerpo))`. Cabeceras `X-Seo-Site`, `X-Seo-Ts`, `X-Seo-Nonce`, `X-Seo-Sign`. Desfase máximo: 300 s.
- Una respuesta sin firma válida o con otro `request_nonce` se ignora. Los 401 y 429 solo se anotan.

## Pasada de trabajo

Candado de 90 s. En orden: envío completo si toca (primera vez, cada 7 días o al pedirlo), cola de cambios, `cambios` y `resultado`, y ventas. La lanzan la tarea programada, el botón «Enviar ahora» y el aviso de la plataforma.

- Catálogo: 25 elementos por tanda, 4 MB como máximo. El cursor solo avanza si la plataforma acepta la tanda. Un elemento demasiado grande se salta y se anota (`demasiado_grande`).
- Ventas: una vez al día, desde el día 1 del mes de hace doce meses, 250 por tanda. Pedidos con `paid_at`, `test = 0`, ni cancelados ni fallidos. La fecha es UTC.
- Las entradas del blog viajan como `cms` con el id más 1.000.000.000.

## Aplicación de cambios

Orden de comprobación:

1. Propuesta ya recibida: `ya_estaba` o `deshecha`.
2. `parada_total_activa`
3. `campo_no_permitido`
4. `permiso_<modo>`
5. Tope diario (sin resultado; volverá a llegar)
6. `datos_incompletos`
7. `no_existe`
8. `ya_estaba`
9. `el_valor_ha_cambiado` (estado `desfasada`)
10. `validacion_<causa>`
11. `error_al_guardar`
12. Aplicada: `automatico` o `aprobada`

Límites: metatítulo 191, metadescripción 320, nombre 191, texto alternativo 300, URL 180, HTML 200.000. Los campos de texto no admiten `<` ni `>`; el HTML no admite `script`, `iframe`, `object`, `embed`, `form`, `style`, `link`, `meta`, atributos `on*` ni `javascript:`.

Sin servicio de escritura en AIFEC (siempre bloqueados): `producto.tags`, `producto.redirect`, `categoria.meta_title`, `categoria.meta_description`, `categoria.description`, `categoria.redirect`, `marca.meta_title`, `marca.meta_description`, `marca.description`, `cms.content`.

## Aviso de la plataforma

`POST /seo-ia-connect/ping`, firmado y con el cuerpo vacío. Respuestas: 404 sin conexión, 403 firma mala o cuerpo no vacío, 409 nonce repetido, 429 antes de 30 s, 200 `ok` tras una pasada de 20 s como máximo. La URL solo se comunica si la tienda tiene un origen https de confianza.

## Panel y permisos

Rutas bajo `/admin/seo-ia-connect` (conexión, permisos e historial), con CSRF. Capacidades `seo-ia-connect.view` y `seo-ia-connect.manage`; de serie solo las tiene el rol `admin`.

Al desconectar se borran el secreto, los ajustes, la cola y los saltados.
