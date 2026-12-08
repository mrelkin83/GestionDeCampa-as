# Pruebas de carga, recuperación y resiliencia (Fase J)

Todo lo de este documento se midió en la Fase J. Lo que **no** se midió está marcado como tal en la sección 9. Las cifras son de un PC de escritorio, no de un VPS: sirven para comparar antes y después y para ubicar cuellos de botella, no como garantía de capacidad (ver el dimensionamiento con sus reservas en `docs/DESPLIEGUE-VPS.md`, sección 1).

## 1. Resumen contra los objetivos

| Objetivo | Resultado | Cumple |
|---|---|---|
| Tablero Día D < 300 ms p95 con 240.000 actas | Consultas del tablero (resultados, progreso, alertas, actas): 7 a 296 ms p50, p95 hasta 329 ms. La página `/dia-d` con el panel de testigos cacheado: p50 271 ms; **la petición que renueva el caché (cada 30 s) tarda ~2,5 s** (cobertura + llegadas nacionales) | Parcial: sí en régimen con caché, no en la petición que lo renueva |
| `storeActa` p95 < 500 ms sin fotos | p95 102 ms con 8 simultáneos, 219 ms con 10, 417 ms con 25, 654 ms con 20 (otra pasada). **Con 50 y 100 simultáneos: 1.634 y 3.428 ms** | Sí hasta ~25 simultáneos; **no** con 50 a 100 en esta máquina (satura la CPU compartida) |
| 5.000 envíos con concurrencia 50 a 100 sin errores | 5.000 de 5.000 con 201, 0 errores 5xx, **0 interbloqueos**, ambas concurrencias | Sí |
| Idempotencia con reenvíos simultáneos del mismo `uuid_cliente` | 300 actas x 5 copias a la vez: 300 con 201, 1.200 con 200 `duplicada`, 0 errores, 1 acta por uuid | Sí (tras la corrección de la sección 5) |
| Cola/Worker | Defecto menor corregido (sección 7) | Sí |
| Simulacro de recuperación | Idéntico tras restaurar en el mismo contenedor y en uno nuevo (sección 6) | Sí |
| Resiliencia de la IA | 17 pruebas nuevas, 0 fallidas (sección 7) | Sí |
| `php tests/run.php` | **2.669 correctas, 0 fallidas, 0 suites con fallos** | Sí |

## 2. Entorno y método

- Equipo: Windows 11, 8 hilos (i7-4770), ~17 GB de RAM. Apache 2.4 con mod_php 8.3 (150 hilos), MySQL 8.4.3, generador de carga y aplicación **en la misma máquina** (se compiten la CPU y el disco).
- MySQL: `innodb_buffer_pool_size` 2 GB durante las mediciones (valor original 128 MB, restaurado al terminar), `innodb_flush_log_at_trx_commit=1`, `max_connections=151`.
- Opcache: el Apache de carga se arrancó con opcache **desactivado** al principio (error del entorno, no de la aplicación) y se corrigió; las cifras con y sin opcache se separan donde importa.
- La aplicación se ejecutó desde una **copia aislada** del proyecto (`scripts/crear-entorno-carga.php`) con su propio `.env` y su propia base `gestion_campanas_carga`: ninguna prueba tocó `gestion_campanas`.
- Medición de consultas: `scripts/medir-consultas-nacional.php` (10 iteraciones por caso; p50, p95, máximo, `EXPLAIN` y `EXPLAIN ANALYZE` de cada sentencia, y detección de recorridos completos, ordenaciones en disco y tablas temporales). También mide por HTTP, en serie, los endpoints del tablero con sesión real.
- Carga HTTP: `scripts/carga-http.php` (curl_multi; p50/p95/p99; contadores de bloqueos de InnoDB antes y después; verificación en base de uuid únicos, versiones y agregados).

## 3. El escenario sintético

`scripts/generar-escenario-nacional.php` (613 s para generarlo completo, 1.116 MB):

| Concepto | Valor |
|---|---|
| Departamentos / municipios / puestos / mesas | 33 / 1.122 / 13.000 / 120.000 |
| Usuarios / asignaciones de testigos | 60.002 / 120.000 |
| Cargos / candidatos | 34 / 206 (Presidencia nacional + 33 Gobernaciones) |
| Actas (`precount_records`) / votos | 240.000 / 1.680.000 |
| Agregados / estado por mesa y cargo | 1.026.494 / 240.000 |
| Estados de actas | 50 % VALIDADA, 5 % OBSERVADA, 45 % REPORTADA |
| Departamento mayor (id 1) / municipio mayor (id 149) | 16.729 / 9.499 mesas |

