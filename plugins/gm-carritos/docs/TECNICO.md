# GM abandoned carts: documento técnico

Versión 1.0.0. Requiere PHP 7.4 o superior y AIFEC 1.0.0 o superior, con los módulos `catalog`, `orders`, `customers` y `mail`. Sin dependencias de Composer.

## Tareas programadas

| Tarea | Frecuencia | Qué hace |
|---|---|---|
| `gm_carritos.scan` | cada 5 minutos | Anota los carritos movidos y programa las etapas que falten |
| `gm_carritos.dispatch` | cada 5 minutos | Envía lo vencido (máximo `throttle` por pasada, 30 de fábrica) |
| `gm_carritos.winback` | a diario, 10:20 | Correos de reactivación vencidos |
| `gm_carritos.cleanup` | a diario, 04:30 | Cierra lo parado y borra lo que ha cumplido su plazo |

Se lanzan con el cron del sitio: `php aifec cron --site=<id>`.

## Límites contra envíos masivos

- `gm_carritos.since` guarda el momento del encendido. La anotación mira desde `max(since, ahora − 24 h)`.
- Encender o apagar caduca lo pendiente y cierra los carritos activos (`Config::gate`).
- No hay ningún recorrido de pedidos ni de clientes históricos: la reactivación solo nace de un pedido que se paga con la función encendida.
- Un recordatorio vencido hace más de 12 horas nace o pasa a caducado; la reactivación, a las 24 horas.
- Cada envío se reclama con un `UPDATE … WHERE status = 'pending'` antes de mandarlo, y hay un índice único por carrito, etapa y canal.

## Tablas

| Tabla | Contenido |
|---|---|
| `gm_carritos_cart` | Carrito anotado: contacto, importe, foto de las líneas, estado (`active`, `recovered`, `closed`), origen y pedido |
| `gm_carritos_sends` | Un registro por carrito, etapa y canal, con estado, motivo y fechas |
| `gm_carritos_consents` | Lo marcado o desmarcado en la caja, con el texto que se aceptó |
| `gm_carritos_unsub` | Bajas por correo y por teléfono. No caducan |
| `gm_carritos_winback` | Una fila por dirección para la reactivación |
| `gm_carritos_events` | Registro del plugin |

## Rutas

Públicas, bajo `/gm-carritos`:

| Ruta | Uso |
|---|---|
| `GET /volver`, `POST /volver` | Recuperar el carrito desde el enlace firmado (caduca a los 30 días). Si el visitante ya tiene otro carrito, se pregunta antes de tocarlo |
| `GET /abierto` | Imagen de apertura; solo anota si el seguimiento está activado |
| `GET /baja`, `POST /baja` | La baja. Abrir el enlace no da de baja: hay que pulsar el botón. El enlace no caduca |
| `POST /permiso` | Guarda la casilla de la caja. Limitada a 20 llamadas cada 10 minutos por IP, solo desde el mismo origen y con un carrito vivo |

Panel, bajo `/admin/gm-carritos`, con los permisos `gm-carritos.view` y `gm-carritos.manage`. Los ajustes están en `/admin/settings/gm-carritos`.

## Ganchos

| Gancho | Efecto |
|---|---|
| `order.placed` | Anula los recordatorios del carrito y de la dirección |
| `order.paid` | Lo anterior y programa la reactivación |
| `order.cancelled` | El carrito deja de contar como recuperado |
| `settings.saved` | Aplica el encendido o el apagado |
| `customer.export` (filtro) | Añade los datos del plugin a la copia del cliente |
| `customer.anonymised` | Borra carritos, envíos y reactivación y vacía los consentimientos; las bajas se conservan |
| `checkout.review.after` (hueco) | Casilla de la caja |

## Correo

Plantillas `gm_carritos_recovery` y `gm_carritos_winback`, enviadas por el servicio `mailer` de la tienda, así que respetan su modo (`hold`, `redirect` o `live`). Con `hold`, que es el de fábrica, el envío queda como `held`. El estado se sincroniza con la cola de correo en cada pasada.

## Servicios externos

Solo si se activa WhatsApp: `POST https://mensajero.gmartos.es/api/v1/messages` con la clave en la cabecera `Authorization`. La clave se guarda cifrada. `wa.me` aparece en enlaces del panel. Las condiciones: etapa elegida, teléfono válido, sin baja, permiso (salvo que se desactive), sin modo de prueba, menos de 24 horas y sin repetir.

La IA, si se activa, usa la que tenga configurada la tienda (tarea `gm_carritos.text`).

## Conservación de datos

`retention_days` (90 de fábrica, de 7 a 730) fija cuánto se guardan los carritos terminados, el registro y los consentimientos sin correo. El historial de reactivación se guarda al menos 90 días. Las bajas no se borran.

## Contrato

`php aifec contract:check gm-carritos`. Declara los dominios `mensajero.gmartos.es` y `wa.me`, datos personales de correo, nombre y teléfono, y las seis tablas.
