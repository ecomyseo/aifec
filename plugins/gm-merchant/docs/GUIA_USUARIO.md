# GM Google Merchant Center — Guía de usuario

## Para qué sirve

Google Merchant Center necesita un fichero con tus productos. La tienda ya lo genera; este plugin le añade la **categoría de
Google** de cada producto y, cuando la ficha lo permite, el **color**, la **talla**, el **género** y el **grupo de edad**.

La dirección que hay que dar de alta en Merchant Center (Productos → Fuentes de datos → desde un archivo, por enlace) es:

```
https://TU-TIENDA/feeds/google.xml
```

## La pantalla

En el panel: **Marketing → Google Merchant Center**.

- Arriba: la dirección del feed, cuándo se generó y cuántas categorías faltan por asociar.
- **Asociar las categorías nuevas**: la IA de la tienda elige la categoría de Google de las que aún no tienen. También lo hace
  solo cada noche.
- **Volver a asociar todas**: rehace las automáticas. Las que hayas puesto tú no se tocan.
- **Regenerar el feed**: lo deja pedido; tarda unos minutos.
- En la tabla, escribe en «Categoría de Google» una parte del nombre y elige de la lista. Pulsa **Guardar cambios**.
- **Excluir**: los productos de esa categoría (y de sus subcategorías) no se envían a Google. Úsalo para servicios, que
  Merchant Center no admite.

## Cómo se decide la categoría de un producto

1. Si el producto tiene puesta su propia categoría de Google, manda esa.
2. Si no, la de su categoría principal; si esta no tiene, la de la categoría de arriba.
3. Si ninguna tiene, la de alguna otra categoría en la que esté el producto.

## Qué revisar en Merchant Center

La configuración de la cuenta de Google (envíos, devoluciones, verificación de la web y alta del feed) se hace en Merchant
Center; el plugin no entra en tu cuenta.