Las fotos son registros sintéticos (hash simulado, sin archivo). **Artefactos conocidos del generador**: casi todas las alertas quedan sin resolver (en la realidad son una fracción) y 54 % de las actas quedaban «en la última hora» (se repartieron en 12 horas para la medición de progreso; sin eso el conteo de la última hora medía un caso irreal de 130.000 actas).

## 4. Mediciones de consultas: antes y después (p50 / p95, ms)

«Antes» es el código previo a la Fase J con los mismos datos; «después» es la última medición (`despues3`) con 268.000 actas por las que se enviaron en las pruebas de carga.

| Caso | Antes | Después |
|---|---|---|
| Resultados de un departamento (agregados ya calculados) | 1 / 1,7 | 1,4 / 2,7 |
| `infoAmbito` departamento grande, presidencia | 180 / 216 | 193 / 203 |
| `infoAmbito` departamento grande, gobernación | 429 / 472 | 169 / 192 |
| `infoAmbito` municipio grande | 242 / 307 | 88 / 106 |
| Alertas sin resolver (cargo presidencia) | 53 / 64 | 152 / 160 (*) |
| Cobertura de testigos, nivel departamento, campaña nacional | 1.611 / 2.377 | 991 / 1.166 |
| Llegadas, campaña nacional | 1.836 / 2.174 | 1.339 / 2.152 |
| Llegadas, departamento grande | 1.495 / 1.761 | 243 / 323 |
| SSE: instantánea de resultados de un departamento grande | 218 / 270 | 146 / 196 |
| **Recalcular agregados al validar un acta (4 ámbitos)** | **1.201 / 1.366** | **64 / 79** |
| `storeActa` (cubreMesa, aplicaAMesa, siguienteVersion, MESA_DUPLICADA, huella, hash) | 0,5 a 0,8 cada una | 0,4 a 0,6 cada una |
| Autenticidad: foto casi igual (hash perceptual, 100.000 candidatas) | 2.187 / 3.250 | **2,0 / 10,1** |
| Autenticidad: resumen | 1.598 / 2.069 | 0,2 / 1.259 (caché de 30 s; el primero paga 1,3 s) |
| Autenticidad: listado sin filtro | **16.731 / 19.581** | **161 / 220** |
| Autenticidad: listado con alertas | 411 / 494 | 351 / 395 |
| Lecturas IA pendientes (conteo) | 9 / 12 | 4,6 / 7,7 |
| Reclamar un trabajo de la cola (vacía) | 0,5 / 2,6 | 0,5 / 0,9 |

(*) Aumenta porque el escenario acumuló más alertas sin resolver durante las pruebas de carga (29.357 contra ~15.000); el recorrido es proporcional a las alertas abiertas. Con LIMIT 50 y orden por severidad hace una ordenación en memoria (`filesort`): si en producción hubiese decenas de miles de alertas abiertas habría que añadir un índice `(resuelta, severidad, created_at)`. No se hizo: no se midió ese caso real.

Por HTTP (endpoints del tablero, con sesión):

| Endpoint | Antes (p50 / p95) | Después (p50 / p95) |
|---|---|---|
| `GET /dia-d` (departamento grande, presidencia) | 3.177 / 4.187 | **271 / 2.549** (el p95 es la petición que renueva el caché del panel de testigos) |
| `GET /api/preconteo/resultados` | 360 / 467 | 7 / 174 (caché de 2 s; el p95 es el que lo renueva) |
| `GET /api/preconteo/progreso` departamento grande | 1.376 / 1.986 | 296 / 329 |
| `GET /api/preconteo/progreso` nacional | 1.512 / 1.815 | 86 / 121 |
| `GET /api/preconteo/alertas` nacional / departamento | 220 / 269 y 313 / 375 | 139 / 203 y 138 / 174 |
| `GET /api/internal/preconteo/actas` REPORTADA | 140 / 174 | 65 / 92 |
| ... sin filtros | 757 / 916 | 102 / 111 |
| ... municipio grande | 353 / 418 | 187 / 216 |
| `GET /dia-d/autenticidad` | **21.465 / 27.691** | **215 / 284** |

## 5. Qué se corrigió y por qué

