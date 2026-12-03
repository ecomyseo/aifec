# GM abandoned carts: documento de desarrollo

## Estructura

```
plugin.json          manifiesto y contrato
hooks.php            ganchos y hueco de la caja
routes.php           rutas públicas y del panel
jobs.php             tareas programadas
settings.php         pantalla de ajustes
admin.php            permisos y menú
emails.php           plantillas de correo
migrations/          tablas
lang/es.php          traducciones
src/                 clases (espacio Gm\Carritos)
views/               correos (10 diseños), páginas públicas y panel
assets/              admin.js y checkout.js
tests/               GmCarritosTest.php
```

## Clases

| Clase | Responsabilidad |
|---|---|
| `Config` | Ajustes, valores de serie y la marca de encendido |
| `Tasks` | Entradas de las tareas programadas |
| `Carts` | Anotar, refrescar y cerrar carritos |
| `Sequence` | Programar, enviar, importar, marcar pedidos y limpiar |
| `Schedule` | Horario, festivos y zona horaria del sitio |
| `Permissions` | Correo, teléfono, bajas y consentimientos |
| `Mails` | Composición, diseño automático, vista previa y pruebas |
| `Content` | Textos por idioma, preguntas frecuentes e IA |
| `GenericCopy` | Textos de serie en es, en, fr, it, de, pt y ca |
| `Whatsapp` | Cliente de mensajero y reglas del canal |
| `Winback` | Reactivación |
| `Links` | Enlaces firmados |
| `Checkout` | Casilla de la caja |
| `Privacy` | Copia y borrado de datos |
| `Activity` | Registro del plugin, sin datos personales |
| `Labels`, `AdminController`, `FrontController` | Rótulos y pantallas |

## Recorrido de un carrito

1. `Carts::scan` anota el carrito (o lo hace la casilla de la caja, o la importación manual).
2. Tras 8 horas sin moverse, `Sequence::scheduleAll` crea las etapas en `gm_carritos_sends`. Solo se persigue el carrito más reciente de cada dirección.
3. `Sequence::dispatch` reclama lo vencido, comprueba horario, actividad, permiso, bajas y pedidos, y envía.
4. `Whatsapp::afterEmail` manda el mensaje de la etapa elegida.
5. El pedido llama a `Sequence::markOrdered`; solo cuenta como recuperado si hubo apertura o clic. Los pedidos de prueba suman importe cero.

## Reglas al tocarlo

- Ninguna consulta nueva puede disparar un envío a partir de datos de más de 24 horas ni anteriores al encendido.
- Las clases de los módulos de AIFEC son `Aifec\Modules\<Módulo>\…`. Un `use` mal escrito pasa `php -l` y el contrato; lo caza la prueba «todo lo que el plugin importa existe».
- Un fallo al anotar se apunta en el registro y no se propaga: las pruebas de los caminos correctos exigen cero errores apuntados.
- La IA nunca puede añadir promesas; ver la lista prohibida de `Content`.
- Los textos nuevos del panel van en inglés con `t()` y se traducen en `lang/es.php`.

## Comprobaciones

```
php tests/run.php gm-carritos
php aifec contract:check gm-carritos
php aifec i18n:check plugins/gm-carritos
```

Las pruebas fijan el reloj, usan el transporte de correo en memoria, un pago que no es de prueba y un mensajero simulado: no sale nada a internet.

## Añadir una etapa o un diseño

- **Etapa**: `Config::STEPS`, su ajuste `stage_N` en `Config::DEFAULTS` y `settings.php`, la opción de `wa_step`, sus textos en `GenericCopy` y su rótulo en `Labels::stages()`.
- **Diseño**: el código en `Config::DESIGNS`, su vista en `views/emails/designs/` y, si debe elegirse solo, la regla en `Mails::design()`.
