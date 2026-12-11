# SEO IA Connect: documentación de desarrollo

## Origen del protocolo

La referencia es el servidor de Sistema SEO IA (`ApiController.php`, `SeoSigner.php`, `SeoCatalogo.php`). Los modelos de conector son el de WordPress (catálogo, firma y cambios) y el de PrestaShop (ventas, que el de WordPress no tiene). Si el servidor cambia, se cambia el plugin.

## Decisiones

- **La tienda tira.** La plataforma no manda datos: como mucho avisa, y la tienda pregunta.
- **Los permisos solo viven en la tienda.**
- **Sin servicio de escritura, campo bloqueado.** Para abrir un campo nuevo: que AIFEC ofrezca el servicio, ponerlo a `true` en `Config::FIELDS`, leerlo, validarlo y escribirlo en `Fields.php`, y añadir su prueba.
- **Histórico de ventas de 12 meses.** Solo para estos totales sin datos personales.

## Pruebas

Desde la raíz de un AIFEC actualizado, con PHP 8.3:

```
php -d memory_limit=3G tests/run.php plugins/seo-ia-connect
```

| Fichero | Qué cubre |
|---|---|
| `SeoSignerTest.php` | Vector fijo igual al del conector de WordPress y clave de conexión |
| `SeoSyncTest.php` | Envío, cursor, cola, saltados y respuestas no firmadas |
| `SeoApplyTest.php` | Cada motivo de rechazo, aplicación y deshacer |
| `SeoSalesTest.php` | Totales y ausencia de datos personales |
| `SeoPingTest.php` | Firma, nonce y freno |
| `SeoPanelTest.php` | Panel, permisos y contrato |

### Trampas

- La pasarela de pruebas `gw` está en modo test: sus pedidos llevan `test = 1` y no cuentan como venta. La prueba de ventas lo corrige a mano.
- El validador del contrato no detecta un host escrito sin declarar; lo comprueba la propia prueba del panel.

## Pendiente fuera del plugin

- Probarlo contra la plataforma con la clave de un sitio de pruebas.
- Revisar el panel en un navegador, también en móvil.
- La plataforma debe servir la descarga como `ecom_seoconnect_aifec`.