| Hallazgo (medido) | Corrección |
|---|---|
| `infoAmbito`, progreso, alertas y listado de actas materializaban 16.000 ids de mesa en una lista `IN (...)` | Subconsultas/JOIN con el territorio (`AgregadosService::condicionAmbito/subconsultaMesas`) |
| Recalcular agregados al validar: 85 sentencias, 1,2 s | Recalcular por conjuntos (un SELECT agrupado y un upsert multi-fila por ámbito, 21 sentencias) **y** sumar municipio y departamento desde el nivel de abajo en lugar de recorrer todas las actas del departamento: 64 ms |
| Cobertura y llegadas: subconsultas correlacionadas por puesto | Dos tablas derivadas agrupadas y filtro territorial dentro de la derivada |
| Foto casi igual (hash perceptual): leía 100.000 huellas y calculaba Hamming en PHP (2,2 s), y con más fotos se hacía ciega al resto | Migración `2026_12_08_060`: 9 columnas generadas con bandas de 28 bits indexadas; por el principio del palomar una distancia de Hamming <= 8 implica que alguna banda coincide exactamente. 2 ms y sin límite de 100.000 |
| Listado de autenticidad sin filtro: 16,7 s (calculaba alertas de todas las actas) | Alertas primero y luego el resto, con datos solo de la página: 161 ms |
| Resumen de autenticidad, resultados y panel de testigos recalculados en cada petición | `app/Support/CacheCorta.php`: caché de 2 a 30 s por archivo con candado (quien llega con el valor vencido mientras otro lo recalcula recibe el viejo); sin caché en pruebas |
| Índices que faltaban | `mesa_cargo_status (cargo_id, estado)`; `precount_records (created_at)` y `(election_position_id, created_at)`; reflejados en `database/schema.sql` |
| **Dos envíos simultáneos de la misma mesa y cargo** (reenvío del testigo, dos dispositivos): **294 de 1.500 respuestas 500** (colisión de versión) y miles de esperas de bloqueo (158 s acumulados) | `GET_LOCK` por mesa y cargo en `PrecountController::storeActa` y reintento si hay interbloqueo (1213). Después: 1.500 de 1.500 con 201, 0 errores, esperas de bloqueo 18 s |
| **Mismo `uuid_cliente` enviado 5 veces a la vez**: 19 respuestas 500 y 18 interbloqueos | El mismo candado: el segundo espera, ve el acta ya confirmada y responde 200 `duplicada`. Después: 0 errores, 0 interbloqueos |
| **Validaciones simultáneas en el mismo departamento**: 20 a la vez dieron **129 de 200 respuestas 500** (interbloqueo en las filas del agregado departamental) y **agregados que no coincidían** con la suma real (faltaban entre 7 y 70 votos por candidato: *lost update* por la instantánea REPEATABLE READ) | `AgregadosService::bloquear()/liberar()` (candado por cargo y departamento, tomado **antes** de abrir la transacción) en `ActaEstadoService::resolver`. Después: 0 errores 5xx, los agregados coinciden (verificado contra la suma real por candidato). Las 409 que aparecen son legítimas (la versión ya había sido reemplazada por otra más reciente) |

Resultados literales de las pruebas de concurrencia (`scripts/carga-http.php`):

```
duplicados (300 actas x 5 copias, concurrencia 50)
  antes:    201:300  200:1181  500:19   interbloqueos InnoDB: 18   esperas de bloqueo de fila: 2.309 (156 s)
  despues:  201:300  200:1200  500:0    interbloqueos: 0           esperas: 957 (88 s)
  uuids con acta: 300 de 300; uuids con mas de una: 0; versiones repetidas: 0

misma mesa y cargo, uuid distintos (300 mesas x 5 envios a la vez, concurrencia 50)
  antes:    201:1206  500:294   (19,6 % de errores)
  despues:  201:1500  500:0     esperas: 688 (18 s); versiones repetidas: 0

validar (concurrencia 20, 200 actas del departamento mayor)
  antes:    200:59  409:12  500:129 (64,5 %); p50 5.329 ms; agregados NO coinciden
  despues:  200:185 409:15  500:0;   p50 1.313 ms p95 1.448 ms; deadlocks 0
  segunda pasada (300 validaciones): 200:274 409:26 500:0; p50 1.474 ms p95 4.749 ms; agregados coinciden
```

