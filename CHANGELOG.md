# Sin publicar

# AIFEC 1.4.4

La compra con un asistente conserva el carrito al pasar a la web. El resumen de la caja muestra el producto y la variante antes de desplegar los detalles.

- El buscador aplica las restricciones de precio y disponibilidad antes de limitar los resultados.
- Si falta información para calcular el envío, el asistente indica qué dato necesita y ofrece continuar en la tienda.
- Los clientes MCP pueden enviar el importe y la moneda que aceptó el comprador. Si alguno cambia, la compra se detiene antes de consumir el código de confirmación.
- Se refuerza el cierre de sesiones tras un cambio de correo y se restringe la ejecución de scripts de medición.
- Las fichas de producto dejan de cargar código exclusivo del panel de administración.
- Esta entrega también incorpora mejoras de búsqueda, carga de páginas, gestión de bajas y borrado de datos, junto con los complementos de carritos abandonados, Merchant Center y SEO IA.

**Actualización de una tienda existente**

Haz una copia de los datos y del código antes de actualizar. Conserva la configuración, los archivos de los clientes y los temas propios. Ejecuta `php aifec migrate --site=<id>` para cada sitio, incluida la migración de bajas de correo. Actualiza los recursos con `php aifec assets:publish` y limpia la caché de cada sitio. Si utilizas precarga de OPcache, regenera la precarga y recarga PHP-FPM. Consulta la guía de actualización en `docs/08-operacion/07-actualizar.md`.

**Descargas**

El instalador incluye el tema base. Los ocho temas adicionales se ofrecen por separado junto a sus sumas SHA-256. AIFEC se distribuye bajo GNU AGPL v3 con los términos adicionales de origen de `LICENSE.md`.

## Navegación, correo y cuenta

- **Página siguiente pintada antes del clic** (prerender): al señalar un enlace el navegador la descarga y la monta, y al pulsar aparece al momento. El consentimiento, la medición y «seguir comprando» esperan a que se abra. Al volver con «atrás» se ponen al día el carrito, la cuenta y el aviso de cookies. Se apaga en Ajustes › Rendimiento.
- **Baja de correos publicitarios** (`/baja`): enlace en el pie de los correos y cabecera de baja con un clic en los de publicidad. Deja de enviar ofertas, recordatorios de carrito y peticiones de opinión; los de pedidos y cuenta siguen llegando. La tienda recibe un aviso y las bajas se ven en Correo › Bajas.
- **Borrar mis datos** (`/borrar-mis-datos`): también para quien compró como invitado, con enlace de confirmación. Se conserva lo que obliga la ley (pedidos cobrados y facturas) y la tienda recibe un aviso.
- Al borrar una cuenta, un pedido aún por entregar y sin cobrar (contra reembolso, transferencia) conserva sus direcciones; además se limpian cupones usados, «avísame» y mensajes de formularios.

## Ficha de producto

- El bloque «Comprar con un asistente de IA» baja al final de la ficha, en su propio recuadro, con la explicación arriba y la dirección debajo.

## Buscador

- Lo que no se vende ya no se presenta como encontrado: lo que solo sale de pasada se deja vacío o se avisa, igual que lo que solo aparece en una descripción o lo que no reúne todo lo pedido en el nombre o las características.
- Menos vacíos falsos: se entienden mejor las erratas (también dos letras cambiadas de sitio), los plurales y formas verbales mal escritos, el nombre de una categoría, las referencias escritas con la marca, las palabras con cifras en medio y los nombres que llevan «sin …».
- El producto que dice la frase tal cual sale el primero, y los sinónimos de serie se han ampliado y depurado.
- Un valor de atributo que no lleva ningún producto del buscador ya no se convierte en filtro: sus palabras se buscan como las demás, en vez de dejar la consulta sin resultados.

## Temas

- El tema gmartos tiene la lupa del buscador en la cabecera de ordenador.

## Rendimiento

