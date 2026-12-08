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

Condicion aparte, solo con `--condicion=ampliada` (no entra en `mezcla`): imagen **reescalada**, ver la seccion siguiente.

## Detalle fino: fotos ampliadas, reenviadas o pixeladas

La nitidez (varianza del Laplaciano) se mide sobre una miniatura de 800 px de lado largo. Una foto ampliada pierde
detalle, pero al reducirla a 800 px esa perdida desaparece (y los bordes de los bloques de una imagen pixelada hasta
suben la varianza), asi que una foto pixelada e ilegible salia "Foto buena". Casos reales: zoom digital, captura de
pantalla ampliada, imagen reenviada por mensajeria y reescalada, foto de baja resolucion "inflada".

**Metodo** (`CalidadFotoActa::metricasDetalle` y `TestigosCalidadFoto.metricasDetalle`, identicos; el cliente y el
servidor dan los mismos numeros, comprobado sobre 5 imagenes). Una sola pasada sobre un **recorte central de 512 px a
resolucion nativa**, llevado a la escala en que la app envia la foto (lado largo 3200 px: el servidor analiza la imagen
ya reducida, asi que una reduccion legitima no dispara la metrica). Con la luminancia, `E_d` = media del cuadrado de la
diferencia entre pixeles a `d` de distancia (horizontal y vertical juntas):

| Metrica | Que es | Para que sirve |
|---|---|---|
| `detalle_e1` | `E_1` (energia de bordes) | Si es casi 0 (hoja en blanco, flash) no se juzga |
| `detalle_r2` | `E_2 / E_1` | **Interpolacion suave**: sin detalle en el pixel mas fino `E_2` se dispara (nitida/escaner 1.9; x2 ~2.8; x3 ~3.3) |
| `detalle_r4` | `E_4 / E_1` | Grada la ampliacion suave (x2 ~5, x3 ~8, x4 ~9.7, x6 > 11); en bloques llega a ~3.5 (x3) y ~4.0 (x4 o mas) |
| `detalle_fino` | de los bordes (saltos >= 24 niveles, contiguos = uno), fraccion con otro borde a <= 2 px | **Pixelado en bloques**: ya no queda ningun borde fino (0.00-0.04 desde x4); escaner/foto nitida >= 0.13; desenfoque con ruido >= 0.45 |
| `detalle_bordes` | intervalos medidos | Exige >= 200 para fiarse de `detalle_fino` |
| `detalle_pr` | participacion del gradiente por columnas/filas (el mayor) | Los bordes de una imagen en bloques solo caen en la rejilla (< 0.4); escaner/foto >= 0.44 |

Por que dos mecanismos: una ampliacion **suave** se ve en `r2` (la energia cae en el pixel mas fino); una **pixelada** no,
porque sus bordes son escalones (`r2` = 2.0 igual que un escaneo nitido de 1 bit) y lo que la delata es que no quedan
bordes finos y estan alineados a una rejilla. La participacion (`pr`) evita acusar a un texto nitido de trazos gruesos
y bordes duros (las pruebas incluyen uno).

**Niveles** (umbrales `detalle_*` en `CalidadFotoActa::UMBRALES`, sobrescribibles en `config/calidad_foto.php`; viajan a la
PWA en `data-calidad-foto`). Motivo nuevo `ampliada`: "La foto tiene muy poca resolucion (parece ampliada o reenviada).
Toma la foto directamente con la camara, acercando el celular al acta, sin usar zoom."

- Suave: `e1 >= 5` y `r2 >= 2.6` -> `aviso`; con `r4 >= 8.8` (~x4 o mas) -> `mala` (rechazo; valvula tras 3 rechazos).
- Bloques: `e1 >= 50`, `bordes >= 200`, `pr <= 0.4`; `fino <= 0.06` y `r4 >= 3.7` -> `mala`; `fino <= 0.10` y `r4 >= 3.2` -> `aviso`.
- Regla intermedia (ampliacion con remuestreo, p. ej. `imagecopyresampled`): con `r2` suave, `fino <= 0.02`, `r4 >= 5.0`, `pr <= 0.5`, `bordes >= 200` y `e1 >= 50` -> `mala` (umbrales `detalle_mixto_fino_malo`, `detalle_mixto_r4_malo`, `detalle_mixto_pr_max`). Con esta regla, todo factor x4 o mayor de las tres familias (bloques 25/25, suave 25/25, remuestreo 17/17 por factor x4, x6 y x10) sale `mala`; los 150 escaneos siguen en 150 ok y el sintetico celular en 32/6/12. Bloques x2 sigue sin detectarse (indistinguible de un escaneo nitido).