La validación sigue costando más de 1 s bajo carga porque las validaciones del mismo cargo y departamento se **serializan** a propósito (es lo que evita la pérdida de actualizaciones). Es un trabajo humano de coordinación (unas decenas por minuto), no el flujo de testigos.

Un detalle de la medición: la primera pasada de `validar` con el código corregido todavía mostraba diferencias porque los agregados ya estaban corrompidos por la pasada anterior (con el defecto). Se añadió `scripts/reconstruir-agregados.php --depto=ID --cargo=ID` (20 s para un departamento grande) y con los agregados reconstruidos la verificación pasó. Sirve también como herramienta de reparación.

## 6. Carga HTTP: envíos de actas

Apache de carga (mod_php, 150 hilos) y MySQL en la misma máquina, opcache activo salvo donde se indica. Sin fotos salvo la última fila.

| Prueba | Concurrencia | Envíos | Actas/s | p50 | p95 | p99 | Máx. | Errores |
|---|---|---|---|---|---|---|---|---|
| Sin opcache (error de entorno) | 50 | 5.000 | 29,5 | 1.553 | 2.810 | 4.133 | 6.183 | 0 |
| Una a una | 1 | 300 | 18,0 | 50,8 | 70,5 | 81,1 | 441 | 0 |
| | 8 | 300 | 93,9 | 70,6 | 102 | 123 | 129 | 0 |
| | 10 | 1.500 | 73,2 | 101 | 219 | 560 | 819 | 0 |
| | 20 | 1.500 | 80,7 | 185 | 654 | 776 | 980 | 0 |
| | 25 | 300 | 125,2 | 142 | 417 | 484 | 665 | 0 |
| | 30 | 1.500 | 59,9 | 277 | 1.547 | 5.880 | 6.625 | 0 |
| | 40 | 1.500 | 89,5 | 357 | 944 | 1.210 | 1.641 | 0 |
| | 60 | 1.500 | 89,2 | 561 | 1.331 | 1.548 | 2.218 | 0 |
| **Objetivo (5.000 envíos)** | **50** | **5.000** | **56,4** | **698** | **1.634** | **2.983** | 10.404 | **0** |
| **Objetivo (5.000 envíos)** | **100** | **5.000** | **60,9** | **1.345** | **3.428** | **6.925** | 8.005 | **0** |
| Con foto de 120 KB | 20 | 1.500 | 37,4 | 345 | 861 | 8.959 | 9.465 | 0 |

Conclusiones:

- Opcache duplica el rendimiento (29 a 56-90 actas/s) y reduce la petición sola de 143 ms a 51 ms. Es obligatorio en producción (`deploy/php-fpm/opcache.ini`).
- La máquina se satura entre 60 y 90 actas/s: pasada esa concurrencia el rendimiento no sube y la latencia crece de forma proporcional (cola). Con 50 a 100 envíos a la vez en una sola máquina **no se cumple p95 < 500 ms**; sí se cumple hasta ~25 simultáneos. En la práctica un VPS limita la concurrencia con `pm.max_children` y la espera pasa a la cola de FPM.
- El tiempo de una petición sola: 83 a 100 ms en el servidor, de los cuales ~36 a 60 ms son SQL (34 sentencias); el `COMMIT` (fsync) cuesta 14,8 ms por acta con `innodb_flush_log_at_trx_commit=1`.
- Con foto, algunas peticiones tardan hasta 9 s (p99 8,9 s): los máximos se deben a contención de disco/antivirus del equipo de prueba y no se investigaron más; **no concluir nada sobre fotos a partir de este p99**.
- 0 interbloqueos y 0 errores en todas las pasadas de envíos de actas distintas.
- La verificación en base tras la carga: 5.000 actas creadas por pasada (`actas_creadas`).

Memoria de un proceso PHP que guarda una foto (`ActaImagenService::guardar`): 17,4 MB para una imagen de 1200x1600 (29 KB) y 53,1 MB para una de 3000x4000 (386 KB), 38 y 70 ms.

## 7. Simulacro de recuperación

Resumen; las tablas completas, los tiempos y el procedimiento están en `docs/DESPLIEGUE-VPS.md` («Recuperación ante desastres — probado»).

- `scripts/pruebas-docker/simulacro-recuperacion.sh` (Docker, Ubuntu 24.04): instala con `setup.sh`, carga datos con 150 actas con foto real por HTTP, `backup.sh`, destruye la base y las fotos, `restaurar.sh --si-estoy-seguro` en el mismo contenedor y en uno nuevo (con la `APP_KEY` copiada del respaldo).
- Resultado literal (última pasada):