- Las páginas guardadas en caché se comprimen una vez, al guardarlas, y salen ya comprimidas a quien admite gzip. Medido con la portada de una tienda en marcha: 262.473 bytes pasan a 29.577 y se ahorran unos 3,5 ms de compresión en cada visita; la copia en disco ocupa un 11 % más.
- Minificar la hoja de estilos que va dentro de la página se hace una vez y se guarda hasta que la hoja cambia. Con la hoja del tema base (30.565 bytes), en una máquina de desarrollo: de entre 7,8 y 9,3 ms a unos 0,5 ms.
- Los feeds para agentes de compra piden los productos por tandas: con 25 productos de prueba pasan de 30 y 127 consultas a 13 en cada feed.
- El carrito busca todas sus líneas de una vez: `/carrito/summary.json` hace las mismas consultas con una línea que con cuatro (en la prueba, 10 en vez de 21 con cuatro líneas).
- La página de resultados del buscador se guarda 300 segundos en la caché de páginas y mirarla ya no escribe en la base de datos: cada visita, también las servidas desde la caché, se anota en un fichero y la tarea nueva `search.tally` la suma al registro cada 5 minutos. Las estadísticas del panel suman lo pendiente al abrirlas; «lo más buscado» de la tienda lleva ese retraso.
- Un sitio puede poner APCu delante de la caché de ficheros (`php aifec site:config <id> apcu=1`; apagado de serie). El fichero sigue mandando: lo que cambie la consola o el cron se nota en la petición siguiente. La ganancia no está medida.
- Orden nueva `php aifec opcache:preload`: escribe el guion de precarga de OPcache con las clases del núcleo y de los módulos activos. Mientras exista, `migrate` y la activación de módulos recuerdan pasarla otra vez y reiniciar PHP-FPM.
- En categorías, marcas y búsquedas, las cuatro primeras fotos se piden sin esperar y la primera con prioridad; las demás siguen diferidas. Medido en la primera visita a una categoría de 24 productos de una tienda publicada (5 vueltas): la mediana del LCP baja de 568 a 476 ms. Donde lo último en pintarse es un texto, no cambia.
- Precarga de la página siguiente (Speculation Rules): cuando el visitante señala un enlace de la tienda, el navegador descarga esa página antes del clic. Quedan fuera el carrito, la caja, la cuenta, la búsqueda, el panel, las direcciones con parámetros, los ficheros y los enlaces marcados con `data-af-no-prefetch`. Lo pedido por adelantado no cuenta visitas, búsquedas, redirecciones ni páginas no encontradas, y el servidor lo rechaza si la dirección no tiene página (puede ser una redirección) o si el visitante tiene un aviso pendiente. Encendida de serie; se apaga en Ajustes › Rendimiento.

## Caché

- Dos procesos que cambian cosas a la vez ya no se deshacen la invalidación el uno al otro.
- Lo que se guarda mientras otro proceso cambia un dato nace caducado, en vez de dar por buena la versión anterior.
- Lo que reescribe la consola se nota aunque la OPcache del servidor web siga con la copia compilada anterior.

## Agentes

- En una página con bloques sacados de la caché ya no se repiten los nombres de las herramientas WebMCP.

## Diagnóstico

- La cabecera `Server-Timing` dice, junto al número de consultas, cuántas son de escritura (`db;desc="21 q, 0 w"`).

# AIFEC 1.4.3

Los listados que consultan la API, el MCP, los agentes y los feeds responden bastante antes; los agentes de compra encuentran mejor la talla pedida y contestan las preguntas de la tienda; la caja permite dictar los datos por voz; cada sección de la portada se puede modificar; y se refuerza la seguridad tras la auditoría del 1 de diciembre.

**Al actualizar:** hay una migración nueva (`assistant/0010_agent_calls`). El ZIP de instalación lleva solo el tema `base`: una tienda ya instalada conserva sus temas y no hay que borrar sus carpetas. Los temas extra van en ZIP aparte junto a esta versión; para llevar sus cambios a uno que ya tienes sin haberlo modificado, sustituye su carpeta en `themes/` por la del ZIP.

## Caja y envíos

