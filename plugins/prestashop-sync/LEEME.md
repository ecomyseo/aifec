# PrestaShop sync (`prestashop-sync`)

Plugin de AIFEC que mantiene al día un catálogo traído de una tienda PrestaShop. Viene **desactivado**, y cada función tiene su propio interruptor, apagado de serie.

## Qué hace

- **Existencias**: cada uno o dos minutos copia las existencias y el estado activo o inactivo de cada producto y combinación.
- **Borrados**: cada noche (entre las 3 y las 7) retira los productos y desactiva las combinaciones que ya no existen en la tienda de origen. Nada se borra aquí. Va con el interruptor de existencias; a mano, `php aifec prestashop:deleted`.
- **Precios y datos**: cada cinco minutos copia lo que haya cambiado de los productos que ya están: precios, ofertas, coste, referencias, códigos de barras, peso y medidas, marca, impuesto, categorías, fotos y combinaciones. Los nombres, las descripciones, los textos para buscadores y las direcciones se quedan como están aquí. Tiene su interruptor; a mano, `php aifec prestashop:data` (una tanda).
- **Productos nuevos**: cada cuatro minutos trae los productos y las combinaciones que todavía no están.
- **Orden de lo traído**: saca la categoría portada de PrestaShop («Inicio») del menú, las direcciones y las migas, y quita los enlaces de las descripciones y el nombre de la tienda de origen de los textos para buscadores.
- **Textos con IA**: vuelve a escribir los textos de cada producto traído y la descripción de cada categoría.
- **Pedidos**: apunta en la tienda de origen cada pedido que se paga aquí (módulo `ecom_aifecpedidos` en esa tienda).

La base de datos de origen **solo se lee**. Los pedidos viajan firmados al módulo receptor, que es quien escribe allí.

- **Textos escritos fuera**: `php aifec prestashop:load-texts --file=textos.json` publica textos ya redactados sin llamar a la IA de la tienda. El fichero es una lista de filas `{"entity": "category", "id": 11, "meta_title": "…", "meta_description": "…", "description": ["párrafo", "párrafo"]}`; las de producto (`"entity": "product"`) llevan además `name` y `summary`. Pasan las mismas comprobaciones que los de la IA y la fila rechazada no pisa nada.

## Qué no hace

- No vuelve a copiar nombres ni descripciones de productos que ya están.
- No trae clientes, direcciones, pedidos, equipo, suscriptores ni valoraciones.
- La devolución total de un pedido se envía como anulación (la tienda de origen repone las existencias, aunque aquí no se haya marcado reponer). Las devoluciones parciales no se envían.

## Documentación

- [Guía de usuario](docs/guia-de-usuario.md)
- [Documento técnico](docs/tecnico.md)
- [Documento de desarrollo](docs/desarrollo.md)

## Contrato AIFEC

Un servicio externo declarado (la tienda de origen), datos personales declarados (los del pedido que se apunta: correo, nombre, teléfono y dirección), seis tablas propias y ninguna capacidad. `php aifec contract:check prestashop-sync`.
