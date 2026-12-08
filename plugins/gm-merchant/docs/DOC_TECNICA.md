# GM Google Merchant Center — Documentación técnica

## Piezas

| Fichero | Función |
|---|---|
| `hooks.php` | Servicio `gm.merchant` y filtro `feed.item` (solo la clave `google`) |
| `src/Mapping.php` | Tabla `gm_merchant_categories`, herencia y exclusión |
| `src/FeedFilter.php` | Categoría, talla, color, género y edad de cada elemento |
| `src/AutoMap.php` | Asociación con IA (dos pasos) o por nombre |
| `src/Taxonomy.php` | Lista de Google `data/taxonomy.es-ES.txt` (versión 2021-09-21) |
| `src/AdminController.php` | Pantalla `/admin/gm-merchant` |
| `jobs.php` | Tarea `gm_merchant.map` y cron diario a las 03:10 |
| `cli.php` | Órdenes `merchant:*` |

El fichero `/feeds/google.xml` lo escribe el módulo `semantic` del núcleo; el plugin no genera otro.

## Tabla `gm_merchant_categories`

`category_id` (única), `google_id`, `excluded`, `source` (`ai`, `auto`, `manual`, `none`), `updated_at`.

## Consola

```
php aifec merchant:map [--again]
php aifec merchant:report
php aifec merchant:set <categoría> <categoría de Google|0> [--exclude]
php aifec merchant:feed
```

## Permisos

`gm-merchant.view` y `gm-merchant.manage`.

## Datos que salen de la tienda

A la IA configurada en la tienda se envían nombres de categorías y hasta cuatro nombres de producto de cada una. Ningún dato
personal.