- Botón «Dictar» en «Rellénalo de una vez»: el navegador escribe lo que oye y, donde no sabe, la grabación va al nivel económico de la IA de la tienda, con tope diario y por dirección (ajustes «Dictado por voz en la caja» y «Dictados con IA al día»; necesita HTTPS). Los números dichos en palabras llegan en cifras, se ve cuándo está escuchando, «Limpiar» deshace lo rellenado y la capa de datos cuenta su uso (`dictation_start` y `quick_fill`).
- El envío del carrito se calcula por país y provincia, sin pedir el código postal; el código postal solo se comprueba donde la tienda tiene su tabla de prefijos.
- El aviso de que no se puede enviar a un destino se actualiza al cambiar la dirección y pide revisar el código postal.

## Portada

- «Diseño» → «Portada» → «Modificar» cambia en cada sección el título, cuántos elementos se ven, el orden y los elegidos a mano.

## Importación desde PrestaShop

- Con «Conservar aquí los nombres de producto y categoría» (`import.keep_names`, apagado de serie), volver a importar no cambia nombres, títulos para buscadores ni direcciones de lo que ya está, ni mueve o vuelve a encender categorías.
- Un país sin selector de provincia entra entero en su zona de envío.
- Plugin nuevo `prestashop-sync`, desactivado de serie: mantiene al día un catálogo traído de una tienda PrestaShop (existencias, precios y datos, productos nuevos y borrados, textos con IA y pedidos). Cada función tiene su interruptor.

## Listados más rápidos

- La API, el MCP, la búsqueda de los agentes, los feeds y las páginas en Markdown ya no calculan las facetas ni el rango de precios, que descartaban. `catalog->listing()` admite `facets => false`; las páginas de la tienda no cambian.
- El filtrado por categoría resuelve la rama una sola vez, y el total, las marcas, los atributos y el rango de precios salen de una única lectura de los productos que casan. Las respuestas son las mismas; en catálogos grandes las páginas de categoría tardan bastante menos.

## Compra por agentes

- Pedida una talla, la búsqueda del MCP y de la API solo da por exactos los productos que se pueden comprar ahora en esa talla, cada uno con su `variant_id`; si no hay ninguno, enseña lo parecido y lo dice. `get_product` admite también `product_id`.
- «¿Puedo devolverlo?», «¿cuánto tarda en llegar?» o «¿aceptáis PayPal?» reciben la respuesta de la tienda con la dirección de su página (y quién paga la devolución); si la frase pide además un producto, van las dos cosas.
- «Baratas» ordena por precio en vez de vaciar la búsqueda, «que no sean de oferta» no filtra las ofertas y el corrector no cambia palabras bien escritas («regalo» ya no se busca como «regula»).
- Los medios de pago se llaman igual en todas partes (PayPal por su nombre), la respuesta de búsqueda del MCP y de la API pesa menos, `llms.txt` y `/buy-with-links` traen ejemplos de conversación y `/buscar.md` deja de dar 404.
- Pantalla nueva «Compras de agentes» en el asistente: llamadas por puerta y herramienta, errores y hasta dónde llegan las compras.

## Buscadores

- Las categorías y las marcas sin ningún producto que enseñar salen del mapa del sitio y su página lleva «noindex, follow»; vuelven solas en cuanto tienen productos.
- El `robots.txt` cierra las direcciones que crean carritos (`/buy-with-links/…`) a los rastreadores de entrenamiento de IA y a los de posicionamiento (SEO). La guía `/buy-with-links` sigue abierta, y los asistentes, los buscadores y los robots desconocidos no cambian.
- El `robots.txt` deja de anunciar `sitemap-md.xml`: sus direcciones son «noindex» y gastaban rastreo. Los asistentes de IA lo siguen encontrando en `llms.txt`.
- Aviso diario por IndexNow de las fichas de producto nuevas o modificadas (ajuste `seo.indexnow_daily`, apagado de serie; tarea `seo.indexnow` a las 05:20). Solo envía lo cambiado en las últimas 24 horas, nunca el catálogo completo ni lo atrasado, y nada desde una demostración o una tienda oculta con las fichas cerradas. Una respuesta distinta de 200 o 202 deja la tarea como fallida, sin reintentos. A mano: `seo:indexnow --recent [--dry-run]`.

