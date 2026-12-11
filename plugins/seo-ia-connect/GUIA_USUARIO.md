# SEO IA Connect: guía de usuario

Conecta tu tienda AIFEC con Sistema SEO IA. La tienda envía su catálogo y sus totales de ventas, y aplica los cambios SEO que tú permitas, con historial y la posibilidad de deshacerlos.

## Antes de empezar

- Los módulos **catalog**, **orders**, **jobs**, **ai** y **cms** tienen que estar activos.
- La tienda debe tener la tarea programada de AIFEC (`php aifec cron`).
- Necesitas la clave de conexión de tu panel de Sistema SEO IA. Empieza por `SEOIA1.`.

## Activar y conectar

1. Panel → «Módulos y plugins» → «Plugins» → «Activar» en SEO IA Connect (o `php aifec plugin:enable seo-ia-connect`).
2. Panel → Marketing → **SEO IA Connect**.
3. Pega la clave y pulsa **Conectar**.

Con **Probar conexión** se comprueba la clave. Con **Enviar ahora** se hace una pasada sin esperar a la tarea programada. **Releer todo el catálogo** lo vuelve a mandar entero (además se hace solo cada siete días). **Desconectar** borra la clave de la tienda.

La pantalla muestra el último envío, los elementos enviados, los que se han saltado y el último error.

## Permisos

En la pestaña **Permisos** decides, campo a campo, qué puede cambiar la plataforma. Solo se deciden aquí, nunca desde la plataforma.

| Permiso | Qué hace |
|---|---|
| Bloqueado | No se aplica nada en ese campo. |
| Solo proponer | La plataforma propone, la tienda no aplica. Es el valor inicial. |
| Aplicar lo que apruebe | Se aplica lo que apruebes en Sistema SEO IA. |
| Aplicar automáticamente | Se aplica sin preguntarte. |

La dirección (URL) empieza bloqueada.

También tienes la **Parada total** (no se aplica nada) y el **máximo de cambios al día** (50; con 0 no hay tope). Lo que pase del máximo se aplica otro día.

### Campos que se pueden cambiar

| Elemento | Campos |
|---|---|
| Producto | Metatítulo, metadescripción, nombre, descripción corta, descripción, texto alternativo de las imágenes y dirección (URL) |
| Categoría | Dirección (URL) |
| Página o entrada | Metatítulo y metadescripción |

Aparecen como bloqueados, porque AIFEC todavía no tiene una forma segura de escribirlos: etiquetas y redirecciones de producto; metatítulo, metadescripción y descripción de categorías; los de las marcas, y el contenido de páginas y entradas.

## Historial y deshacer

La pestaña **Historial** enseña cada cambio aplicado, con el valor de antes y el de después. **Deshacer** vuelve a poner el anterior. Si alguien ha modificado ese texto después, no se toca y aparece **Deshacer de todos modos**.

## Qué datos salen de la tienda

- El catálogo: productos, categorías, marcas, páginas y entradas.
- Los totales de ventas por producto y día de los últimos doce meses (solo pedidos pagados, sin los de prueba ni los cancelados). El día se cuenta en hora UTC, así que una venta de madrugada puede figurar en el día anterior.

No se envía ningún dato de clientes ni números de pedido.

## Si algo no va

- **«Esa clave no es válida»**: cópiala otra vez entera.
- **«La respuesta no venía bien firmada»**: vuelve a generar la clave en Sistema SEO IA y revisa que la hora del servidor sea correcta.
- **«El servicio no está activo para este sitio»**: revisa tu plan.
- **No avanza**: comprueba que la tarea programada se está ejecutando.
- **«La tienda no tiene una dirección https fija»**: la plataforma no podrá avisarla al momento; seguirá funcionando con la tarea programada.
