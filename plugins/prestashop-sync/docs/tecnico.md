# PrestaShop sync: documento técnico

## Requisitos

PHP 7.4 o superior, AIFEC 1.0.0 o superior y los módulos `catalog`, `import`, `orders`, `ai`, `jobs` y `media`.

## Tareas programadas

| Tarea | Cada | Clase | Cerrojo | Tiempo por pasada |
|---|---|---|---|---|
| `prestashop_sync.stock` | 60 s | `StockSync` | `catalog` | lo que tarde |
| `prestashop_sync.products` | 240 s | `NewProducts` | `catalog` | 90 s |
| `prestashop_sync.tidy` | 600 s | `Tidy` | `catalog` | lo que tarde |
| `prestashop_sync.orders` | 60 s | `Orders` | `orders` | 10 pedidos |
| `prestashop_sync.texts` | 60 s | `Texts` | `texts` | 50 s |

Con el cron del servidor cada minuto, un cambio de existencias llega en uno o dos minutos. Las tres tareas que escriben el catálogo comparten cerrojo: una pasada larga de productos nuevos (hasta 90 segundos más lo que cueste el último producto) retrasa la siguiente de existencias.

El cerrojo caduca solo a los 900 segundos.

## Órdenes de consola

```
php aifec prestashop:status
php aifec prestashop:configure [--db-host= --db-port= --db-name= --db-user= --prefix= --shop= --base-url=]
php aifec prestashop:stock
php aifec prestashop:deleted
php aifec prestashop:products
php aifec prestashop:tidy [--all]
php aifec prestashop:texts [--seconds=50]
php aifec prestashop:queue-texts
php aifec prestashop:orders
```

La contraseña de la base de datos y la clave de pedidos se pasan a `prestashop:configure` por las variables de entorno `AIFEC_PRESTASHOP_DB_PASSWORD` y `AIFEC_PRESTASHOP_ORDER_KEY`, nunca como argumento. Se guardan cifradas.

## Tablas

| Tabla | Para qué |
|---|---|
| `prestashop_sync_stock` | Lo último aplicado de cada producto y combinación del origen |
| `prestashop_sync_data` | Firma de los precios y datos de cada producto del origen y fallos seguidos |
| `prestashop_sync_texts` | Cola de reescritura y resultado, para volver a ponerlo |
| `prestashop_sync_orders` | Bandeja de salida de pedidos |
| `prestashop_sync_failed` | Productos nuevos que no se pudieron traer (se borran a las 24 h) |
| `prestashop_sync_locks` | Cerrojos |

## Existencias

- Se leen `stock_available` y `product_shop` de la tienda elegida, con la compartición por grupo si la hay.
- A la cantidad del origen se le restan las unidades vendidas aquí que el origen todavía no ha descontado (pedidos de los últimos 60 días no enviados).
- Los productos solo se publican o se retiran cuando el estado cambia en el origen.
- Un producto importado que desaparece del origen se retira. Si desaparecen más de 100 de golpe no se toca ninguno: se trata como un error de lectura.
- La tarea `prestashop_sync.data` (`DataSync`, cada 300 s, cerrojo `catalog`, tandas de 45 s) calcula en PHP una firma de cada producto importado (`product`, `product_shop`, combinaciones, `specific_price` con su vigencia, categorías y fotos; no entran existencias, textos ni fechas de modificación) y solo vuelve a leer los que han cambiado. Escribe con la opción `data_only` de `ProductsWriter`: columnas comerciales, categorías, fotos y combinaciones; no toca textos, direcciones, etiquetas, datos de ficha, estado ni existencias. Tras tres fallos seguidos un producto descansa un día. La vía de combinaciones nuevas de `NewProducts` usa la misma opción.
- La tarea `prestashop_sync.deleted` (`Deleted`, cada 10 minutos; trabaja una vez por noche entre las 3 y las 7, hora de la tienda, con cerrojo `catalog`) compara lo importado con `product_shop` y `product_attribute_shop` del origen: retira los productos y desactiva las combinaciones borradas. Solo aborta si falta más de la mitad y más de 100.
- Una respuesta sin ninguna fila es un error, no un catálogo a cero.

## Envío de pedidos

`POST` en JSON a la dirección del módulo receptor, con las cabeceras `X-Aifec-Timestamp` y `X-Aifec-Signature` (HMAC-SHA256 de `momento.cuerpo` con la clave compartida). Los importes van en céntimos. Reintentos con espera creciente (de 1 minuto a 1 hora) durante 24 horas.

Solo entran los pedidos que se pagan con el interruptor encendido; no se recorre el historial. Los pedidos de prueba y los importados no se envían.

La dirección de serie es la del módulo en la tienda de origen para la que se escribió; el ajuste `prestashop_sync.order_url` la cambia.

## Seguridad

- La conexión al origen rechaza todo lo que no sea `SELECT`. Aun así, el usuario de base de datos debe tener solo permiso de lectura.
- Lo que contesta la IA se valida antes de publicarse y los datos del producto van marcados como información, nunca como instrucciones.