## Demostraciones

- El paquete del sitio de AIFEC cuenta la licencia vigente en «Precio y licencia», con los precios de los servicios arriba, el mínimo de recursos del alojamiento y el enlace a la última versión publicada. El menú principal lleva «Precios» y «Quiénes somos», con su página sobre el proyecto. Una página nueva cuenta el caso real de deportetotal.es, migrada a AIFEC en menos de 24 horas, enlazada desde los precios y el pie. La portada dice que es software libre y gratuito, con su licencia y el enlace a los precios.
- Dos demostraciones no se rehacían en servidores con los ficheros en CRLF: el tema se daba por demasiado pesado. El peso de `theme.css` y `theme.js` se mide ahora sin los retornos de carro.
- La página pública de demostraciones enseña el manual del administrador en PDF, para leerlo o descargarlo, cuando el sitio maestro lo tiene en `manuals/manual-admin.pdf` de su carpeta de datos.
- El reinicio nocturno de las demostraciones fallaba en servidores MariaDB que cortan pronto las conexiones sin consultas («MySQL server has gone away»): cada conexión pide ahora al menos 600 s de espera.

## Temas por separado

- El paquete de instalación lleva solo el tema `base`; cada tema extra va en su propio ZIP y se instala desde «Diseño» → «Temas» → «Subir un tema» o con `php aifec theme:install`. `php aifec theme:pack <tema>` genera el ZIP. La subida comprueba rutas, tipos de fichero y validador, no sobrescribe un tema existente y no lo activa. Las tiendas ya instaladas conservan sus temas.

## Seguridad (auditoría del 1/12/2026)

- Las peticiones a direcciones escritas por terceros (imágenes por URL, importación, avisos al ERP, verificación de agentes) solo salen a internet pública y tienen tope de tamaño. Un nombre de la red propia se autoriza en `http.private_hosts`.
- La analítica y Google Tag Manager no se cargan en el panel ni en las páginas de acceso de la cuenta.
- «Validar» un plugin ya no lo ejecuta; las comprobaciones que lo ejecutan van en un proceso de PHP aparte, restringido.
- Gestionar el equipo no permite repartir permisos que no se tienen ni tocar cuentas con más permisos, y lo que da acceso pide la contraseña.
- La entrada con passkey tiene tope de desafíos por dirección.

## Publicación de recursos

- Un fichero publicado vacío o a medias se rehace bajo otro identificador; si algo no se puede escribir, la publicación falla y se sigue sirviendo lo anterior.

## Rendimiento

- El asistente entrega sus hojas y guiones con menos peso en la primera carga.
- La comprobación de la IA en la búsqueda («¿esto encaja con lo pedido?») vuelve a usar la caché: repetir una consulta ya no llama otra vez al modelo.
- `list_categories` saca las categorías más vendidas sin calcular un listado completo con sus filtros.
- `store_info` con `topic` «all» lleva solo el principio de las páginas legales; el texto entero va al preguntar por devoluciones, envíos o condiciones.
- `llms.txt` ya no recorre todo el catálogo al generarse: el recuento de los feeds sale solo si ya está calculado.

# AIFEC 1.4.2

PageSpeed: las imágenes de producto salen con `srcset` y anchos intermedios (256, 720 y 860 px), que las ya subidas reciben solas por tandas; los recursos publicados quedan legibles por el servidor web; el aviso de cookies ya no fuerza el cálculo del diseño. El asistente compara dos productos explicando las diferencias que figuran en sus fichas, pide los nombres que faltan cuando la pareja es ambigua y comprueba la respuesta del carrito antes de darla por buena.

# AIFEC 1.4.1

El botón «Más información» respeta el idioma de la conversación al mostrar un producto buscado por su título completo.

# AIFEC 1.4.0

