# GM abandoned carts (`gm-carritos`)

Plugin de AIFEC que recupera las compras a medias, con las mismas partes que el módulo de PrestaShop `ecom_abandcarts`: recordatorios por correo, un WhatsApp, reactivación de clientes, textos con IA, panel con cifras y plantillas, avisos legales y bajas. Viene **desactivado** y, al activarlo, sigue **apagado** hasta que se enciende en sus ajustes.

No genera cupones ni descuentos: el módulo de referencia tampoco lo hace.

## Qué hace

- **Anota** los carritos con dirección de correo que quedan a medias.
- **Recuerda** por correo a las 8, 24, 48 y 72 horas de la última actividad, dentro del horario de envío y saltando festivos.
- **Un WhatsApp** opcional junto al correo de una etapa, a través de `mensajero.gmartos.es`.
- **Reactivación**: un correo a los clientes que aceptan novedades y no han vuelto a comprar en 60 días (de 30 a 180).
- **Textos**: diez diseños, textos propios por idioma y etapa, preguntas frecuentes y, si la tienda tiene IA, redacción de cada correo.
- **Panel** en Ventas: resumen, carritos, recordatorios, reactivación, textos y diseños, aviso legal, registro y ayuda.
- **Legal**: casilla opcional en la caja, texto para la política de privacidad, bajas por enlace, copia y borrado de datos del cliente.

## Antes de encenderlo

1. Publicar el aviso legal que redacta la pantalla «Legal y permisos».
2. Poner el correo de la tienda en modo de envío real: de fábrica AIFEC **retiene** los correos y no saldría ninguno (el resumen del plugin lo avisa).
3. Tener en marcha el cron del sitio (`php aifec cron --site=<id>`).

## Seguridad de los envíos

- Al encenderlo solo cuentan los carritos tocados **a partir de ese momento**.
- Nunca se mira un carrito que lleve más de 24 horas sin moverse.
- Un envío atrasado más de 12 horas caduca en vez de salir tarde.
- Apagarlo anula en el acto todo lo programado.

## Documentación

- [Guía de usuario](docs/GUIA-USUARIO.md)
- [Documento técnico](docs/TECNICO.md)
- [Documento de desarrollo](docs/DESARROLLO.md)

Pruebas: `php tests/run.php gm-carritos`. Contrato: `php aifec contract:check gm-carritos`.
