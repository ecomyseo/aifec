<?php
/**
 * AIFEC — catálogo castellano de PrestaShop sync.
 * La clave es la cadena inglesa tal como está en el código; no se toca. El valor es la traducción.
 *
 * @author    Ecom Experts <ecomyseo@gmail.com>
 * @copyright 2026 Ecom Experts
 * @license   Ver LICENSE.md
 */

declare(strict_types=1);

return [
    'PrestaShop sync' => 'Sincronización con PrestaShop',
    'Keeps a catalogue brought from a PrestaShop shop up to date: stock changes in minutes, new products and combinations, AI rewriting of the product texts, and paid orders registered back in that shop' => 'Mantiene al día un catálogo traído de una tienda PrestaShop: cambios de existencias en minutos, productos y combinaciones nuevos, textos de producto reescritos con IA y pedidos pagados apuntados en esa tienda',
    'Keep the prices and data up to date' => 'Mantener al día los precios y los datos',
    'Every five minutes, what has changed in the source shop is copied: prices, offers, references, barcodes, weight and size, brand, categories, photos and combinations. Names, descriptions, search engine texts and addresses are not touched. The first pass goes over the whole catalogue little by little.' => 'Cada cinco minutos se copia lo que haya cambiado en la tienda de origen: precios, ofertas, referencias, códigos de barras, peso y medidas, marca, categorías, fotos y combinaciones. Los nombres, las descripciones, los textos para buscadores y las direcciones no se tocan. La primera pasada recorre el catálogo entero poco a poco.',
    'Brings price and data changes from the PrestaShop source shop' => 'Trae los cambios de precios y datos de la tienda PrestaShop de origen',
    'Stock, new products, AI texts and orders with the PrestaShop shop the catalogue came from' => 'Existencias, productos nuevos, textos con IA y pedidos con la tienda PrestaShop de la que vino el catálogo',
    'The source shop rules the stock and the on or off state of each product. Names and descriptions are not copied again.' => 'La tienda de origen manda en las existencias y en si cada producto está activo. Los nombres y las descripciones no se vuelven a copiar.',
    'Orders are changed here, not in the source shop. An order cancelled or refunded in full here is cancelled there too; partial refunds are not sent.' => 'Los pedidos se modifican aquí, no en la tienda de origen. Un pedido anulado o devuelto entero aquí se anula también allí; las devoluciones parciales no se envían.',
    'The source database is only read.' => 'La base de datos de origen solo se lee.',
    'What it does' => 'Qué hace',
    'Keep the stock up to date' => 'Mantener las existencias al día',
    'Every minute the stock and the on or off state of the products are copied from the source shop. Every night, the products and combinations deleted there are switched off here.' => 'Cada minuto se copian de la tienda de origen las existencias y si cada producto está activo. Cada noche se desactivan aquí los productos y combinaciones borrados allí.',
    'Bring new products and combinations' => 'Traer productos y combinaciones nuevos',
    'About every four minutes. It needs a first import.' => 'Cada cuatro minutos aproximadamente. Necesita una primera importación.',
    'Tidy what comes from the source shop' => 'Ordenar lo que viene de la tienda de origen',
    'The home category of the source shop is taken out of the menu and the breadcrumbs, and the links and the shop name are taken out of the imported texts.' => 'La categoría de portada de la tienda de origen se quita del menú y de las migas de pan, y los enlaces y el nombre de la tienda se quitan de los textos importados.',
    'Rewrite the texts with AI' => 'Reescribir los textos con IA',
    'Name, summary, description, search engine texts and photo texts of every imported product, and the description of every category. It uses the AI of the shop and its daily limits.' => 'Nombre, resumen, descripción, textos para buscadores y textos de las fotos de cada producto importado, y la descripción de cada categoría. Usa la IA de la tienda y sus límites diarios.',
    'Removes the home category, the links and the source shop name from what was imported' => 'Quita la categoría de portada, los enlaces y el nombre de la tienda de origen de lo importado',
    'Register paid orders in the source shop' => 'Apuntar los pedidos pagados en la tienda de origen',
    'Only orders paid with this on. Their stock goes down there; no invoice and no emails are created there.' => 'Solo los pedidos pagados con esto encendido. Allí se descuentan sus existencias; no se crea factura ni se envían correos.',
    'Source shop' => 'Tienda de origen',
    'Database server' => 'Servidor de la base de datos',
    'Database port' => 'Puerto de la base de datos',
    'Database name' => 'Nombre de la base de datos',
    'Database user' => 'Usuario de la base de datos',
    'A user that can only read the catalogue tables.' => 'Un usuario que solo pueda leer las tablas del catálogo.',
    'Database password' => 'Contraseña de la base de datos',
    'Table prefix' => 'Prefijo de las tablas',
    'Shop number' => 'Número de tienda',
    'In a multishop source, the shop whose catalogue is copied.' => 'En un origen multitienda, la tienda cuyo catálogo se copia.',
    'Shop address' => 'Dirección de la tienda',
    'Used to bring the photos.' => 'Se usa para traer las fotos.',
    'Orders' => 'Pedidos',
    'Order key' => 'Clave de pedidos',
    'The same key as in the receiving module of the source shop, at least 32 characters. It is stored encrypted.' => 'La misma clave que en el módulo receptor de la tienda de origen, de 32 caracteres como mínimo. Se guarda cifrada.',
    'See the orders sent to the source shop' => 'Ver los pedidos enviados a la tienda de origen',
    'Change the PrestaShop sync settings' => 'Cambiar los ajustes de la sincronización con PrestaShop',
    'Orders sent to PrestaShop' => 'Pedidos enviados a PrestaShop',
    'Order' => 'Pedido',
    'Status' => 'Estado',
    'To send' => 'Por enviar',
    'Registered' => 'Apuntado',
    'Cancellation to send' => 'Anulación por enviar',
    'Cancelled' => 'Anulado',
    'Not delivered' => 'No entregado',
    'Reference in PrestaShop' => 'Referencia en PrestaShop',
    'Attempts' => 'Intentos',
    'Date' => 'Fecha',
    'Last error' => 'Último error',
    'Each paid order is registered in the PrestaShop shop the catalogue came from. What cannot be delivered in 24 hours stays here as not delivered: register it there by hand.' => 'Cada pedido pagado se apunta en la tienda PrestaShop de la que vino el catálogo. Lo que no se pueda entregar en 24 horas se queda aquí como no entregado: apúntalo allí a mano.',
    'Registers the paid orders in the PrestaShop source shop' => 'Apunta los pedidos pagados en la tienda PrestaShop de origen',
    'Withdraws what has been deleted in the PrestaShop source shop' => 'Retira lo que se ha borrado en la tienda PrestaShop de origen',
    'Brings stock changes from the PrestaShop source shop' => 'Trae los cambios de existencias de la tienda PrestaShop de origen',
    'Brings new products and combinations from the PrestaShop source shop' => 'Trae los productos y combinaciones nuevos de la tienda PrestaShop de origen',
    'Rewrites the texts of imported products with AI' => 'Reescribe con IA los textos importados',
];