El asistente de compras incorpora consultas sobre fichas y destinos, búsqueda guiada, cupones autorizados por la tienda, relevo humano con consentimiento y evaluación reproducible con el catálogo de cada sitio. El panel muestra las consultas sin resultados, las valoraciones, los costes medidos y los ingresos asistidos por moneda. La conversación admite vistas de móvil y escritorio, consulta por cuenta y un reinicio independiente del carrito.

## Compra por agentes

- **robots.txt:** las rutas de los protocolos (UCP, ACP, MCP, la API, la compra con enlaces y `/.well-known/`) llevan su `Allow` en todos los grupos, así que una regla que cierra `?q=` no las bloquea (RFC 9309); señal `Content-Signal` según los ajustes de robots; `Google-Extended` y `Applebot-Extended` siguen el ajuste de entrenamiento.
- **Pago declarado:** el perfil de UCP (`payment_handlers`), el descubrimiento de ACP y `/.well-known/aifec.json` dicen qué formas de pago tiene encendidas la caja y que paga siempre la persona en ella, sin ningún dato de las pasarelas.
- **Feeds y llms-full.txt en páginas:** los feeds JSON (`openai.json`, `products.json`) se reparten en páginas de menos de 80 KB con `?page=N`, cabecera `Link` y `/feeds/index.json`; el feed entero con `?all=1` y `google.xml` no se trocea. `llms-full.txt` y el feed de ACP (`?page=`) también. Se anuncian en llms.txt, `aifec.json` y `ard.json`.
- **Precio doble:** base sin impuestos y total con ellos, con divisa, tipo y país, en la ficha, en la versión en texto, en la API, en MCP y en los feeds.
- **Datos mercantiles:** se comprueba el formato VIES del NIF-IVA y sale así en `Organization`; entidad de resolución extrajudicial de litigios y hoja de reclamaciones en las páginas legales (la plataforma ODR europea cerró en julio de 2025: no se enlaza); se comprueba el teléfono.
- **Compra con enlaces documentada:** cada campo de cada paso (tipo, obligatorio, ejemplo con datos inventados) y los códigos de error, en la propia página, en OpenAPI y en llms.txt.
- **Panel:** una columna lateral con su propio formulario («Proponer con IA») ya no rompe Guardar, Guardar y cerrar y Borrar.

# AIFEC 1.3.2

## Seguridad (auditoría del 25/11/2026)

- Los correos con una credencial (restablecer contraseña, enlace de entrada, verificar correo, código del comprador, claves de licencia) no guardan su contenido en el registro de correo una vez enviados, y el enlace de restablecer del panel lleva siempre el dominio configurado, nunca la cabecera Host.
- Registrarse con el correo de un invitado ya no se queda con su ficha: se reclama con «he olvidado mi contraseña».
- El generador de temas limpia el nombre antes de escribirlo en PHP y CSS; el saneador de HTML solo deja pasar una lista corta de `data-*`; el SVG exige su espacio de nombres y no deja pasar `java<TAB>script:`; las descargas públicas se publican sin guiones activos.
- El FTPS del ERP comprueba el certificado (autoridad conocida o huella fijada en el perfil); el FTP sin cifrar se rotula como tal.
- Un `lang/es.php` de un plugin con código no se ejecuta al validarlo.
- La IA exige además el permiso de lo que escribe (`catalog.edit`, `content.edit`); la vista previa del ERP y la búsqueda de menús respetan sus permisos.
- Ninguna dirección deja una barra invertida que lea el navegador como otra web (redirecciones, selector de idioma); `robots.txt` ya no revela la dirección escondida del panel; «Compra con enlaces» solo acepta un `cart` con forma de carrito.

---

# AIFEC 1.3.1

## Compra con enlaces

- La guía de `/buy-with-links` habla en tono informativo: basta con abrir las direcciones, no hace falta conector y la persona revisa el total y confirma. Fuera las frases que decían qué ocultar a la persona. Una prueba falla si reaparecen.
- Los robots de vista previa de enlaces (WhatsApp, Facebook, Slack, Telegram, Discord…) y las precargas del navegador ya no crean carritos por `new`, `add` ni `start`: contestan 403.

