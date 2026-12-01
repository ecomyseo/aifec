# PrestaShop sync: documento de desarrollo

## Piezas

| Fichero | Responsabilidad |
|---|---|
| `src/Source.php` | La tienda de origen: ajustes, conexión de solo lectura, qué está importado, nombre de la tienda |
| `src/StockSync.php` | Existencias y estado |
| `src/DataSync.php` | Precios y datos de los productos que ya están, por firma de cambio; escribe con `data_only` (sin textos) |
| `src/NewProducts.php` | Productos y combinaciones nuevos, con el lector y los escritores del importador |
| `src/Tidy.php` | Categoría portada, enlaces y nombre del origen |
| `src/Texts.php` | Cola y reescritura con IA |
| `src/Orders.php` | Bandeja de salida y envío firmado |
| `src/Lock.php` | Un trabajo, una pasada a la vez (el programador de tareas no lo garantiza) |
| `hooks.php` | `order.paid`, `order.cancelled` y `order.refunded` (solo la devolución total, `payment_status` = `refunded`): solo apuntan; dentro del aviso no se llama a ningún servidor |

## Reglas que no se pueden romper

- **El plugin no escribe tablas del catálogo.** Lo hace `Aifec\Modules\Catalog\Maintenance` (`productTexts`, `categoryTexts`, `promoteChildren`). La comprobación del contrato (C1) lo detecta.
- **Ningún `->t('literal')`.** El comprobador de traducciones lo toma por un texto de la interfaz; los nombres de tabla del origen se piden con `Source::table($db, 'nombre')`.
- La ayuda de los ajustes se traduce **línea a línea**: una clave de `lang/es.php` por línea.
- La clave de lo importado la da el lector de la importación (`Source::sourceKey()`), no `ImportService::sourceKey()`: los formatos no coinciden y con la segunda no se reconoce nada.
- No recorrer pedidos antiguos para enviar nada. Lo que no entre en 24 horas caduca.

## Pruebas

```
php tests/run.php PrestashopSync
```

La última prueba pasa el contrato completo del plugin (incluida la activación en un sitio desechable) y el comprobador de traducciones. Activar el plugin en ese sitio exige que antes se activen los módulos que requiere (`DynamicChecks::enableRequired`).

## Ampliarlo

- Para otra tienda de origen no hace falta tocar código: base de datos, prefijo, número de tienda, dirección y, si cambia, `prestashop_sync.order_url`. El dominio al que se envían pedidos tiene que estar en `contract.hosts` de `plugin.json`.
- El módulo receptor para PrestaShop es `ecom_aifecpedidos`; cualquier cambio en el cuerpo de `Orders::payload()` hay que reflejarlo allí.
