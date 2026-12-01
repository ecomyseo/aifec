# PrestaShop sync: guía de usuario

## Antes de empezar

1. El catálogo tiene que estar importado con el importador de AIFEC (origen PrestaShop). El plugin reconoce lo importado y trabaja sobre ello.
2. En la tienda de origen hace falta un usuario de base de datos **que solo pueda leer** las tablas del catálogo.
3. El cron del sitio tiene que ejecutarse cada minuto.

## Puesta en marcha

1. Activa el plugin en **Ajustes → Plugins**.
2. Entra en **Ajustes → PrestaShop sync**, pestaña **Source shop**, y rellena el servidor, el puerto, la base de datos, el usuario, la contraseña, el prefijo, el número de tienda y la dirección de la tienda.
3. En la pestaña **What it does** enciende lo que quieras usar.

## Los interruptores

| Interruptor | Qué hace al encenderlo |
|---|---|
| Existencias | Las existencias y el estado de cada producto pasan a mandarlos la tienda de origen. Lo que cambies aquí a mano se sobrescribe. Cada noche se retiran los productos y se desactivan las combinaciones borrados allí. |
| Mantener al día los precios y los datos | Cada cinco minutos copia lo que haya cambiado allí: precios, ofertas, referencias, códigos de barras, peso y medidas, marca, categorías, fotos y combinaciones. Los nombres, las descripciones, los textos para buscadores y las direcciones se quedan como estén aquí. Un precio que cambies aquí a mano se sobrescribe cuando cambie ese producto allí. La primera pasada recorre el catálogo entero poco a poco. |
| Productos nuevos | Los productos y las combinaciones que aparezcan allí se crean aquí. |
| Orden de lo traído | «Inicio» deja de salir en el menú y las migas; las descripciones pierden los enlaces (el texto se queda). Lo que corrijas después en el panel no se vuelve a tocar. |
| Textos con IA | Reescribe nombre, resumen, descripción, textos para buscadores y texto de las fotos de cada producto, y la descripción y los textos para buscadores de cada categoría. Las direcciones no cambian. |
| Pedidos | Cada pedido que se pague a partir de ese momento se apunta en la tienda de origen y allí bajan las existencias. No se crean facturas ni correos allí. |

## La IA

La reescritura usa la IA configurada en la tienda (**Ajustes → IA**) y respeta sus límites diarios. Con un catálogo grande conviene subir esos límites o contar con que tardará varios días. La clave se escribe en el panel; no se envía por correo ni por chat.

Si la IA pierde un código o un modelo del nombre, mete una dirección web o nombra a la tienda de origen, el texto se descarta y se reintenta más tarde, hasta tres veces.

## Pedidos

1. Instala en la tienda de origen el módulo `ecom_aifecpedidos`.
2. Escribe la misma clave de pedidos (32 caracteres o más) en el módulo y en la pestaña **Orders** del plugin.
3. Enciende el interruptor de pedidos.

Los pedidos **se modifican aquí**, nunca en la tienda de origen. Un pedido anulado aquí, o devuelto entero, se anula también allí. La tienda de origen repone entonces las existencias aunque aquí no hayas marcado reponerlas: si la mercancía no ha vuelto, corrige las existencias allí. Una devolución parcial no se envía: hay que reflejarla allí a mano si hace falta.

En **Ventas → Orders sent to PrestaShop** se ve cada pedido con su estado: por enviar, apuntado, anulación por enviar, anulado o no entregado. Lo que no se pueda entregar en 24 horas queda como **no entregado** y hay que apuntarlo en la tienda de origen a mano.

## Si algo no llega

- Mira `php aifec prestashop:status`: dice qué está encendido, si el origen está configurado y cuántos textos y pedidos hay en cada estado.
- Mientras haya una migración abierta (en marcha o en pausa) el plugin espera.
- Un producto que falla tres veces al traerse descansa un día y se vuelve a intentar.
- Un producto que retires aquí a mano no vuelve a publicarse solo; solo cambia cuando cambia en la tienda de origen.