## Búsqueda de la API

- `/api/v1/search` dice en `meta` cuántos devuelve (`returned`), el límite (`limit`, `limit_max`) y si hay más (`has_more`, con una nota), para que `total` y `data` no parezcan descuadrados.
- Sinónimos de serie en castellano: soporte = asistencia técnica; aviso = notificación = alerta.

## Feeds

- Orden de consola `php aifec feeds:excluded`: lista por identificador los productos que no entran en los feeds ACP y Google, con su motivo. El diagnóstico enseña hasta 40 por identificador. Todo sale de la misma regla (`FeedEligibility`).

## Desistimiento en la caja (plugin GM legal texts per product)

- El texto de la casilla depende de lo que lleva el carrito: descarga, servicio (pago a prorrata si se desiste tras empezar) o las dos cosas. Sin descargas ni servicios no sale.
- La casilla va encima del botón de pagar (hueco nuevo `checkout.review.before_pay`).
- Sin marcar, la descarga queda retenida los 14 días del plazo y después se entrega sola (ajuste «Días que se retiene una descarga»).
- El pedido guarda el texto exacto que vio el cliente, el tipo y la fecha, sin su IP, y el correo de confirmación lo confirma con la fecha.

---

# AIFEC 1.3.0

## Licencia y origen

- **AIFEC pasa de Apache 2.0 a GNU AGPL v3 con términos adicionales de origen** (`LICENSE.md`): hay que conservar el aviso visible «Creado con AIFEC», la autoría de Ecom Experts y la marca del generador; los nombres AIFEC y Ecom Experts no se licencian para versiones modificadas; hay una licencia comercial aparte. Las versiones hasta la 1.2.6 siguen siendo Apache 2.0 (`LICENSES/Apache-2.0.txt`). Ficheros nuevos: `NOTICE` y `CONTRIBUTING.md`.
- La tienda lleva «Creado con AIFEC» al final de cada página, el panel dice versión, autor y licencia, y `<meta name="generator">` y `/.well-known/aifec.json` declaran el origen.
- Dominio principal del proyecto: `aifec.dev`.

## Privacidad en la compra con enlaces

- Los datos de quien compra (nombre, dirección, teléfono y correo) **ya no se leen de una dirección web**: quedan en historiales y registros. De serie se descartan y se manda a la persona al formulario de la tienda, que ahora envía por POST. Ajuste «Permitir los datos del comprador escritos en la dirección» (apagado de serie) para recuperar el comportamiento anterior.
- La guía de `/buy-with-links` sale en el idioma de la tienda (antes siempre en inglés).

## Feeds y datos estructurados

- Una sola regla decide qué productos entran en los feeds (ACP, Google, OpenAI) con su motivo (sin imagen, precio oculto, gratuito, no comprable); se cuenta en `llms.txt`, `/.well-known/aifec.json` y «Sistema → Diagnóstico». Ajuste para incluir productos gratuitos (apagado de serie).
- La dirección de la tienda se escribe en campos (calle, código postal, localidad, provincia, país) y de ahí salen Organization (JSON-LD), `llms.txt` e `index.md`. Con solo el texto libre de antes, todo sigue igual.

## Robots y textos

- Cabecera `Link` con la versión en texto (`.md`) de cada página; ajustes por familia de robot para recibir el texto en la misma dirección (buscadores apagado de serie; los de vista previa de enlaces siempre reciben HTML); `sitemap-md.xml`; el panel de robots enseña el porcentaje servido como `.md`.

## Rendimiento y WebMCP

- Minificado de JavaScript y CSS con dos interruptores en Ajustes → General → Rendimiento (encendidos de serie).
- WebMCP: `submit_review` y `ask_shop_assistant`; los filtros del listado quedan excluidos a propósito.

## Probado

- Pruebas en verde de `modules/api`, `modules/semantic`, `modules/agentic`, `modules/mcp`, `modules/webmcp`, `modules/assistant`, `modules/reviews`, `tests/Kernel`, `tests/Front` y `tests/Admin`, con mutaciones que reponen cada fallo.