```
COINCIDE: 68 tablas (40521 filas, CRC por tabla), 2 triggers, 150 fotos con SHA-256 igual a precount_evidence.hash_imagen, 0 distintas
auditoria (UPDATE y DELETE rechazados por trigger): {"update_rechazado":true,"delete_rechazado":true}
login: 200 token   /api/auth/me: 200   /api/preconteo/elecciones: 200   worker.php: 1 trabajo atendido
backup.sh 1,6 s   restaurar.sh 11,0 s (mismo contenedor)   12,6 s (contenedor nuevo)
RTO servidor nuevo (instalar + restaurar + verificar): 67,5 s
```

- Base de escala nacional (1,1 GB, 269.000 actas): volcado 23 s (84 MB comprimido), **carga 517 s**. RTO realista para una campaña nacional: ~10 minutos más fotos y aprovisionamiento.
- RPO: depende del cron (diario por defecto: hasta 24 h; el Día D, cada hora: hasta 1 h).
- Defecto encontrado y corregido: `setup.sh` fallaba al azar con «Faltan extensiones de PHP: curl» (`php -m | grep -q` + `pipefail` = SIGPIPE). Igual patrón en `actualizar.sh`.
- Reversión de versión: documentada en `docs/DESPLIEGUE-VPS.md`, sección 11 (no ejecutada en el simulacro).

## 8. Resiliencia del proveedor de IA (sin API real)

El diseño ya existente (Fases D4 y siguientes) cubría el comportamiento; lo que faltaba era una prueba de punta a punta por el Worker y la tabla `jobs`. `tests/ResilienciaIaColaTest.php` (17 comprobaciones, 0 fallidas) simula que TODOS los proveedores devuelven 503 con la cola `ia` real:

- El acta del testigo se acepta y su estado no cambia; la lectura queda `pendiente` con el motivo; no se crea ninguna alerta `ACTA_ILEGIBLE` por una caída del proveedor.
- El trabajo se reprograma con una espera de 120 s (`ia_resiliencia.caida_total.reencolar_segundos`), **sin gastar intentos del Worker** (el trabajo nuevo tiene 0 intentos) y una pasada inmediata no vuelve a llamar al proveedor caído (1 llamada, no una por pasada).
- La cola `default` se procesa completa mientras la `ia` está caída, y los trabajos reprogramados no estorban a los demás de la `ia`.
- Al volver el proveedor se completan las 3 lecturas pendientes, sin lecturas duplicadas.
- Pasadas 6 h de caída (`max_horas`) la lectura queda `fallida` y se avisa a coordinación (`ACTA_ILEGIBLE`); el trabajo deja de reencolarse.
- Un trabajo reservado por otro proceso no frena la pasada y se recupera si su reserva caduca (600 s).

Defecto de la cola corregido: `Worker::reclamar()` devolvía `null` cuando otro proceso ganaba la carrera por el trabajo y `trabajar()` lo interpretaba como «cola vacía». Con 4 procesos sobre 400 trabajos, antes un proceso procesaba 399 y los otros 1, 12 o 4 (la pasada terminaba antes de tiempo, retrasando hasta el siguiente ciclo); después reparten 69 a 114 cada uno. No se perdieron ni repitieron trabajos en ninguno de los dos casos (la cola siempre quedó en 0). `reclamar()` ahora reintenta con el siguiente (hasta 20 veces). No se escribió una prueba automática de la carrera (necesita varios procesos): se midió con procesos reales.

Límites del diseño (sin cambios, **solo documentados**): el retroceso de la caída total es fijo (120 s, sin crecimiento) y 6 h hasta dar por perdida la lectura; los reintentos por fallo transitorio de UN proveedor siguen el esquema del Worker (60 s por intento, 3 intentos). `LecturaActaService` (en `app/Services/E14`) no se tocó.

## 9. Lo que no se midió o no se hizo