**Validacion** (banco escaneado = `e14` + `e14-ciego` + `e14-control`; `ampliada` = 25 actas distintas, repartidas por
corporacion, `--cada=2`, JPEG 60-85; `resampled` = 17 actas, ampliacion con `imagecopyresampled`, la reproduccion original del
problema):

| Conjunto | Antes (sin la metrica) | Despues |
|---|---|---|
| Escaneos reales, 150 (50 + 50 + 50) | 150 ok | 150 ok (0 avisos, 0 rechazos) |
| Sintetico tipo celular, 50 | 32 ok, 6 aviso, 12 mala (borrosa/oscura) | identico: 32 / 6 / 12, sin motivos nuevos |

| Ampliada (25 actas c/u) | Antes: ok / aviso / mala | Despues: ok / aviso / mala |
|---|---|---|
| bloques x2 | 25 / 0 / 0 | 25 / 0 / 0 (**no se detecta**: indistinguible de un escaneo nitido) |
| bloques x3 | 25 / 0 / 0 | 0 / 25 / 0 |
| bloques x4 | 25 / 0 / 0 | 0 / 1 / 24 |
| bloques x6 | 25 / 0 / 0 | 0 / 0 / 25 |
| bloques x10 | 25 / 0 / 0 | 0 / 0 / 25 |
| suave x2 | 25 / 0 / 0 | 0 / 25 / 0 |
| suave x3 | 25 / 0 / 0 | 0 / 25 / 0 |
| suave x4 | 25 / 0 / 0 | 0 / 0 / 25 |
| suave x6 | 25 / 0 / 0 | 0 / 0 / 25 |
| suave x10 | 14 / 11 / 0 | 0 / 0 / 25 |

| `imagecopyresampled` (17 actas c/u) | Antes | Despues |
|---|---|---|
| x2 | 17 / 0 / 0 | 16 / 1 / 0 |
| x3 | 17 / 0 / 0 | 7 / 10 / 0 |
| x4 | 17 / 0 / 0 | 0 / 2 / 15 |
| x6 | 17 / 0 / 0 | 0 / 5 / 12 |
| x10 | 17 / 0 / 0 | 0 / 3 / 14 |

Rangos medidos (min / mediana / max): escaner `r2` 1.88/1.92/1.96, `r4` 2.3/2.5/2.9, `fino` 0.13/0.27/0.34, `pr` 0.44/0.49/0.66;
sintetico celular (con ruido y JPEG 70) `r2` 1.46-2.21, `fino` 0.04-0.64 (los de `fino` bajo tienen `e1 < 20` o `r4` < 1.6, fuera
de la regla); bloques x4 o mas `r2` 1.93-2.01, `r4` 3.85-4.04, `fino` 0-0.04, `pr` 0.10-0.28; suave x4 `r2` 3.30-3.45, `r4` 9.1-10.1.

**Limitaciones** (no hay todavia fotos reales de celular en este banco):

- Una foto real **desenfocada o con poco enfoque nativo** tiene la misma firma que una ampliada x2 (misma informacion util):
  puede salir `aviso` por `ampliada`. Ocho imagenes "nitidas" sinteticas de camara (4 escenas de texto vectorial, de 2400x3200 a 3456x4608, con un
  desenfoque optico de 3x3, a su tamano y reducidas a 3200 px, con ruido) dieron `r2` 2.7-2.9: 8 de 8 `aviso`, ninguna `mala`.
  Un aviso no bloquea; la regla de `mala` (r4 >= 8.8, o bloques sin bordes finos) exige evidencia mucho mas fuerte.
  Hay que verificar con fotos reales y, si hace falta, subir `detalle_suave_r2` en `config/calidad_foto.php` (sin tocar el JS).
- El ruido de sensor o la recompresion posterior bajan `r2` y `r4`: pueden esconder una ampliacion (falso negativo), no inventarla.
- Una ampliacion por bloques de x2 no se distingue de un escaneo nitido de 1 bit (`r4` 2.9-3.5, solape con el escaner): se omite.
- El servidor mide el JPEG que recibe; el telefono mide el lienzo antes de comprimir. Con calidad JPEG alta la diferencia es
  pequena, pero no cero; las decisiones de rechazo las toma el telefono, y el servidor registra su propio resultado.
- Costo: ~10 ms en JavaScript (512 x 512) y ~320 ms por foto en PHP/GD (el analisis completo pasa de ~360 a ~680 ms).

Generar el conjunto de ampliaciones y medirlo:

```bash
php scripts/degradar-banco-e14.php --condicion=ampliada --origen=tests/fixtures/e14 --cada=2 --salida=tmp/ampliadas
php scripts/calidad-banco-fotos.php --directorio=tmp/ampliadas      # nivel por condicion (ampliada_bloques_x4, ampliada_suave_x3, ...)
```