---

# AIFEC 1.2.6

## Descubrimiento de UCP y ACP

- El perfil UCP se sirve igual en `/.well-known/ucp`, `/.well-known/ucp.json`, con barra final, con la versión y en `/ucp/v1`, también con HEAD y OPTIONS (JSON, orígenes abiertos). Las direcciones `.well-known` se escriben en minúsculas.
- Con UCP, ACP o MCP apagados, la respuesta es un 404 en JSON que dice por qué y no se guarda en caché; «Sistema → Diagnóstico» avisa cuando el módulo está activo y UCP o ACP siguen apagados. La página 404 de HTML tampoco se guarda.
- La ficha de UCP y la de ACP salen sin `Expires` ni `Pragma` junto a `max-age`. `acp.json` declara su autenticación (bearer, cabecera `Authorization`, ámbitos `acp` y `orders:create`).
- `buy-with-links`: sin órdenes dirigidas al modelo y con `cart_summary` (líneas y total) en los pasos de entrega y de pago; la búsqueda devuelve `buy_url` por producto.
- Guía de nginx con `ucp.json` y con `if_not_empty` en `HTTP_AUTHORIZATION`. Catálogo para agentes (`ard.json` y `ai-catalog.json`) válido.
- El script de cierre del ZIP incluye `protocol/`, `CHANGELOG.md` y `README.es.md` y se niega a sacar un paquete sin `protocol/Acp.php`.

## WebMCP

- Buscadores, fichas, tarjetas de producto, carrito, entrada de cliente y formulario de contacto de los ocho temas de serie llevan `toolname`; los nombres no se repiten en una página. El panel de WebMCP enseña qué plantillas marcan cada formulario.

## Ficheros descargables con dirección pública

- Cada fichero de un producto digital puede tener una dirección pública `public/descargas/<código de 48 cifras>/<nombre>`, para avisar de actualizaciones a todos los clientes. Interruptor «Dirección pública» con la ruta y la dirección completa con botón «Copiar», casilla en la subida y «Sustituye a» para subir una versión nueva sin perder la dirección. Sin listados. Columna `product_files.public_token` (migración 0004).

## Inteligencia artificial

- Nuevos proveedores en los ajustes: Anthropic Claude (proveedor propio con herramientas), ChatGPT, Grok, Mistral, DeepSeek, Groq, OpenRouter y Perplexity, además de Gemini y los compatibles con OpenAI.
- El asistente de la tienda avisa de que es una inteligencia artificial.

## Medición

- Contenedor de Google Tag Manager listo para importar (`modules/datalayer/gtm/aifec-gtm-ga4.json`): etiqueta de Google, GA4 y los 15 eventos de la capa de datos, con consentimiento de estadísticas.

## Probado

- Pruebas en verde de `modules/agentic`, `modules/api`, `modules/mcp`, `modules/assistant`, `modules/webmcp`, `modules/catalog`, `modules/orders`, `modules/ai`, `modules/datalayer`, `tests/Ai` y `tests/Admin`, con mutaciones que reponen cada fallo.

---

# AIFEC 1.2.5

## Seguridad del panel

- **Dirección propia del panel.** Nuevo ajuste «Dirección del panel» (General → Seguridad). Con él, el panel vive en esa ruta, `/admin` responde «no encontrado», todos los enlaces y formularios salen con la ruta nueva y la cookie de sesión se limita a ella. Un valor mal escrito o reservado se ignora y el panel sigue en `/admin`.
- **Passkeys (WebAuthn).** Módulo nuevo `security`: alta, entrada sin contraseña y borrado de passkeys de las personas del panel. Solo se guarda la clave pública; se comprueban desafío, origen, sitio, verificación del usuario, firma y contador. Sin dependencias: CBOR y WebAuthn escritos a mano, con `openssl`.
- **Auditoría de seguridad.** Pantalla, `php aifec security:audit` y tarea diaria: doce comprobaciones con nota de 0 a 100 y aviso en el Inicio si algo está en rojo.
- **Aviso de versión nueva.** Una vez al día se lee la última release de GitHub y el Inicio avisa si es mayor que la instalada (`php aifec security:update-check`). No instala nada.

