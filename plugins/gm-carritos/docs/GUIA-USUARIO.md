# Carritos abandonados: guía de usuario

Este plugin escribe a quien dejó una compra a medias para que pueda terminarla. Está en el panel, dentro de **Ventas**.

## 1. Puesta en marcha

1. Activa el plugin **GM abandoned carts** en la lista de plugins.
2. Entra en **Legal y permisos**, revisa los textos y copia el aviso en tu política de privacidad.
3. Comprueba los ajustes de correo de la tienda. De fábrica los correos quedan **retenidos**: mientras sea así, los recordatorios esperan en la cola y el resumen del plugin lo avisa.
4. Comprueba que el cron de la tienda está en marcha. Sin él no se envía nada.
5. Si quieres ensayar, activa el **modo de prueba** y pon tu dirección: todos los correos van a ella y no sale ningún WhatsApp.
6. En **Ajustes**, pestaña General, enciende **Recuperar carritos abandonados**.

Al encenderlo no se escribe a nadie por lo que dejó antes: solo cuentan los carritos que se muevan desde ese momento.

## 2. A quién se escribe

Se anota un carrito cuando se conoce el correo del comprador: porque ha iniciado sesión, porque lo ha escrito en la caja o porque ha marcado la casilla del recordatorio.

Que esté anotado no basta para escribirle. En **Legal y permisos** decides qué permisos valen:

| Permiso | De fábrica |
|---|---|
| Clientes que aceptan recibir novedades | Encendido |
| Quien marca la casilla de la caja | Encendido |
| Interés legítimo (a todo el que dejó su correo) | Apagado |

La casilla de la caja nunca impide comprar. Antes de encender el interés legítimo, consúltalo con quien lleve la protección de datos de tu empresa.

Nunca se escribe a quien se ha dado de baja, a quien ha hecho un pedido en los últimos 30 días ni por un carrito vacío o ya comprado.

## 3. Cuándo salen los recordatorios

- Cuatro avisos: a las **8, 24, 48 y 72 horas** de la última actividad en el carrito. Cada uno se puede apagar.
- Solo entre las **8 y las 21 h** (se puede cambiar) y nunca en los días festivos de la lista, ni en Viernes Santo, Domingo de Pascua o Lunes de Pascua.
- Si el carrito se dejó después de la hora de cierre, el aviso de las 8 horas se retrasa a las 16 horas.
- Si el comprador está tocando el carrito en ese momento, el envío espera.
- Un aviso que se haya retrasado más de 12 horas ya no se manda.
- En cuanto hace el pedido, se anula lo que quedara pendiente.

## 4. Textos y diseños

En **Textos y diseños** eliges el idioma, escribes el asunto, el título, el texto y el botón de cada etapa, y eliges uno de los diez diseños o el modo **automático**, que escoge según el carrito. La vista previa enseña el correo mientras escribes y puedes mandarte una prueba.

Cada etapa admite **preguntas frecuentes** (envío, devoluciones, pago…), que se añaden al final del correo.

Si la tienda tiene configurada la IA, puede redactar cada correo partiendo de tus textos. Si el resultado promete algo que tú no has escrito (un descuento, un regalo, un envío gratis), se descarta y sale el tuyo.

## 5. WhatsApp

1. En **Ajustes**, pestaña WhatsApp, pega la clave de `mensajero.gmartos.es`.
2. Enciende el envío y elige la etapa a la que acompaña (de fábrica, la de 24 horas).
3. Pruébalo desde el **Resumen**, en «Probar WhatsApp».

Solo sale un mensaje por carrito, después del correo de esa etapa, y de fábrica solo a quien ha marcado la casilla de WhatsApp en la caja.

## 6. Reactivación de clientes

Un único correo a quien aceptó recibir novedades y no ha vuelto a comprar pasados los días que fijes (60 de fábrica). Solo cuenta desde los pedidos pagados **después** de encenderlo; a nadie se le repite antes de 90 días.

## 7. El panel

| Pantalla | Para qué |
|---|---|
| Resumen | Carritos, recuperados, importe recuperado, correos y clics. Importar las últimas 24 horas y probar WhatsApp |
| Carritos | Ver cada carrito, ponerlo al día, mandar un recordatorio a mano y borrar los que no valen nada |
| Recordatorios | Cada envío programado, enviado, saltado o fallido, con su motivo |
| Reactivación | La lista de correos de reactivación |
| Textos y diseños | Plantillas, preguntas, vista previa y prueba |
| Legal y permisos | Qué permisos valen y los textos legales |
| Registro | Lo que ha ido pasando y los errores |
| Ayuda | Resumen de funcionamiento |

**Importar las últimas 24 horas** recoge los carritos sin terminar de clientes registrados. Las etapas cuya hora ya ha pasado no se envían.

Un carrito cuenta como **recuperado** cuando hay pedido y el comprador había abierto o pulsado un recordatorio. Las aperturas solo se miden si las activas en los ajustes (y entonces dilo en tu política de privacidad).

## 8. Si no sale nada

1. ¿Está encendido en los ajustes?
2. ¿Los correos de la tienda están en modo de envío real?
3. ¿Corre el cron? Míralo en «Tareas programadas».
4. ¿Tiene permiso ese comprador? El motivo aparece en **Recordatorios**.
5. ¿Es hora y día de envío?