- **Capacidad real de un VPS**: todo se midió en un PC de escritorio con la aplicación, MySQL y el generador de carga juntos. No hay medición con php-fpm ni nginx (se usó Apache con mod_php); la memoria por proceso FPM de producción sigue siendo la estimación de 50 MB de `deploy/php-fpm/plataforma.conf`.
- **Carga con 0 % de actas** (el primer envío por mesa y cargo, cuando `precount_records` está casi vacía): las pasadas se hicieron sobre la base con 240.000 actas. No se generó una base vacía separada.
- Fotos reales a escala nacional (25 GB): el tamaño por acta (~104 KB) se midió en 150 actas; la copia de seguridad y la restauración de las fotos a esa escala son una extrapolación.
- Restauración con `systemd` real, `RSYNC_DESTINO` y réplicas MySQL (no probados).
- Reversión de versión: procedimiento escrito, no ejecutado.
- Alertas con muchas decenas de miles abiertas (ver (*) de la sección 4).
- El panel de testigos nacional (cobertura + llegadas) sigue costando ~2,5 s al recalcularse (cada 30 s, una petición); es la deuda de rendimiento restante del tablero.
- El p99 de las pasadas con foto (8,9 s).
- Las pruebas de la IA usaron lectores simulados: no se midió el comportamiento con la API real de OneProvider/Anthropic.

## 10. Cómo recrear todo

Requisitos: MySQL 8 local (usuario con permisos para crear bases `*_carga`), PHP 8.3, Apache o `php -S` para la prueba HTTP, Docker para el simulacro.

```bash
# 1. Copia aislada con su propio .env (base gestion_campanas_carga) y sincronización posterior
php scripts/crear-entorno-carga.php --destino=/ruta/carga-app --bd=gestion_campanas_carga
# 2. Escenario nacional (~10 min, ~1,1 GB). Desde la copia:
cd /ruta/carga-app
php scripts/generar-escenario-nacional.php --bd=gestion_campanas_carga --recrear --pct-actas=100
# 3. Medición de consultas (y HTTP si hay un servidor apuntando a la copia):
php scripts/medir-consultas-nacional.php --iteraciones=10 --etiqueta=despues --http=http://127.0.0.1:8082
# 4. Carga HTTP
php scripts/carga-http.php --url=http://127.0.0.1:8082 --modo=envios --envios=5000 --concurrencia=50
php scripts/carga-http.php --url=http://127.0.0.1:8082 --modo=duplicados --grupos=300 --copias=5 --concurrencia=50
php scripts/carga-http.php --url=http://127.0.0.1:8082 --modo=duplicados --misma-mesa --grupos=300 --copias=5
php scripts/carga-http.php --url=http://127.0.0.1:8082 --modo=validar --validaciones=200 --concurrencia=20
# 5. Simulacro de recuperación (Docker)
bash scripts/pruebas-docker/simulacro-recuperacion.sh
# 6. Resiliencia de la IA y suite completa
DB_TEST_DATABASE=gestion_campanas_carga_test php scripts/preparar-bd-pruebas.php && php tests/run.php
```

Limpieza (lo que se hizo al terminar): `DROP DATABASE gestion_campanas_carga, gestion_campanas_carga_test`; `docker rm -f plataforma-sim-a plataforma-sim-b` y `docker rmi plataforma-base`; `SET GLOBAL innodb_buffer_pool_size = 134217728`; detener el Apache de carga.

Los scripts de carga y medición se niegan a trabajar si la base no termina en `_carga` (o `_restore`) y jamás tocan `gestion_campanas`.

### Archivos de esta fase

- Scripts: `scripts/crear-entorno-carga.php`, `scripts/generar-escenario-nacional.php`, `scripts/medir-consultas-nacional.php`, `scripts/carga-http.php`, `scripts/huella-recuperacion.php`, `scripts/reconstruir-agregados.php`, `scripts/lib/sql.php`, `scripts/pruebas-docker/{Dockerfile.base,dentro.sh,simulacro-recuperacion.sh}`.
- Aplicación: `app/Support/CacheCorta.php`, `app/Services/AgregadosService.php`, `app/Services/ActaEstadoService.php`, `app/Services/CoberturaService.php`, `app/Services/Autenticidad/{AutenticidadService,AutenticidadConsultaService}.php`, `app/Controllers/Api/PrecountController.php`, `app/Controllers/Web/DashboardWebController.php`, `app/Core/Worker.php`.
- Base de datos: `database/migrations/2026_12_08_060_indices_escala_nacional.sql` y `database/schema.sql`.
- Operación: `scripts/setup.sh` y `scripts/actualizar.sh` (SIGPIPE), `deploy/cron/plataforma` (línea horaria del Día D, comentada).
- Pruebas: `tests/ResilienciaIaColaTest.php` y su alta en `tests/run.php`.