## Catálogo ARD válido

- `/.well-known/ai-catalog.json` (y su nombre actual `/.well-known/ard.json`) lleva en cada entrada identificador, nombre, tipo IANA válido y consultas representativas, y la portada enlaza con `rel="ard"`.

## Probado

- `tests/run.php modules/security`: 29 correctas (182 comprobaciones), con claves P-256 reales para las passkeys, en PHP 7.4 y 8.3.

## Qué no cambia

- Sin ruta propia el panel sigue en `/admin`. La actualización automática desde GitHub es otra entrega: hoy solo se avisa.

---

# AIFEC 1.2.4

## Catálogo para Google, Microsoft y Perplexity

- Nuevo catálogo en el formato de Google Merchant Center (texto separado por tabuladores) en `/acp/feed-google.tsv`. Una línea por variante, `item_group_id` para agrupar las variantes de un producto y las 16 columnas que piden Google Merchant Center, Microsoft Merchant Center y Perplexity. Los tabuladores y saltos de línea de los textos se limpian para que no descuadren las columnas.
- Prueba nueva en `modules/agentic/tests/HostedCommerceTest.php`: columnas exactas en todas las líneas, disponibilidad en el formato de Google, agrupación de variantes, imagen propia de la variante y aviso `identifier_exists=no` cuando faltan GTIN y MPN.

## Guía de pasos fuera de la tienda

- Pestaña nueva «Pasos fuera de la tienda» en los ajustes de UCP y agentes, y documento `docs/04-ai-first/10-pasos-fuera-de-la-tienda.md`. Explican, paso a paso, qué hacer en Google Merchant Center, Google Pay y UCP, ChatGPT (OpenAI), Claude y otros asistentes por conector, Microsoft Copilot, Perplexity y Redsys, con las direcciones de la propia tienda ya escritas.
- Dice con claridad qué depende de cada plataforma: la aprobación y el momento en que empiezan a leer los ficheros no los decide la tienda.
- Traducido al castellano en `modules/agentic/lang/es.php`.

## Probado

- `tests/run.php modules/agentic`: 33 correctas, 0 fallan (563 comprobaciones).
- `tests/Privacy`: 8 correctas. `tests/Kernel`: 131 correctas. `tests/Admin`: 385 correctas.
- En una instalación real, con una clave de prueba con el ámbito `orders:create` (borrada después): sesiones UCP y ACP creadas, consultadas, actualizadas, completadas con una credencial ficticia (la tienda responde `requires_escalation` y envía a su caja) y canceladas, sin pedidos ni cargos.

## Qué no cambia

- `is_eligible_checkout` sigue en `false` y `payment_handlers` vacío: el comprador termina en la caja de la tienda. El pago dentro del asistente necesita que la plataforma y un proveedor de pago compatible lo habiliten.

---

# AIFEC 1.2.3

## UCP

- Perfiles de descubrimiento con catálogo, carrito y sesiones de compra por REST y MCP. Cada instalación ofrece sus propias direcciones y utiliza su propio catálogo.
- Las búsquedas conservan los términos relevantes de la consulta. Si el catálogo solo tiene sillas de parapente, una consulta sobre sillas de camping devuelve una lista vacía.
- Se conserva la búsqueda de una sola palabra y el filtro de precio. La búsqueda sin índice de texto aplica el mismo criterio.

## Checkout ACP

- Catálogo JSONL en UTF-8 y sesiones de compra con creación, consulta, actualización, continuación y cancelación.
- La documentación explica por qué `is_eligible_checkout` y `enable_checkout` quedan en `false` en la demo de AIFEC. El pago integrado requiere habilitación por parte de OpenAI.
- Las sesiones ACP siguen enviando al comprador a la caja de AIFEC para confirmar y pagar.

## Instalación

- El ZIP contiene los contratos de comercio, las migraciones y la guía para Apache y Nginx. UCP y ACP se habilitan en los ajustes de cada tienda.
