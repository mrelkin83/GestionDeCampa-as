# Banco de fotos de celular del E-14

La precision de la lectura con IA se midio con **escaneos** de la Registraduria (PNG de 1 bit, banco
`tests/fixtures/e14-ciego`). El dia D los testigos fotografian el E-14 **original** con el celular, en la mesa,
con luz mala y prisa. Este banco mide la lectura (y el control de calidad de la app) con fotos de ese tipo.

Las fotos reales de actas son datos sensibles: **no se versionan** (`.gitignore` ignora toda esta carpeta menos
este README). Los `.esperado.json` que se copian aqui tampoco se versionan: se regeneran con el script.

## 1. Preparar el material (una vez)

1. Elegir ~50 actas del banco `tests/fixtures/e14-ciego` (PNG + `.esperado.json`). Conviene repartirlas entre
   corporaciones (alcaldia, concejo, gobernacion, asamblea) y que incluyan casillas manuscritas dificiles.
2. Imprimir cada PNG **sin recortar**, al ancho de una hoja carta/oficio (el E-14 es una tira vertical alta;
   en una sola cara, a escala 100 %, papel blanco comun, impresora laser o de tinta en calidad normal).
3. Rotular a lapiz, en el reverso, el nombre del archivo original (`alc-40-001-01-01-016`).

## 2. Tomar las fotos

Con **2 o 3 celulares distintos** (ideal: uno de gama baja, uno medio y uno alto; los que de verdad usaran los
testigos). Una foto por acta, celular y condicion; todas con la app de camara normal (sin filtros ni modo
retrato), **foto original, sin editar ni recomprimir** (enviarlas por cable o por Drive "tamano original", no por
WhatsApp, que las recomprime y borra el EXIF).

| Condicion (`<condicion>`) | Como tomarla |
|---|---|
| `buena` | Luz de dia o lampara, de frente, acta completa con las 4 esquinas visibles. |
| `sombra` | La sombra del celular o de la mano cubre parte de la hoja. |
| `inclinado` | Celular inclinado ~15 grados respecto a la hoja (perspectiva de trapecio). |
| `luzbaja` | Poca luz (cuarto con una sola lampara lejana, o de noche), sin flash. |
| `flash` | Con flash encendido (aparece el reflejo en el papel). |

Opcional: `movida` (moviendo un poco el celular al disparar) y `lejos` (el acta ocupa solo la mitad del encuadre).

## 3. Nombre de cada foto

```
<nombre-original>__<celular>__<condicion>.jpg
```

Ejemplos: `alc-40-001-01-01-016__pixel7__sombra.jpg`, `con-40-001-01-02-005__galaxya14__flash.jpg`.

- `<nombre-original>` es el nombre del PNG del banco **sin extension**: de ahi sale el `.esperado.json`.
- `<celular>` y `<condicion>` son libres, en minusculas y **sin `__`** ni espacios.
- Se aceptan `.jpg`, `.jpeg`, `.png` y `.webp` (las fotos HEIC de iPhone: exportarlas a JPEG).

Copiar todas las fotos a `tests/fixtures/e14-celular/`.

## 4. Asociar cada foto con su `.esperado.json`

`scripts/evaluar-e14.php` busca el esperado cambiando la extension de la foto por `.esperado.json`; con la
convencion `__` ese archivo no existe todavia. Este script lo copia con el nombre correcto y avisa de las fotos
mal nombradas o sin acta en el banco:

```bash
php scripts/preparar-banco-celular.php                              # usa tests/fixtures/e14-ciego
php scripts/preparar-banco-celular.php --banco=tests/fixtures/e14   # otro banco de origen
```

## 5. Medir la calidad de las fotos (sin costo, sin IA)

Distribucion ok / aviso / mala con el mismo analizador que usa el servidor, y por condicion:

```bash
php scripts/calidad-banco-fotos.php --directorio=tests/fixtures/e14-celular --detalle
```

Que mirar: las fotos `buena` **no** deben salir `mala` (si salen, el umbral rechazaria a testigos que lo hicieron
bien: subir el umbral correspondiente en `config/calidad_foto.php`); las `luzbaja`, `movida` y `lejos` pueden salir
`aviso`; las que de verdad son ilegibles deben salir `mala`. Cada umbral esta documentado en
`App\Services\E14\CalidadFotoActa::UMBRALES` (y su gemelo en `assets/js/testigos-calidad-foto.js`).

## 6. Medir la lectura con IA

```bash
php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular --simulado                       # sin costo: valida el banco
php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular --confirmar-costo --modelo=claude-sonnet-5-5
php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular --confirmar-costo --guardar-lecturas=tmp/lecturas-celular
php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular --desde-lecturas=tmp/lecturas-celular   # re-evalua sin llamar a la API
```

Comparar con el resultado del banco escaneado: la caida de precision por condicion dice si hace falta mejorar
el preprocesado de la foto (p. ej. normalizar contraste antes de enviarla a la IA) o subir la resolucion de captura.
Las lecturas con `--confirmar-costo` **cuestan dinero**: pedir autorizacion antes.

## Mientras no haya fotos reales: banco sintetico

`scripts/degradar-banco-e14.php` genera una aproximacion "tipo celular" de un banco escaneado (fondo de mesa,
rotacion y perspectiva leves, sombra en gradiente, desenfoque, ruido de sensor, JPEG calidad 70; determinista segun
`--semilla`). Es solo una aproximacion para calibrar, no reemplaza a las fotos reales.

```bash
php scripts/degradar-banco-e14.php                       # tests/fixtures/e14-ciego -> tests/fixtures/e14-celular-sintetico
php scripts/degradar-banco-e14.php --condicion=sombra --limite=10 --salida=tmp/sombra
php scripts/calidad-banco-fotos.php --directorio=tests/fixtures/e14-celular-sintetico
php scripts/evaluar-e14.php --directorio=tests/fixtures/e14-celular-sintetico --simulado
```

Condiciones: `buena`, `sombra`, `luz_baja`, `inclinado`, `desenfoque`, `flash`, y las dos extremas
`muy_oscura` y `muy_borrosa` (que **deben** salir `mala`). Las fotos generadas no se versionan.
