# GM Google Merchant Center — Notas de desarrollo

## Decisiones

- Se completa el feed del núcleo con `feed.item` en vez de generar un segundo fichero: precios, existencias y variantes se
  calculan en un solo sitio. Devolver `[]` en el filtro quita el elemento.
- La IA elige primero la rama (dos niveles de la lista) y después la categoría dentro de ella. Un identificador que no estaba
  entre los candidatos se descarta y queda la rama.
- Lo que no se encuentra se guarda como `none` para no preguntarlo cada noche. `--again` lo vuelve a intentar.
- Lo guardado como `manual` no lo toca ninguna asociación automática.
- Los códigos de atributo que se reconocen como talla, color o género no llevan tildes: son identificadores
  (`talla`, `numero`, `genero`…).

## Pruebas

```
php tests/run.php GmMerchant
```

Cubren la lista de Google, los dos pasos de la IA, la herencia, la exclusión, los campos del feed, la pantalla y que todo lo
importado exista.

## Actualizar la lista de Google

Sustituir `data/taxonomy.es-ES.txt` por
`https://www.google.com/basepages/producttype/taxonomy-with-ids.es-ES.txt`. Los identificadores no cambian entre versiones.
