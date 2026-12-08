# Plan: Testigos, preconteo e IA para leer los E-14

**Fecha:** 2026-12-07 · **Rama base:** `migracion-php-mvc` · **Estado:** APROBADO 2026-12-07 (inicia por Fase 0 + A)

**Decisiones tomadas (2026-12-07):**
- **Conexión a Claude:** con el SDK oficial de PHP (`anthropic-ai/sdk` + `guzzlehttp/guzzle`).
- **Asignación de testigos:** por mesa o por puesto.
- **Validar actas:** el permiso `diad.actas.validate` pasa a `coordinador` y `admin_campana` (se implementa en la Fase A).
- **Modelo de IA:** Claude Opus 5.5 por defecto. Se confirma con el banco de pruebas.

**Alcance:** la fase de testigos y el preconteo del día D. **Los escrutinios (E-24, E-26 y comisiones escrutadoras) quedan fuera de este plan**, por decisión del 2026-12-07. Las **reclamaciones ante los jurados de votación** (Decreto 2241 de 1986, arts. 122 y 192) SÍ están en alcance desde la Fase E: se registran desde la mesa y luego las usan los abogados; el trámite posterior ante las comisiones escrutadoras sigue fuera.

| Fase | Qué resuelve | Tamaño | Depende de |
|---|---|---|---|
| 0 | Migraciones incrementales de esquema | Pequeño | — |
| A | Cada testigo reporta solo su mesa (hueco de seguridad) | Pequeño | 0 |
| B | Importador DIVIPOL (puestos y mesas reales) | Mediano | 0 |
| C | Módulo de testigos: registro, asignación, cobertura, registro de llegada y credenciales | Grande | A, B |
| D | Lectura de los E-14 con IA como segundo lector | Grande | A (puede ir en paralelo a B y C) |
| E | Incidencias y sincronización robusta (opcional, después) | Mediano | C |

---

## Fase 0: Migraciones incrementales

**Problema:** no existe un sistema de migraciones. Hoy solo hay `database/schema.sql` completo, así que una base ya instalada no puede recibir cambios.

- Crear `database/migrations/` con archivos `AAAA_MM_DD_NNN_descripcion.sql`.
- Crear `scripts/migrar.php`:
  - lee la tabla `schema_migrations (migracion VARCHAR(255) PK, aplicada_at TIMESTAMP)`, que crea si no existe;
  - aplica los archivos pendientes en orden;
  - registra cada archivo aplicado.
- **Regla:** cada cambio va en una migración nueva **y además** se refleja en `schema.sql`, para que las instalaciones limpias sigan funcionando con un solo archivo.
- **Pruebas:** con la base de pruebas, correr `migrar.php` dos veces. La segunda ejecución no debe hacer nada.

## Fase A: El testigo solo reporta su mesa (crítico)

**Hallazgo:** `PrecountController::storeActa` (`app/Controllers/Api/PrecountController.php:285`) solo valida `exists:mesas,id`. Cualquier testigo puede enviar el acta de cualquier mesa del país. Además, `misMesas` no filtra por campaña y tiene `LIMIT 200`.

### Esquema: migración `testigo_asignaciones`

```sql
CREATE TABLE testigo_asignaciones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campana_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  puesto_votacion_id BIGINT UNSIGNED NOT NULL,
  mesa_id BIGINT UNSIGNED NULL COMMENT 'NULL = cubre todas las mesas del puesto',
  tipo ENUM('principal','suplente','remanente') NOT NULL DEFAULT 'principal',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  llegada_at TIMESTAMP NULL, llegada_lat DECIMAL(10,7) NULL, llegada_lng DECIMAL(10,7) NULL,
  llegada_distancia_m INT NULL,
  asignado_por BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_mesa_tipo (campana_id, mesa_id, tipo),
  KEY idx_user (user_id, is_active), KEY idx_puesto (puesto_votacion_id)
  -- FKs → campanas, users, puestos_votacion, mesas (ON DELETE CASCADE)
);
```

Las columnas de llegada se usan en la Fase C. Se crean aquí para no hacer otra migración.

### Código

1. **Modelo** `app/Models/TestigoAsignacion.php`, con el método `cubreMesa(int $userId, int $mesaId): bool`. Se cumple si existe una asignación activa con `mesa_id = X`, o con `mesa_id IS NULL` y el mismo puesto de la mesa.
2. **`storeActa`:**
   - **Si el rol es `testigo`** y `cubreMesa` es falso, responde **403** con el mensaje "La mesa no está asignada a este testigo". La comprobación va antes de abrir la transacción.
   - **Los roles `coordinador`, `admin_campana` y `super_admin` quedan exentos**, porque pueden capturar actas en nombre de un testigo. La metadata ya registra el rol de quien envía.
3. **`storeActa`:** dejar de ignorar el retorno de `$this->imagenes->guardar()`. Si devuelve `null`, se agrega una advertencia `imagenes_rechazadas` a la respuesta y no se falla.
4. **`TestigoWebController::misMesas`:** reescribir la consulta para que salga de `testigo_asignaciones`, filtrada por la campaña activa del usuario y por `is_active`, sin `LIMIT 200`. Debe devolver el mismo JSON de hoy para que la PWA no cambie.
5. **Transición:** los testigos que hoy dependen de `campana_user.zona_electoral_id` dejarán de ver mesas hasta que se les asigne una. La Fase C trae la asignación masiva. Recomendación: desplegar A junto con C2, o asignar a los testigos antes de desplegar.

### Pruebas (`tests/PreconteoTest.php` y `tests/WebTest.php`)

- Un testigo con la mesa asignada envía el acta y recibe 201.
- Un testigo con una mesa ajena recibe 403, y no queda ninguna fila en `precount_records`.
- Un testigo asignado al puesto completo (`mesa_id` NULL) puede enviar las actas de cualquier mesa de ese puesto.
- Un coordinador puede enviar el acta de cualquier mesa y recibe 201.
- `misMesas` devuelve solo las mesas asignadas y de la campaña activa.

### Implementado / desviaciones

- **La regla aplica a todo rol no exento**, no solo a `testigo`: solo `coordinador`, `admin_campana` y `super_admin` capturan actas sin asignacion. Un `analista` u `operador_call_center` tambien recibe 403 en una mesa no asignada.
- **Los roles exentos son globales** (`users.role_id`), porque el preconteo no tiene concepto de campana.
- **"Campana activa"** = todas las campanas donde `campana_user.is_active = 1`. Tanto `misMesas` como `TestigoAsignacion::cubreMesa` exigen ese vinculo activo, ademas de `testigo_asignaciones.is_active = 1`.
- **Unicidad de puesto completo:** el `UNIQUE (campana_id, mesa_id, tipo)` no detecta duplicados con `mesa_id` NULL, asi que `TestigoAsignacion::asignar()` rechaza una asignacion activa duplicada del mismo testigo y un segundo `principal` de puesto completo en el mismo puesto y campana.
- **Permiso de validar:** la ruta `POST /internal/preconteo/acta/{id}/validar` ahora usa `permission:diad.actas.validate` en lugar de `role:`. `coordinador` y `admin_campana` lo reciben por migracion y seed; `super_admin` pasa por `*`.
- **Migraciones:** `scripts/migrar.php` imprime el destino, soporta comentarios `/* */` y usa `GET_LOCK('migrar')` para evitar ejecuciones simultaneas.

## Fase B: Importador DIVIPOL

**Objetivo:** cargar la división política electoral real que publica la Registraduría: departamentos, municipios, zonas, puestos y número de mesas.

**Necesito del usuario** un archivo DIVIPOL real (CSV o XLSX) para fijar el mapeo de columnas.

- **Migración** `divipol_importaciones`: id, user_id, archivo, estado ENUM(pendiente, validando, procesando, completada, fallida), contadores (creados, actualizados, sin cambio, errores), `errores_detalle` JSON, `modo` ENUM(simulacion, real) y timestamps. No se reutiliza `censo_importaciones` porque exige `version_id` del censo.
- **Servicio** `app/Services/DivipolImportService.php`:
  - lee con `PhpSpreadsheet\IOFactory`, que ya está instalado; es la primera vez que se usa como lector;
  - el mapeo de columnas va en `config/divipol.php`;
  - **upsert por código** (operación idempotente):
    - `municipios.codigo` usa 5 dígitos;
    - `zonas_electorales.codigo` es departamento + municipio + zona;
    - `puestos_votacion.codigo` es departamento + municipio + zona + puesto.
  - **Mesas:** crea de la 1 a la N según `numero_mesas`. Nunca borra una mesa que tenga actas. Si sobran mesas, las reporta como advertencia.
  - `votantes_habilitados` sale del potencial electoral.
  - **Modo simulación:** valida y cuenta sin escribir nada.
- **Cola:** trabajo `divipol:importar` en la cola `importaciones`, registrado en `Worker::despachar`. Procesa en bloques de 500 filas con una transacción por bloque y va actualizando el progreso. El archivo nacional tiene unos 13.000 puestos y más de 120.000 mesas.
- **API:** permiso nuevo `electoral.importar`, que tienen `super_admin` y `admin_campana`.
  - `POST /api/electoral/divipol/importar`, con `multipart` y el campo `modo`.
  - `GET /api/electoral/divipol/importaciones/{id}`.
- **Web:** página `views/pages/electoral/importar.php` para subir el archivo, ver la simulación, confirmar y seguir el progreso.
- **Pruebas:** un CSV de muestra en `tests/fixtures/divipol_muestra.csv`.
  - Si se importa dos veces, la segunda no crea filas nuevas.
  - Si cambia el número de mesas, se crean las nuevas y se reportan las que sobran.
  - El modo simulación no escribe en la base.

### Fase B – Implementado / desviaciones

**Codigos: hay dos sistemas incompatibles.** DANE (Antioquia 05, Bogota 11, Medellin 05001, 88 = San Andres) y Registraduria (Antioquia 01, Bogota 16, Valle 31, 88 = consulados, Medellin 01001). La base usa DANE. El codigo de puesto es DD(2)+MMM(3)+ZZ(2)+PP(2) = 9 caracteres y **el puesto puede ser alfanumerico** (`0500199A1`): siempre es texto y, si viene numerico sin ceros, se rellena por la izquierda. Zonas: 01..NN urbanas, 90 concentracion, 98 carceles, 99 rural.

- **Perfiles en `config/divipol.php`** (en lugar de un unico mapeo de columnas): cada perfil define el sistema de codigos, los alias de columna (se comparan sin mayusculas, tildes, espacios ni signos) y como se arma el codigo (completo de 9, o partes dd/mm/zz/pp, o textos tipo `31-VALLE DEL CAUCA`, `ZONA 01`, `MESA 001`). Hay deteccion automatica por encabezados y se puede elegir el perfil a mano.
- **Registraduria -> DANE:** migracion `004` agrega `codigo_registraduria` (con indice) a `departamentos` y `municipios`. Con un perfil `registraduria` el municipio se resuelve (a) por `codigo_registraduria` ya guardado o (b) por nombre normalizado dentro del departamento (que a su vez se resuelve por codigo guardado, por nombre o por `alias_departamentos`). Al resolver por nombre se guarda el codigo. **Nunca se adivina**: si no se resuelve, la fila es un error de fila y el resto sigue. Tampoco se pisa un vinculo existente con otro codigo.
- **Consulados** (dd 88 de la Registraduria) se **omiten con advertencia** `consulado_omitido`; no se crean municipios. La opcion `incluir_exterior` (crear el pais como municipio) queda **futura**. El perfil `exterior_registraduria` se reconoce (solo si la primera fila trae dd 88) para poder contar cuantos hay.
- **El importador no crea departamentos.** Como el repositorio no traia ninguna siembra geografica, se agrego `database/seeds/02_departamentos_dane.sql` (32 departamentos + Bogota con codigo DANE, `INSERT IGNORE`). **No hay siembra de municipios** (~1.100): con un perfil DANE se crean los que falten (con codigo y nombre); con un perfil Registraduria un municipio inexistente es error de fila. Orden recomendado: cargar primero un archivo con codigos DANE (Esri) y despues el de la Registraduria.
- **Upsert idempotente** por codigo: zonas (7 caracteres), puestos (9) y mesas (`numero` de 3 digitos, `001`). Contadores creados / actualizados / sin cambio / errores / advertencias por entidad (departamentos, municipios, zonas, puestos, mesas). `votantes_habilitados` = potencial (o hombres + mujeres), `zona` urbana/rural por la categoria o, si no hay, por la zona (99 = rural). Cada puesto o municipio se cuenta una vez por ejecucion.
- **Mesas:** con numero de mesas crea 1..N; con el perfil de detalle crea exactamente las listadas. **Nunca borra**: las que sobran se reportan como advertencia `mesas_sobrantes`. Sin informacion de mesas, la advertencia `puesto_sin_mesas` salta solo si el puesto no tiene ninguna mesa en la base.
- **Tabla `divipol_importaciones`** (migracion `005`): ademas de los campos del plan, `perfil`, `sistema_codigos`, `progreso_porcentaje`, `total_filas`, `resumen` JSON, `errores_detalle` JSON (primeras 500 filas con error o advertencia) y `simulacion_origen_id` (la simulacion que confirma una importacion real). Estados: pendiente, procesando, completada, fallida (se quito `validando`: la validacion ocurre al subir). El archivo se guarda con nombre aleatorio en `storage/importaciones/` (protegido por `storage/.htaccess`), configurable con `divipol.directorio`.
- **Servicio** `app/Services/DivipolImportService.php` (mas `app/Services/Divipol/`: `LectorTabular`, `PerfilesDivipol` y dos excepciones de fila). Lee CSV (separador `,`, `;` o tabulador; UTF-8 o Windows-1252) y XLSX/XLS con PhpSpreadsheet en solo lectura y por bloques de 5.000 filas. Procesa en bloques de 500 filas, una transaccion por bloque, y guarda el progreso al cerrar cada uno. En simulacion no escribe nada (ni siquiera `codigo_registraduria`). Un error inesperado de base de datos deja la importacion `fallida`, deshace el bloque en curso y conserva los anteriores; reintentar es seguro.
- **Cola:** trabajo `divipol:importar` en la cola `importaciones`, registrado en `Worker::despachar` (recibe el intento: un error inesperado se reintenta; un problema del archivo deja la importacion `fallida` sin reintentar). **Umbral: hasta 2.000 filas (estimadas al subir) se procesa en la misma peticion; por encima se encola** (`divipol.umbral_en_linea`). **`scripts/worker.php` atiende una cola por proceso: hay que lanzar un trabajador para esta** (`php scripts/worker.php --cola=importaciones`, o `--una-pasada` desde cron).
- **API** (permiso nuevo `electoral.importar`: `admin_campana` por migracion `006` y seed; `super_admin` por `*`): `POST /api/electoral/divipol/importar` (multipart: `archivo`, `perfil` opcional, `modo`), `GET /api/electoral/divipol/importaciones`, `GET /api/electoral/divipol/importaciones/{id}` y, **no pedido en el plan**, `POST /api/electoral/divipol/importaciones/{id}/confirmar` (crea la importacion real a partir de una simulacion completada, con el mismo archivo y perfil). Limite 50 MB, extensiones csv/xlsx/xls; la respuesta nunca expone la ruta del archivo.
- **Web:** `/electoral/importar` (pantalla, subida, estado por polling y confirmar), con rutas web propias sobre el mismo servicio (la web usa sesion y no llama a `/api`). El menu lateral muestra "Importar DIVIPOL" solo con el permiso. JavaScript en `assets/js/importar-divipol.js`.
- **Rendimiento medido** (MySQL 8.4 local, 13.000 puestos y 117.000 filas de detalle por mesa): simulacion 6 s, importacion real 25 s, repeticion 11 s, 20 MB de memoria pico. XLSX de 13.000 filas: 11 s.
- **Pruebas:** `tests/DivipolImportTest.php` (104 pruebas) con fixtures en `tests/fixtures/divipol/` y un XLSX generado en la prueba.

#### Guia de uso

1. Dar el permiso: el rol `admin_campana` y `super_admin` ya lo tienen. Aplicar `php scripts/migrar.php` y, en instalaciones nuevas, `database/seeds/01_*`, `02_*` y `03_*` (los 1.122 municipios DANE ya vienen sembrados: el importador resuelve por nombre contra ellos).
2. Entrar a **Importar DIVIPOL**, subir el archivo, dejar el perfil en automatico (o elegirlo) y el modo en simulacion. Revisar el resumen (creados, actualizados, sin cambio, errores, advertencias) y la lista de filas con error.
3. Corregir el archivo si hay errores que importan y volver a simular; cuando este bien, **Confirmar e importar de verdad**. Si el archivo es grande queda en cola y la pagina sigue el progreso (hace falta el trabajador de la cola `importaciones`).
4. Por API: `POST /api/electoral/divipol/importar` con `archivo` y `modo=simulacion`; consultar `GET .../importaciones/{id}`; confirmar con `POST .../importaciones/{id}/confirmar`.

Perfiles disponibles:

| Perfil | Sistema | Que trae | Mesas |
|---|---|---|---|
| `registraduria_oficial` | Registraduria | dd, mm, zz, pp (o codigo completo), departamento, municipio, puesto, direccion, potencial | columna de numero de mesas (`MESAS`, `NUM_MESAS`, `NUMERO MESAS`, `TOTAL MESAS`, `MESA`) |
| `esri_2026` | DANE | `codigoDepartamentoMGN`, `codigoMunicipioCompleto`, `codigoPuesto` (9), nombres, direccion, `comuna_localidad`, hombres, mujeres, potencial, `categoria` | no trae: advertencia de puesto sin mesas |
| `detalle_mesas` | Registraduria | `DEPARTAMENTO` (`31-VALLE DEL CAUCA`), `MUNICIPIO` (`055-FLORIDA`), `ZONA VOTACION`, `PUESTO`, `NOMBRE PUESTO`, `MESA` | una fila por mesa: crea las exactas |
| `exterior_registraduria` | Registraduria | dd, mm, zz, pp, departamento, municipio, puesto, mujeres, hombres, total | se omite todo (consulados) |
| `divipole_2023` | DANE (por nombre) | `DEPARTAMENTO`, `MUNICIPIO`, `PUESTO`, `COMUNA`, `DIRECCION`, `LATITUD`, `LONGITUD`; sin codigos: crea el puesto con codigo sintetico | no trae: advertencia de puesto sin mesas |
| `mesas_por_puesto` | DANE (por nombre) | `codigo_puesto` o `municipio` + `nombre_puesto`, `numero_mesas`, `potencial` opcional; no crea puestos | crea las mesas 1..N |

**Como ajustar el perfil al archivo oficial cuando llegue.** El nombre real de la columna de mesas y de los demas encabezados de la Registraduria **no se pudo verificar**; los alias de `registraduria_oficial` son razonables, no confirmados. Con el archivo real:

1. Abrir el archivo y copiar los encabezados tal cual.
2. En `config/divipol.php`, perfil `registraduria_oficial`, agregar el encabezado real a la lista de alias del campo logico que corresponda (por ejemplo `'mesas' => [..., 'NRO_MESAS']`). No importan mayusculas, tildes ni espacios.
3. Si el archivo trae el codigo completo de 9 caracteres en una sola columna, agregar su encabezado a `puesto_codigo`; si trae dd/mm/zz/pp separados, a `dpto_codigo`, `mun_codigo`, `zona_codigo` y `pp`.
4. Si el departamento o el municipio vienen como `31-VALLE DEL CAUCA` o `055-FLORIDA`, no hace falta nada: se separa el codigo y el nombre solos.
5. Simular. Si dice que faltan columnas, el mensaje nombra el campo logico y sus alias; si algun municipio no se resuelve por nombre, agregar el municipio con codigos DANE (o un alias de departamento en `alias_departamentos`) y repetir.

**Pendientes de la Fase B:** confirmar con el archivo oficial los encabezados y el nombre de la columna de mesas; (sembrar los ~1.100 municipios DANE: hecho, ver Fase C-electoral); `incluir_exterior`; limpieza periodica de `storage/importaciones/` (los archivos se conservan para poder confirmar una simulacion); lanzar el trabajador de la cola `importaciones` en el despliegue (`scripts/worker.php` y la configuracion de cron viven en la Fase F1).

## Fase C: Módulo de testigos

### C1. Registro de testigos

- **Migración** `testigo_perfiles`:
  - user_id, campana_id, cédula (única por campaña), teléfono, correo y municipio de residencia;
  - estado ENUM(reclutado, capacitado, acreditado, activo, retirado);
  - capacitado_at, acreditado_at, observaciones y timestamps.
- **API** `app/Controllers/Api/TestigoController.php`:
  - CRUD completo;
  - la creación hace todo en una transacción: el `user` con rol testigo, la fila en `campana_user` y el perfil;
  - una importación masiva por CSV o XLSX que recibe cédula, nombre, teléfono, código de puesto y número de mesa opcional, y crea el perfil y la asignación. Reutiliza el lector de la Fase B.
- **Permisos nuevos:** `testigos.view` y `testigos.manage`, para `admin_campana` y `coordinador`.

### C2. Asignación

- `POST/DELETE /api/testigos/{id}/asignaciones`, para asignar a un puesto o a una mesa.
- Asignación masiva desde la importación de C1.
- La regla `uq_mesa_tipo` impide que una mesa tenga dos testigos principales.

### C3. Cobertura

- `GET /api/testigos/cobertura?municipio_id=&puesto_id=` devuelve, por puesto, municipio o departamento:
  - mesas totales;
  - mesas con testigo principal;
  - mesas cubiertas por una asignación de puesto;
  - mesas sin cobertura;
  - porcentaje de cobertura.
- Página `views/pages/testigos/cobertura.php` con la tabla, filtros y exportación a Excel.
- Indicador de cobertura en `views/pages/dashboard/dia-d.php`.

### C4. Registro de llegada el día D

- Extraer la fórmula haversine que hoy está escrita dentro del SQL de `PuestoVotacionController::cercanos` a `app/Support/Geo.php`, como `Geo::distanciaMetros(lat1, lng1, lat2, lng2): int`. Esa consulta SQL queda igual.
- `POST /api/testigos/llegada` desde la PWA, con GPS:
  - llena los campos `llegada_*` de la asignación;
  - si la distancia al puesto supera los 300 m (valor configurable), devuelve una advertencia y lo marca en el tablero.
- **PWA:** botón "Llegué a mi puesto" en `views/pages/testigos/mis-mesas.php` y `assets/js/testigos.js`, usando la cola sin conexión que ya existe.
- **Tablero:** testigos que llegaron, que faltan y que están fuera de rango, por puesto.

### C5. Credenciales y listado para la Registraduría

- Extraer de `ReporteService::escribirPdf` (líneas 347-362) un método reutilizable `PdfService::desdeVista(string $vista, array $datos): string`.
- Credencial en PDF por testigo, con nombre, cédula, puesto, mesa y campaña, y una versión masiva por puesto.
- Listado en Excel para la postulación de testigos ante la Registraduría. Para fijar el formato necesito una plantilla del usuario.

### Pruebas de la Fase C

- CRUD de testigos.
- Importación masiva, incluida una cédula duplicada, que debe devolver error.
- Asignación de un segundo testigo principal en la misma mesa, que debe devolver 422.
- Cálculo de cobertura.
- Registro de llegada dentro y fuera de rango.
- `Geo::distanciaMetros` contra valores conocidos.

## Fase D: Lectura de los E-14 con IA

### Principio de diseño

**La IA es un segundo lector, no reemplaza al testigo.**

- El testigo sigue digitando los votos **sin ver la lectura de la IA**. Así se mantienen dos lecturas independientes, como en una doble digitación.
- La IA lee la foto **en segundo plano**, desde la cola de trabajos. El envío del testigo nunca espera a la IA y la PWA sigue funcionando sin conexión.
- Si las dos lecturas no coinciden, se genera una alerta crítica, el acta queda `OBSERVADA` y el coordinador decide con la foto a la vista.

### Flujo

```
PWA (digitado + foto) → storeActa → precount_evidence
        └→ Queue::push('preconteo:leer-acta', {evidence_id}, cola 'ia')   [después del commit]
Worker (cola 'ia', N procesos) → E14LectorService
        → Claude (visión + salida estructurada JSON)
        → precount_lecturas_ia + comparación con precount_votes
        → precount_validations (DISCREPANCIA_IA, ...) → OBSERVADA → SSE del tablero
Coordinador → pantalla "Revisión de acta" (foto | digitado | IA) → validar / observar
```

### Esquema: migración

```sql
CREATE TABLE precount_lecturas_ia (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  precount_evidence_id BIGINT UNSIGNED NOT NULL,
  precount_record_id BIGINT UNSIGNED NOT NULL,
  modelo VARCHAR(60) NOT NULL,
  estado ENUM('pendiente','completada','fallida','rechazada') NOT NULL DEFAULT 'pendiente',
  resultado JSON NULL,            -- salida estructurada completa
  coincide TINYINT(1) NULL,       -- ¿digitado == IA?
  diferencias JSON NULL,          -- [{campo, candidate_id, digitado, ia}]
  legibilidad ENUM('buena','regular','mala') NULL,
  tokens_entrada INT NULL, tokens_salida INT NULL, costo_usd DECIMAL(10,5) NULL,
  duracion_ms INT NULL, error TEXT NULL,
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_evidence_modelo (precount_evidence_id, modelo),
  KEY idx_record (precount_record_id), KEY idx_estado (estado)
);
ALTER TABLE precount_validations MODIFY tipo ENUM(
  'SUMA_INVALIDA','VOTOS_SUPERAN_SUFRAGANTES','ACTA_ILEGIBLE','MESA_DUPLICADA','VERSION_DUPLICADA',
  'DISCREPANCIA_IA','MESA_NO_COINCIDE_FOTO','ENMENDADURA_DETECTADA') NOT NULL;
```

### Código

1. **Corregir `ActaImagenService::guardar`.** Hoy marca `procesado = true` al guardar la foto, aunque no la procesó (línea 82). Debe quedar en `false`. El valor `true` solo lo pone el lector cuando termina.
2. **Encolar en `storeActa`.** Después de guardar cada imagen, si `config('services.anthropic.e14_habilitada')` está activo, se llama a `Queue::push('preconteo:leer-acta', ['evidence_id' => $id], 'ia')`. El encolado se hace **después del commit**: se guardan los ids y se encolan al salir de la transacción.
3. **`Worker::despachar`.** Agregar la línea `'preconteo:leer-acta' => $this->leerActa($datos)`. Se corre con un worker dedicado: `php scripts/worker.php --cola=ia`, con varios procesos en paralelo. Esto ya es seguro porque la reserva se hace con un `UPDATE` condicional.
4. **Interfaz `app/Services/E14/LectorE14.php`** con el método `leer(string $imagenBinaria, string $mime, array $contexto): LecturaE14`. Tiene dos implementaciones:
   - **`ClaudeLectorE14`**, la real;
   - **`FakeLectorE14`**, para pruebas. Las pruebas nunca llaman a la API.
5. **`ClaudeLectorE14`:**
   - **Preprocesar la imagen con GD:** corregir la orientación EXIF, redimensionar el lado largo a unos 2000 px y convertir a JPEG con calidad 85. Así se respetan los límites de la API (5 MB por imagen) y se controlan los tokens.
   - **Contexto del prompt**, sacado de la base de datos: departamento, municipio, puesto, número de mesa, cargo o corporación, y la **lista de partidos y candidatos con sus números y su `candidate_id`**. Con eso el modelo asigna cada casilla a un id conocido y no tiene que adivinar nombres.
   - **Salida estructurada** con `output_config.format` y un esquema JSON estricto:
     - `encabezado`: departamento, municipio, zona, puesto y mesa, tal como se leen en la foto;
     - `corporacion`;
     - `totales`: sufragantes del E-11, votos en la urna, votos incinerados, votos en blanco, nulos y no marcados, cada uno como entero o `null`;
     - `resultados[]`: `candidate_id`, `votos` (entero o `null`) y `legible` (booleano);
     - `enmendaduras`: booleano y detalle;
     - `firmas_jurados`: número;
     - `legibilidad`: buena, regular o mala;
     - `observaciones`.
   - **Regla del prompt:** si una casilla no se lee con certeza, devolver `null`. Nunca adivinar un número.
   - **Modelo:** configurable en `.env` con `ANTHROPIC_MODELO_E14`. El valor por defecto es `claude-opus-5-5`, con esfuerzo `medium`, también configurable en `ANTHROPIC_E14_ESFUERZO`.
   - **Rechazos:** activar el respaldo automático del servidor (`fallbacks: "default"`, beta `server-side-fallback-2026-07-01`). Hay que revisar `stop_reason` antes de leer la respuesta; si llega `refusal`, la lectura queda `rechazada` y el acta pasa a revisión humana.
   - **Errores:** si la API responde 429, 5xx o hay un fallo de red, el trabajo se relanza para que el Worker lo reintente (60 s y 120 s). Al tercer fallo la lectura queda `fallida` y el acta pasa a revisión humana.
   - **Uso:** se registran los tokens y el costo estimado de cada llamada.
6. **Comparación** en `app/Services/E14/ComparadorE14.php`:
   - **Votos por candidato distintos** entre lo digitado y lo leído, en casillas legibles: `DISCREPANCIA_IA`, severidad CRITICAL.
   - **Totales distintos** (sufragantes, nulos, no marcados): `DISCREPANCIA_IA`, CRITICAL.
   - **El encabezado no corresponde a la mesa del acta** (número de mesa o puesto): `MESA_NO_COINCIDE_FOTO`, CRITICAL. Detecta fotos de otra mesa.
   - **Legibilidad mala, o más del 20 % de casillas en `null`:** `ACTA_ILEGIBLE`, WARNING. Este tipo ya existe en el ENUM pero hoy no se genera.
   - **Enmendaduras:** `ENMENDADURA_DETECTADA`, WARNING.
   - **Si hay alguna CRITICAL** y el acta todavía no está `VALIDADA`, pasa a `OBSERVADA` con `marcarMesa`, lo que dispara el SSE del tablero. Un acta ya validada nunca cambia de estado de forma automática; solo recibe la alerta.
   - **Se actualiza `precount_evidence`** con `procesado = 1`, `procesado_at`, `legible` y `ocr_text`, este último con el resumen en JSON.
7. **Idempotencia:** `uq_evidence_modelo`. Si ya existe una lectura `completada` para esa foto y ese modelo, el trabajo termina sin volver a llamar a la API. Esto cubre las ejecuciones duplicadas cuando una reserva caduca.
8. **Interruptor y presupuesto:**
   - `ANTHROPIC_E14_HABILITADA=true|false`.
   - `ANTHROPIC_E14_PRESUPUESTO_USD_DIA`. Al superarlo se deja de encolar, se registra en el log y aparece un aviso en el tablero.
9. **Pantalla de revisión** en `views/pages/dashboard/revision-acta.php`:
   - a la izquierda, la foto con zoom;
   - al centro, lo digitado;
   - a la derecha, la lectura de la IA, con las diferencias resaltadas;
   - botones que reutilizan `POST /internal/preconteo/acta/{id}/validar`.
   - Se llega desde las alertas de `dia-d.php`.
   - **Permiso:** hoy `diad.actas.validate` no lo tiene ningún rol salvo `super_admin`. Se propone dárselo a `coordinador` y `admin_campana`.
10. **Configuración:**
    - `config/services.php`: sección `'anthropic' => [...]`.
    - `.env.example`: `ANTHROPIC_API_KEY`, `ANTHROPIC_MODELO_E14`, `ANTHROPIC_E14_ESFUERZO`, `ANTHROPIC_E14_HABILITADA` y `ANTHROPIC_E14_PRESUPUESTO_USD_DIA`.
    - La clave de API solo vive en `.env`, nunca en el repositorio.

### Banco de pruebas de E-14 (obligatorio antes del día D)

- Reunir entre 30 y 50 fotos **reales** de E-14 con sus valores correctos, de distintos tipos: buena luz, sombra, inclinadas, con tachones y de corporaciones distintas. Se guardan en `tests/fixtures/e14/`, fuera de git si son sensibles, con un `esperado.json` por foto.
- Crear el script `scripts/evaluar-e14.php`, que corre el lector real sobre el banco y reporta:
  - precisión por casilla;
  - porcentaje de `null`;
  - falsos "coincide";
  - costo y tiempo por acta.
- **Criterio para activar la lectura en producción:** precisión por casilla legible de al menos 99 % y cero casos en que la IA lea un número equivocado con seguridad. Que devuelva `null` es aceptable; que lea mal no lo es.
- Con ese banco se decide el modelo y el esfuerzo según los datos medidos.

### Costos y capacidad (estimados, a confirmar con el banco)

- Una foto de unos 2000 px son aproximadamente 2.500 a 3.500 tokens de entrada, más 1.000 de prompt y contexto. La salida es de unos 1.000 a 2.000 tokens, contando el razonamiento.
- **Claude Opus 5.5** cuesta $4 por millón de tokens de entrada y $20 por millón de salida, así que cada acta sale aproximadamente entre **$0,03 y $0,06 USD**. Para 5.000 actas serían unos $150 a $300 USD.
- **Claude Sonnet 5.5** ($2 / $10) cuesta más o menos la mitad. Si se elige, debe ser porque el banco demuestra que mantiene la precisión.
- **Capacidad:** cada lectura tarda entre 10 y 40 s. Con 8 procesos en la cola `ia` se leen unas 15 a 40 actas por minuto. Hay que verificar los límites de uso de la cuenta de Anthropic antes del día D y hacer una prueba de carga.
- La API por lotes (Batch) sale 50 % más barata, pero no sirve el día D porque no responde en tiempo real. Puede servir para releer todo después de la jornada.

### Pruebas automáticas de la Fase D (con `FakeLectorE14`)

- Lectura que coincide con lo digitado: `coincide = 1`, sin alertas, el estado no cambia.
- Diferencia en un candidato: `DISCREPANCIA_IA` CRITICAL y el acta pasa a `OBSERVADA`.
- Encabezado de otra mesa: `MESA_NO_COINCIDE_FOTO`.
- Muchas casillas en `null`: `ACTA_ILEGIBLE` WARNING.
- Un trabajo repetido no llama dos veces al lector (idempotencia).
- Con el interruptor apagado no se encola nada.
- Acta ya `VALIDADA`: se genera la alerta, pero el estado no cambia.
- `ActaImagenService` deja `procesado = 0`.

### Fase D – Implementado / desviaciones

**Estado:** implementada completa y probada con `FakeLectorE14` (suite `tests/LecturaE14Test.php`, 124 pruebas). La lectura real contra la API **no se ha ejecutado**: falta `ANTHROPIC_API_KEY` y pasar el banco de pruebas. El interruptor `ANTHROPIC_E14_HABILITADA` viene en `false`.

**Qué se construyó**

- Migración `2026_12_07_003_lecturas_ia_e14.sql` y `schema.sql`: tabla `precount_lecturas_ia` y tres tipos nuevos de alerta en `precount_validations.tipo`.
- `app/Services/E14/`: `LectorE14` (interfaz), `LecturaE14` (DTO), `LectorE14Exception` (distingue errores reintentables de definitivos), `ClaudeLectorE14`, `FakeLectorE14`, `ComparadorE14`, `LecturaActaService` (orquestador) y `prompt-e14.md` (prompt del sistema).
- `Worker`: trabajo `preconteo:leer-acta`; ahora pasa el número de intento al despachador.
- Pantalla de revisión (`views/pages/dashboard/revision-acta.php`, `assets/js/revision-acta.js`), enlazada desde las alertas de `dia-d.php`, y `GET /api/internal/preconteo/acta/{id}/revision`.
- Servicios nuevos compartidos: `ActaEstadoService` (extrae `marcarMesa` y la validación del controlador, sin cambiar su comportamiento), `ActaAlmacen`, `EvidenciaImagenService` y `RevisionActaService`.
- `scripts/evaluar-e14.php` y `tests/fixtures/e14/README.md` (formato de `esperado.json`).

**Fotos de actas (requisito añadido).** Antes no se podían ver: `.htaccess` responde 404 a `/storage` y ninguna ruta las servía.

- `GET /api/internal/preconteo/evidencia/{id}/imagen` (`?miniatura=1` para la miniatura) sirve el archivo con su `Content-Type`, `Cache-Control: private, max-age=300` y `X-Content-Type-Options: nosniff`. Lo ve quien tenga `diad.actas.validate` (o `super_admin`) y el testigo que reportó esa acta (`precount_metadata.reportado_por_usuario_id`); el resto recibe 403, un id inexistente 404. La interfaz web tiene la ruta equivalente `/dia-d/evidencia/{id}/imagen` con sesión.
- Path traversal: la ruta se resuelve solo con el último segmento del nombre guardado, validado contra una lista cerrada de caracteres, y con `realpath` comprobando que quede dentro del directorio de actas.
- El directorio es configurable: `config/app.php` clave `actas_path` (variable `ACTAS_PATH`), por omisión `storage/uploads/actas`; en producción puede ir fuera del docroot. `ActaImagenService` y el endpoint lo usan.
- `storage/.htaccess` (`Require all denied`, motor PHP apagado) como defensa adicional.

**Desviaciones respecto al plan**

1. **Respaldo ante rechazos.** El SDK sí expone `fallbacks` (solo en `$client->beta->messages->create`, con el beta `server-side-fallback-2026-07-01`), así que se usa `fallbacks: 'default'`. Se puede apagar con `ANTHROPIC_E14_FALLBACK=false`. El costo se calcula con los precios configurados aunque conteste un modelo de respaldo (el modelo que respondió se guarda en `resultado.modelo_respuesta` cuando difiere).
2. **Errores definitivos.** Solo se reintentan 429, 408/409, 5xx y fallos de red. Un 400/401/403 o `max_tokens` deja la lectura `fallida` de inmediato, sin gastar los tres intentos.
3. **`fallida` y `rechazada` no observan el acta.** Dejan una alerta `ACTA_ILEGIBLE` WARNING para revisión humana, pero no pasan el acta a `OBSERVADA`: si la API cae el día D, no deben quedar observadas todas las actas. Solo una `CRITICAL` (discrepancia o mesa que no coincide) observa el acta.
4. **Interfaz `LectorE14`.** Se añadió `modelo(): string` (parte de la clave de idempotencia).
5. **Intento actual.** El Worker no exponía el número de intento: `despachar()` lo recibe ahora y el servicio marca `fallida` en el último, porque el Worker descarta el trabajo sin dejar rastro.
6. **URLs.** `precount_evidence.imagen_url` conserva el nombre del archivo (`/storage/uploads/actas/...`), porque es lo que permite resolver la ruta; no se puede guardar la URL del endpoint porque lleva el id, que no existe hasta insertar. La API y la vista de revisión devuelven siempre la URL del endpoint por id.
7. **Pantalla web y token.** La interfaz web se autentica con sesión y la API con token, así que la pantalla no puede llamar a `/api` desde el navegador. Usa rutas propias (`/dia-d/acta/{id}`, `/dia-d/evidencia/{id}/imagen`, `POST /dia-d/acta/{id}/validar`) sobre los mismos servicios que la API; la regla de negocio y los permisos son los mismos. El endpoint `POST /api/internal/preconteo/acta/{id}/validar` sigue igual.
8. **Permiso de revisión.** El endpoint de revisión y la pantalla exigen `diad.actas.validate`, no `diad.actas.view`: el rol `testigo` tiene `view` y no debe ver la lectura de la IA (rompería la independencia de las dos lecturas).
9. **Autenticación del SDK.** La versión instalada (1.17.0) envía la clave como `Authorization: Bearer <clave>`.
10. **Aviso de presupuesto.** Además del log, el tablero del día D muestra un aviso cuando el gasto de hoy alcanza `ANTHROPIC_E14_PRESUPUESTO_USD_DIA`.
11. **Comparación.** Las casillas que la IA devuelve en `null` nunca generan diferencia (no hay con qué discrepar); solo suben el porcentaje de casillas sin leer. Un candidato que el testigo no digitó se compara como 0. Si el acta ya no es la versión vigente de la mesa, la IA no toca el estado de la mesa.

**Correcciones de la revisión independiente (commit f124a26).**

1. **Independencia de lecturas.** Sin `diad.actas.validate` no sale nada derivado de la IA: `GET /api/preconteo/alertas` (pública) y `GET /api/internal/preconteo/actas` filtran los tipos `DISCREPANCIA_IA`, `MESA_NO_COINCIDE_FOTO`, `ENMENDADURA_DETECTADA` y también `ACTA_ILEGIBLE` (hoy solo la genera la IA y su mensaje cita su lectura); el tablero `/dia-d` aplica el mismo filtro y oculta el enlace de revisión. La lista está en `PrecountValidation::TIPOS_IA`. SSE, resultados, progreso, `storeActa`, `misMesas`, reportes y analítica no leen `precount_validations`, `precount_lecturas_ia` ni `ocr_text`; hay pruebas con testigo y sin autenticación. Residual: el estado `OBSERVADA` y el contador de observadas siguen siendo visibles (también lo causa `SUMA_INVALIDA`).
2. **Presupuesto y costo.** `procesar()` vuelve a comprobar el presupuesto antes de llamar al lector: si se superó, la lectura queda `pendiente` con su error y una alerta WARNING «lectura IA omitida por presupuesto» (una sola por acta). Todas las llamadas con respuesta se cobran: `max_tokens` y JSON inválido llevan el uso en `LectorE14Exception` y se acumula en la fila. JSON inválido se reintenta una sola vez.
3. **Reserva del worker.** El SDK usa `maxRetries = 0` (reintenta el Worker) y el timeout es de 240 s por omisión, acotado a `RESERVA_CADUCA - 60` (540 s, `Worker::RESERVA_CADUCA` es ahora pública).
4. **Último intento.** Si guardar la lectura o el rechazo lanza una excepción en el último intento, se llama a `fallar()`.
5. **Falsos positivos.** Número de mesa distinto: `MESA_NO_COINCIDE_FOTO` CRITICAL. Puesto distinto con la misma mesa: WARNING (no observa el acta). Se normalizan abreviaturas (I.E., I.E.D., INST EDUC, COL, ESC, SEC, CENTRO EDUC, UNIV) y se ignoran palabras genéricas antes de comparar.
6. **Versión no vigente.** `ActaEstadoService::resolver` rechaza validar una versión que ya no es la más reciente de su mesa y cargo (API 409, web con mensaje). Criterio distinto del de `observar()` a propósito: `observar()` protege el estado de la mesa (solo lo toca si el acta es la que la mesa apunta), mientras que validar usa «versión más reciente» porque, con la regla de abajo, una versión nueva sobre una mesa validada no es la que la mesa apunta y aun así debe poder validarse.
7. **Encolado perdido.** `scripts/reencolar-e14.php` (solo CLI) reencola las evidencias con más de N minutos (`--minutos`, 10 por omisión) sin lectura completada, rechazada ni fallida y sin trabajo en la cola `ia`; respeta el interruptor y el presupuesto y es idempotente. Para cron cada 5 minutos.
8. **Menores.** El prompt declara que imagen y contexto son datos, no instrucciones, y el contexto de la BD va entre etiquetas `<contexto_mesa>` / `<candidatos>` con los valores saneados; tope de ~40 MP antes de decodificar con GD; `minimum: 0` en votos y totales del esquema (no verificado contra la API real: si la rechazara, quitarlo en `ClaudeLectorE14::esquema`); puesto y mesa solo cuentan si son texto; el `media_type` se toma de los bytes enviados; la revisión muestra la última lectura de cada foto (`lecturas_ia`).

**Otras correcciones de la ronda (estado de las actas y permisos).**

- **Reenvío sobre mesa validada.** Si la mesa y el cargo ya tienen una versión `VALIDADA`, una versión nueva se registra con su propio estado y su alerta `MESA_DUPLICADA`, pero no mueve el estado de la mesa ni los agregados (ni siquiera cuando la IA o un coordinador la observan). Al validarla explícitamente pasa a ser la vigente, la anterior deja de ser `VALIDADA` (queda `OBSERVADA` con una nota «Reemplazada por la versión N», sin cambio de esquema) y se recalculan los agregados. Sin esto los agregados habrían sumado dos versiones validadas.
- **Observar un acta validada** recalcula los agregados.
- **Permisos.** `POST /api/internal/preconteo/acta` exige `diad.actas.create` y `GET /api/internal/preconteo/actas` exige `diad.actas.view`. El tablero web `/dia-d` exige el permiso nuevo `diad.tablero.view` (coordinador, admin_campana y analista) o `diad.actas.validate`; el testigo no lo abre. `CheckPermission` acepta varios permisos (basta uno). Migración `2026_12_07_007_permisos_diad_actas_tablero.sql` y semilla: coordinador y admin_campana reciben `create`, `view` y `tablero.view`; analista recibe `tablero.view`.

**Dependencias nuevas** (autorizadas por el usuario): `anthropic-ai/sdk ^1.17` y `guzzlehttp/guzzle ^7` (instaladas v1.17.0 y 7.17.4).

### Mejora posterior (D2, no entra en la primera versión)

**Prellenado:** con conexión, la PWA mostraría la lectura de la IA para que el testigo solo confirme. Queda fuera de la primera versión porque rompe la independencia de las dos lecturas: el testigo tendería a aceptar lo que proponga la IA. Se puede ofrecer solo a los coordinadores.

## Fase D3 — precisión de lectura

**Problema (medido con 50 actas reales, Opus 5.5).** Precisión de 99,5-99,7 % por casilla, pero 2-3 "errores leídos con seguridad" por corrida (dígitos manuscritos: `votos_blanco` 11→21 y 0→6, `votos_urna` 143→743, candidato 113→13) y ~23 % de casillas en `null`. Un solo error de la IA genera `DISCREPANCIA_IA` CRITICAL y pasa el acta a OBSERVADA aunque el testigo haya digitado bien. **Hallazgo clave:** todos esos errores rompen la aritmética de la propia lectura de la IA (candidatos + blanco + nulos + no marcados = suma total, y normalmente = votos en urna).

**Qué cambia**

1. **Esquema y prompt** (`ClaudeLectorE14`, `prompt-e14.md`). Los totales traen `suma_total` y la salida trae `dudosas`: lista de casillas transcritas sin certeza (`votos_blanco`, `candidato:<candidate_id>`, `suma_total`...). El prompt ya no prohíbe sumar: pide **verificar la aritmética** de la propia transcripción y re-examinar si no cuadra, **sin cambiar jamás un dígito claramente escrito para forzar la suma** (los jurados también se equivocan). Además explica los puntos/círculos de relleno de las posiciones vacías (no son dígitos: "• • 7" = 7; solo puntos = 0; casilla vacía = null) y los dígitos manuscritos confusos (1/2/7, 0/6, 3/5/8, 4/9) con la regla de compararlos con otros dígitos del mismo escritor. Sigue valiendo "un null es aceptable, un número equivocado no".
2. **Preprocesado**. Lado largo por defecto 2600 px (antes 2000) y JPEG calidad 92 (antes 85), configurables con `ANTHROPIC_E14_LADO_MAXIMO` y `ANTHROPIC_E14_CALIDAD_JPEG` (`services.anthropic.e14_lado_maximo` / `e14_calidad_jpeg`). Se respeta el tope de 4,5 MB con el mismo bucle de reducción. Las imágenes de paleta/1 bit o en grises se envían en escala de grises. El escaneo de divulgación de la Registraduría es de 1 bit.
3. **Autoconsistencia en código** (`ConsistenciaLecturaE14`, pura y probada). Calcula `suma_ia`, `cuadra_suma` (contra `suma_total` leída) y `cuadra_urna` (contra `votos_urna`, o `votos_urna - incinerados`). Estado: `cuadra`, `no_cuadra` o `indeterminada` (hay algún sumando en null/dudoso, o no hay total con qué comparar). El comparador decide así:
   - Lectura que **cuadra** (o indeterminada): sus discrepancias con lo digitado siguen siendo `DISCREPANCIA_IA` CRITICAL; la IA es confiable en esa acta.
   - Lectura que **no cuadra**: las discrepancias salen como `DISCREPANCIA_IA_DUDOSA` WARNING ("la lectura IA no cuadra aritméticamente") y **no** pasan el acta a OBSERVADA. **Excepción:** si lo digitado por el testigo tampoco cuadra contra el total leído, se mantiene CRITICAL (ahí alguien sí se equivocó).
   - Las casillas en `dudosas` se tratan como null en la comparación (no generan CRITICAL) y cuentan para `ACTA_ILEGIBLE`.
   - `DISCREPANCIA_IA_DUDOSA` es un tipo de IA (`PrecountValidation::TIPOS_IA`): lo ve solo quien valida. Migración `2026_12_08_030_alerta_discrepancia_ia_dudosa.sql` (y `schema.sql`) agrega el valor al ENUM.
4. **Relectura** (`PipelineLecturaE14` + `LecturaActaService::releer`, ajuste `e14_relectura`, por defecto activo / `ANTHROPIC_E14_RELECTURA`). Si la lectura no cuadra **y** hay discrepancias con lo digitado, se hace UNA segunda llamada con esfuerzo `high` y una nota que solo nombra las casillas a re-examinar (nunca lo digitado por el testigo ni lo leído la primera vez: las lecturas deben seguir siendo independientes). Se combinan por casilla: si coinciden se mantiene, si difieren queda en null; luego se reaplica la regla normal. El costo y los tokens de ambas llamadas se acumulan en la fila de lectura; si el presupuesto diario está agotado (o la llamada falla) no hay relectura y se conserva la primera. La fila registra `resultado.consistencia` y `resultado.relectura` (realizada, casillas en conflicto con ambos valores, costo).
5. **Evaluador** (`scripts/evaluar-e14.php`). Corrige `digitadoBueno` (incluye `votos_blanco`) y perturba también el blanco. Mide, además de la lectura cruda, el **pipeline completo con el mismo código de producción**: alertas CRITICAL falsas con el digitado correcto (criterio 0) y errores del testigo no detectados (+1 en cada casilla y en una al azar por acta; se informa sobre todas las casillas y sobre las que la IA leyó). `--guardar-lecturas=DIR` guarda la lectura cruda de cada foto y `--desde-lecturas=DIR` re-evalúa sin llamar a la API (iterar las reglas gratis; sin `*.relectura.json` la relectura se omite y se informa). El costo usa los precios del proveedor configurado.

**Criterio de activación:** precisión ≥ 99 % en lectura cruda **y** 0 CRITICAL falsas en el pipeline **y** errores del testigo no detectados ≤ 1 % (sobre las casillas que la IA leyó: un `null` no se puede comparar, y su proporción se reporta aparte).

**Bancos de imágenes.** `tests/fixtures/e14` es de **ajuste** (con él se afinan prompt y reglas); `tests/fixtures/e14-control` (50 actas, 25 GOB + 25 ALC, doble transcripción independiente) es de **control** y solo se usa para la medición final. Ver `tests/fixtures/e14/README.md`.

**Límites conocidos.** `sufragantes_e11` no entra en la suma, así que un dígito mal leído ahí no lo detecta la autoconsistencia. Un acta cuyos jurados escribieron una suma que no cuadra deja la lectura (correcta) como "no cuadra": solo salen DUDOSAS sus discrepancias, salvo que el digitado tampoco cuadre contra el total leído (CRITICAL).

### D3b — casilla vacía = 0, cota, sustitución y mosaico de imagen

**Medición del banco de CONTROL con D3** (50 actas, lecturas reales): 8 errores leídos con seguridad y 6 alertas CRITICAL falsas; solo 2 lecturas se consideraron "no cuadra" porque casi todas quedaron `indeterminada`.

**Diagnóstico (verificado en las lecturas guardadas).**
- El prompt de D3 decía que una casilla de candidato totalmente vacía es `null`. Los jurados dejan vacías las casillas de los candidatos sin votos (significa 0), así que casi toda lectura traía sumandos `null`, quedaba `indeterminada` y sus discrepancias salían CRITICAL (p. ej. `gob-40-001-01-02-018`: la IA leyó 34 en vez de 39, con 5 candidatos en `null`).
- Con sumandos `null` no se detectaban lecturas imposibles: `gob-40-001-02-02-001` (lo ya leído sumaba 223 sobre un total de 215), `gob-40-005-01-02-001` (297 sobre 237), `gob-40-025-01-02-022` (169 sobre 163), `alc-40-001-03-02-003` (176 sobre 170).
- `sufragantes_e11` no entra en la suma: `gob-40-010-02-01-011` leyó 167 (real 161) con la suma cuadrada, y salía CRITICAL.
- Cada lectura consumía ~1.666 tokens de entrada: la API reduce la imagen a ~1568 px de lado largo, así que subir `LADO_MAXIMO` a 2600 no ayudó; en un acta de ~880x2620 los dígitos llegan diminutos.

**Cambios**
1. **Prompt.** Casilla de candidato o de total (blanco, nulos, no marcados, incinerados) totalmente vacía, sin trazos = 0 (convención de los jurados); solo puntos/círculos de relleno = 0; `null` solo si hay trazos que no se leen con certeza; `suma_total` vacía = `null`. Se refuerza: si la suma no cuadra, no cambiar dígitos claros y listar en `dudosas` las casillas con duda. Se aclara que `sufragantes_e11` no entra en la suma y se explica el mosaico.
2. **Mosaico de imagen** (`ClaudeLectorE14::preprocesarMosaico`, ajuste `e14_mosaico`, defecto `true`, `ANTHROPIC_E14_MOSAICO`). En el MISMO mensaje: (a) la imagen completa reducida a 1568 px (encabezado y estructura) y (b) franjas horizontales de ancho completo, de arriba a abajo, a resolución nativa (lado largo ≤ 1568; paso ~1000 px, así que un acta de ~2600 px da 3 franjas; solapamiento 8 % del paso; máximo 5 franjas). Cada imagen va precedida de un texto ("Imagen 1: acta completa reducida", "Imagen 2: franja superior a resolucion completa"...). Solo se hace mosaico si la imagen es vertical y de más de 1568 px de alto; si no (o con el ajuste en `false`) se envía una sola imagen como antes (lado `e14_lado_maximo`). Cada JPEG respeta el tope de 4,5 MB con el bucle existente. Costo esperado: ~4 imágenes de ~1.000-1.600 tokens en vez de 1.
3. **Autoconsistencia** (`ConsistenciaLecturaE14`). *Cota:* si hay sumandos sin leer pero lo ya leído supera `suma_total` (o `votos_urna` si no hay total), la lectura es `no_cuadra` (no `indeterminada`); `evaluar()` devuelve `suma_conocida` y `cota_superada`. Nuevos `cuadraConNulosEnCero()` (¿cuadra si lo sin leer vale 0?, con opción de transcripción *literal*, que conserva el número de las casillas dudosas) y `sustituir()` (copia de la lectura con una casilla puesta al valor digitado).
4. **Regla de sustitución** (`ComparadorE14::clasificar`). Cada discrepancia se clasifica por separado (puede haber una alerta DUDOSA y una CRITICAL en la misma acta):
   - Si lo digitado tampoco cuadra contra el total leído: CRITICAL (se mantiene).
   - Lectura que no cuadra (suma completa o cota): DUDOSA.
   - Lectura que cuadra (sin `null`): CRITICAL.
   - Lectura indeterminada (hay `null`, la cota no se viola): si ya cuadra con los `null` en 0 (o su transcripción literal), es plausible: CRITICAL. Si no, se reemplaza el valor de la IA por lo digitado; si con eso la lectura **pasa a cuadrar** (por casilla, o con todas las sustituciones juntas) el dígito de la IA era el error: DUDOSA; si no la arregla: CRITICAL.
   - `sufragantes_e11`: DUDOSA si el e11 leído difiere de `votos_urna` leído (o urna + incinerados) o no hay urna con qué contrastar; CRITICAL solo si la IA ve e11 = urna (+ incinerados) y el testigo digitó otra cosa.
5. **Relectura.** Además de "no cuadra" (ahora incluye la cota), se dispara cuando alguna discrepancia sale DUDOSA; `relectura.estado_antes` registra el estado real.

**Resultado con las lecturas guardadas del prompt viejo (`--desde-lecturas`, sin API; no prueba el prompt nuevo ni el mosaico).**

| Banco | CRITICAL falsas (antes → después) | No detectados sobre casillas leídas | Lecturas "no cuadra" |
|---|---|---|---|
| Control (50 actas) | 6 → 0 | 0,36 % → 0,36 % | 2 → 4 |
| Ajuste (50 actas) | 0 → 0 | 0,33 % → 0,33 % | 2 → 2 |

Pendiente: medir con la API el prompt nuevo y el mosaico.

## Fase D4 — resiliencia y costo del proveedor de IA

**Motivo.** Un proveedor (OneProvider) devolvió "Service Unavailable"/"Internal Server Exception" en todas las lecturas durante ~20 minutos mientras su endpoint de modelos y saldo respondía. Con el worker de entonces (3 intentos a 60/120 s y luego descarte) un corte así el Día D dejaba sin verificación IA a todas las actas. Además el costo usaba precios fijos por proveedor (2/10 USD por Mtok) que no correspondían al modelo usado.

**Implementado**

| Pieza | Dónde | Resumen |
|---|---|---|
| Cadena de respaldo | `CadenaLectorE14`, `ProveedorIaService::cadena()` / `guardarRespaldo()`, columna `ia_proveedores.prioridad_respaldo` | El activo (o el del `.env`) y después los proveedores de respaldo habilitados, de formato Anthropic y con clave, en orden. Cada uno con su modelo E-14. `LecturaActaService::lector()` devuelve la cadena. |
| Reglas de conmutación | `CadenaLectorE14::clasificar()` | Transitorio (red, timeout, 408, 409, 429, 5xx, 529): 1 reintento breve y al siguiente. 401/403 o clave/URL mal configurada: conmuta de inmediato, abre el circuito y deja alerta (log + auditoría `ia.proveedor.clave_invalida`). 400, JSON inválido, `max_tokens` y refusal: NO conmutan (otro proveedor no lo arregla; el refusal es una lectura válida y cuenta como éxito del proveedor). |
| Cortacircuitos | `CortacircuitosIa`, tabla `ia_proveedor_estado` | Por proveedor (id 0 = `.env`): 5 fallos transitorios en 2 min lo abren 3 min (se salta sin llamarlo); luego semiabierto con UNA llamada de prueba (reserva de 300 s para que dos procesos no prueben a la vez); éxito cierra, fallo reabre. Estado en la BD con `SELECT … FOR UPDATE`, así lo comparten Worker, scripts y panel. Transiciones en log y auditoría `ia.circuito.*`, sin claves. |
| Caída total | `LecturaActaService::aplazarPorCaida()` | Si fallan todos los proveedores la lectura queda **pendiente**, se reencola con 120 s de espera y NO gasta los intentos del Worker (el acta del testigo no se toca ni se rechaza). Tras 6 h desde que se creó la lectura queda `fallida` + `ACTA_ILEGIBLE` para revisión humana. |
| Trazabilidad | columnas `proveedor_id`, `proveedor_nombre`, `modelo_usado`, `conmutada`, `trazabilidad` (JSON de intentos) en `precount_lecturas_ia` | Qué proveedor/modelo produjo cada lectura y todos los intentos (proveedor, resultado, HTTP, error sin claves). `modelo` sigue siendo el del primario (clave de idempotencia). `scripts/evaluar-e14.php` usa la misma cadena e informa el proveedor por foto y el total por proveedor. |
| Precios por modelo | `PreciosIaService`, `config/ia_precios.php`, tabla `ia_precios_modelo` | Precio = sobrescritura en BD por proveedor+modelo > tabla por modelo > desconocido. Casa por prefijo (`claude-opus-5-5-2026…`). El costo usa el modelo que respondió (si no tiene precio, el pedido). Las columnas `precio_*_millon` del proveedor y `ANTHROPIC_PRECIO_*_MTOK` ya no intervienen. |
| Salud | `SaludIaService`, `/api/health`, tablero `/dia-d` | `/api/health` añade `ia` (estado, primario, respaldos disponibles, cola pendiente, alerta) sin nombres ni errores. El tablero muestra una alerta roja si el primario está abierto/en prueba, no queda respaldo o la cola `ia` supera `IA_COLA_ALERTA_UMBRAL` (50). |
| Ajustes de IA | `/ajustes/ia` (permiso `ajustes.ia`) | Cadena de respaldo con orden editable, estado del cortacircuitos por proveedor (con último error y botón Restablecer) y precios por modelo editables. Rutas `PUT …/respaldo`, `PUT …/precios`, `POST …/circuitos/{id}/restablecer` (API y web). |

**Decisiones**

1. **Precios sin inventar.** `config/ia_precios.php` deja `null` los precios de `claude-opus-5-5`, `claude-sonnet-5-5`, `claude-haiku-5-5` y `claude-fable-5-2`: no se conocen con certeza y un valor inventado falsea el costo. **Hay que configurarlos en Ajustes > IA (por proveedor y modelo) antes del Día D**; un revendedor puede cobrar distinto del precio público.
2. **Presupuesto conservador.** Sin precio, el costo se marca `costo_desconocido = 1` y `costo_usd` guarda una estimación con el precio pesimista `conservador` (15/75 USD por Mtok, techo de la familia Opus 4, no el precio de ningún modelo actual). El tope diario cuenta con esa estimación: la falta de precio nunca deja pasar más gasto del permitido (se alcanza antes, no después). `LecturaActaService::lecturasSinPrecioHoy()` cuenta las lecturas afectadas.
3. **Presupuesto de tiempo.** Todos los intentos de una lectura deben terminar antes de que caduque la reserva del trabajo (600 s): presupuesto de 540 s y cada intento recibe como timeout lo que quede. Solo se reintenta en el mismo proveedor un fallo rápido (< 60 s); un timeout pasa directo al respaldo.
4. **Las alertas de clave inválida** van al log y a la auditoría y el circuito queda abierto (visible en Ajustes y en el tablero); no se crea una `precount_validation` porque no es una alerta de un acta.
5. **Sin clave foránea** en `ia_proveedor_estado.proveedor_id` (el 0 representa al proveedor del `.env`).

**Variables nuevas** (`.env.example`): `IA_REINTENTOS_PROVEEDOR`, `IA_PAUSA_REINTENTO_MS`, `IA_CIRCUITO_FALLOS`, `IA_CIRCUITO_VENTANA_MIN`, `IA_CIRCUITO_ABIERTO_MIN`, `IA_CIRCUITO_RESERVA_PRUEBA_S`, `IA_CAIDA_REENCOLAR_S`, `IA_CAIDA_MAX_HORAS`, `IA_COLA_ALERTA_UMBRAL`.

**Pruebas:** `tests/ProveedorIaFailoverTest.php` (primario 503 → respaldo; ambos caen → pendiente y reencolada, acta intacta; 401/403 → respaldo + alerta; refusal, 400 y JSON inválido no conmutan; cortacircuitos abre, semiabierto, cierra y persiste entre instancias; costo por modelo, precio desconocido y presupuesto; salud, `/api/health`, tablero y rutas de ajustes) y, en `tests/LecturaE14Test.php`, la regla e11 con urna que no cuadra (e11 = urna = 189 con suma 187 → DUDOSA; e11 = urna = suma = 187 con testigo 189 → CRITICAL).

**Pendiente:** configurar los precios reales por proveedor y modelo, y dar de alta al menos un proveedor de respaldo con clave en cada instalación (sin respaldo la cadena es solo el primario y una caída deja las lecturas en cola).

## Fase E: Incidencias del testigo y reclamaciones ante jurados (implementada)

Plan original: tabla `incidencias_mesa` con foto y GPS, pantalla en la PWA y alerta en el tablero. La sincronización con `sync.register` ya quedó en la Fase G.

### Fase E — implementada

**Alcance.** El testigo reporta *incidencias* (mesa no instalada, falta de jurados, compra de votos, intimidación, orden público...) y registra las *reclamaciones* que presentó por escrito a los jurados de votación. Coordinación atiende las incidencias; los abogados reciben las reclamaciones. Los escrutinios (E-24/E-26, comisiones) **no** están en esta fase.

**Tablas** (migración `2026_12_08_020_incidencias_reclamaciones.sql`, reflejada en `schema.sql`):
- `incidencias_mesa`: puesto (obligatorio), mesa (NULL = incidencia de todo el puesto), `tipo` (13 valores), `gravedad` (`baja`, `media`, `alta`, `critica`), descripción, `ocurrida_at`, `latitud`/`longitud`, `uuid_cliente` UNIQUE, `estado` (`abierta`, `en_revision`, `escalada`, `resuelta`, `descartada`), `asignada_a`, `resuelta_por`/`resuelta_at`, `nota_resolucion`.
- `reclamaciones_mesa`: mesa, acta vinculada y cargo (opcionales), `causal` (8 valores), `hechos`, `peticion`, `presentada_at`, `respuesta_jurado` (`pendiente`, `aceptada`, `rechazada`, `no_recibida`), `detalle_respuesta`, `recuento_realizado`, `uuid_cliente` UNIQUE, `estado` (`abierta`, `en_revision_juridica`, `escalada`, `cerrada`), `abogado_id`, `nota_juridica`, `cerrada_at`/`cerrada_por`.
- `novedad_evidencias`: fotos de ambas (máximo 5 por novedad), con `sha256`, MIME y tamaño. Viven en la subcarpeta `novedades` del almacén de actas y solo se entregan por el controlador, con guarda.

**Gravedad por defecto** (la fija el servidor según el tipo; el coordinador puede cambiarla): `compra_votos`, `constrenimiento_votante`, `suplantacion_votante`, `intimidacion_testigo` y `orden_publico` = crítica; `irregularidad_conteo`, `mesa_no_instalada` y `falta_jurados` = alta; el resto, media.

**Endpoints** (`NovedadController`):

| Método y ruta | Permiso | Qué hace |
|---|---|---|
| `POST /api/testigos/incidencias` | `diad.actas.create` | Crea una incidencia (mesa con asignación, o puesto con asignación en él). Idempotente por `uuid_cliente` (200 `duplicada` si ya existía). Fotos en base64 (`imagenes`, máx. 5) |
| `POST /api/testigos/reclamaciones` | `diad.actas.create` | Crea una reclamación de una mesa asignada. Valida causal, hechos (10-4000), que el acta sea de esa mesa y que el cargo aplique al territorio |
| `GET /api/testigos/novedades` | `diad.actas.create` | Las incidencias y reclamaciones propias, con su estado |
| `GET /api/internal/incidencias`, `/{id}` | `diad.incidencias.view` | Lista paginada (filtros `estado`, `gravedad`, `tipo`, `municipio_id`, `puesto_id`, `mesa_id`) y detalle con fotos e historial |
| `PATCH /api/internal/incidencias/{id}` | `diad.incidencias.manage` | Estado, gravedad, `asignada_a` y `nota`. Resolver o descartar exige nota de 10 o más caracteres y registra `resuelta_por` y `resuelta_at` |
| `GET /api/internal/reclamaciones`, `/{id}` | `diad.reclamaciones.view` | Igual, con filtros `estado`, `respuesta_jurado`, `causal`, `abogado_id` |
| `PATCH /api/internal/reclamaciones/{id}` | `diad.reclamaciones.manage` | Estado, `abogado_id`, `nota_juridica`, `respuesta_jurado`, `detalle_respuesta`, `recuento_realizado`. Cerrar exige nota jurídica |
| `GET /api/internal/{incidencias,reclamaciones}/exportar` | `.view` | Excel del listado filtrado |
| `GET /api/internal/reclamaciones/{id}/pdf` | `diad.reclamaciones.view` | Ficha PDF para el abogado: mesa, acta vinculada con sus votos, fotos en miniatura e historial |
| `GET /api/internal/novedades/evidencias/{id}` | dueño de la novedad o `.view` | Foto, con verificación del hash (409 si fue alterada) |

**Web**: `/dia-d/incidencias` y `/dia-d/reclamaciones` (tabla filtrable, detalle con fotos, cambio de estado/gravedad/asignación/nota, exportar), con rutas gemelas de las de la API porque la web usa sesión. El tablero `/dia-d` suma una tarjeta con las incidencias abiertas por gravedad, las críticas sin atender y las reclamaciones abiertas y pendientes de respuesta del jurado.

**Permisos y rol.** Nuevos: `diad.incidencias.view`, `diad.incidencias.manage`, `diad.reclamaciones.view`, `diad.reclamaciones.manage` (migración `2026_12_08_021_permisos_incidencias_reclamaciones.sql` y semilla de roles). `admin_campana` y `coordinador` reciben los cuatro; `analista`, los dos `.view`; `testigo`, ninguno (crea con `diad.actas.create` y solo ve lo suyo). Rol nuevo `juridico` (Abogado / apoderado): `diad.reclamaciones.view` y `.manage`, `diad.incidencias.view`, `diad.actas.view` y `diad.tablero.view`; no puede cambiar incidencias.

**PWA del testigo.** Pantalla `/testigos/novedades` (tercer ítem de un menú que pasó a cinco): un formulario con dos modos, *Reportar incidencia* y *Registrar reclamación*, fotos comprimidas, GPS automático en las incidencias y la lista «Mis novedades» (estado del servidor más lo pendiente de envío). Sale por la misma cola offline que las actas (tipos `incidencia` y `reclamacion`, siempre con `uuid_cliente`); un 422 queda en Pendientes como rechazo visible, no se descarta. Si un acta enviada devuelve alertas CRITICAL (p. ej. `SUMA_INVALIDA`), la pantalla del acta ofrece «Registrar reclamación por esta mesa» con la mesa, el cargo, el acta y la causal `error_aritmetico` ya cargados.

**Decisiones y límites.**
- Las incidencias no usan `precount_validations`: su ruta de alertas es pública y exige un acta.
- La llegada sigue sin `uuid_cliente` (su endpoint no es idempotente por uuid).
- La reclamación se presenta por escrito a los jurados *antes de firmar el acta*; la aplicación solo la registra con la foto de la copia recibida como evidencia.
- No hay filtro por campaña: el despliegue es una instalación por campaña.

**Pruebas:** `tests/DiaDETest.php` (permisos, asignación, idempotencia, validaciones, fotos y guarda, gestión por rol, auditoría, exportaciones, alertas públicas e interfaz web) y `tests/js/testigos-novedades.test.js` (cola con IndexedDB simulado).
- Sincronización: registrar `sync.register('enviar-actas')` en el cliente. El listener del service worker ya existe pero nadie lo dispara. Agregar reintento automático con backoff mientras la app esté abierta.

---

## Fase G5 — autenticidad del E-14

**Objetivo.** Detectar anomalías y verificar la autenticidad y originalidad del E-14 en el preconteo: que el formulario sea de esa mesa y corporación, que no se haya reutilizado ni sustituido, y que coincida con lo que la Registraduría publicó.

### Hechos verificados (50 mesas reales de Arauca 2023, dos copias físicas por mesa)

- El QR del E-14 es el **base64 de exactamente 32 bytes opacos** (cifrado/firma de la Registraduría): no se puede descifrar ni es un hash de los códigos impresos.
- Los **16 primeros bytes son idénticos en las dos copias físicas** (delegados/divulgación y claveros/escrutinio) de la misma mesa y corporación (50 de 50); los 16 últimos cambian por copia. Por eso `huella_formulario` = hex de los 16 primeros bytes identifica el formulario de una mesa y corporación; `huella_copia` (los 16 últimos), la copia física.
- Código de barras Code39 (arriba, con su número impreso): `7` + dígito de corporación (1 = gobernación, 3 = alcaldía; otros desconocidos) + 6 dígitos de serial + dígito de copia (1 = claveros, 2 = delegados) + `010102`. El serial **no** corresponde a la posición de la mesa en la DIVIPOL: no sirve para validar la mesa. **Pendiente:** la librería de QR no lee Code39 y no se implementó un lector; `codigo_barras` queda en `null` (la IA podría leer el número impreso más adelante).
- Decodificación en PHP puro con `khanamiryan/qrcode-detector-decoder` (MIT, sobre GD): directo 6/50; recortando la esquina superior izquierda (35 % del ancho x 16 % del alto) y escalando x2, luego x3, luego recorte 40 % x 20 % x1, 49/50 (~1,4 s por imagen en la prueba de concepto). Para fotos de celular con perspectiva se añade la imagen completa reducida a 1.600 px en las cuatro orientaciones. Con `CodigosE14Service` sobre las 100 actas reales de prueba (`tests/fixtures/e14` y `e14-control`): **100/100 con QR válido**, ~1,2 s por imagen en promedio (95 con el recorte x2, 4 con el recorte 40 % x1 y 1 con la imagen completa girada 90 grados). De los 39 PDF de GOB/001/01/01, 38 se decodificaron; en uno el extractor de imágenes falla (`stream Flate corrupto`, limitación de `ActaPdfImagen`).

### Flujo

1. Al guardar las fotos de un acta (`PrecountController::storeActa`, fuera de la transacción y con `try/catch` como la lectura de IA), se encolan en la cola **`autenticidad`** un trabajo `autenticidad:procesar` por foto y uno `autenticidad:cotejar` por acta. La lectura de IA y la autenticidad son independientes.
2. `AutenticidadService::procesar`: lee el QR (`CodigosE14Service`), calcula la huella perceptual (dHash), lee el EXIF (`exif_read_data`), calcula la distancia del GPS enviado con el acta al puesto (haversine) y guarda una fila en `acta_autenticidad` (UNIQUE por evidencia, idempotente). Después genera las alertas.
3. `CotejoOficialService`: compara con la tabla `e14_oficiales` (los E-14 publicados importados con `scripts/cotejar-e14-oficial.php`), al importar y cuando llega un acta nueva.
4. Las alertas críticas pasan el acta a OBSERVADA con `ActaEstadoService::observarPorAlerta` (misma regla que la lectura de IA: un acta VALIDADA no cambia de estado sola). **Una alerta por acta y tipo** (`AlertaActa`): repetir el análisis no las duplica ni reabre las resueltas.
5. Las alertas de autenticidad (`PrecountValidation::TIPOS_AUTENTICIDAD`) no son de IA, pero se ocultan igual que estas al público y al testigo (`TIPOS_RESERVADOS`, usado por `sqlSinIa()`).
6. En la PWA, al elegir la foto del acta, si el navegador tiene `BarcodeDetector` y ninguna foto muestra el QR, se avisa sin bloquear el envío. El EXIF se pierde cuando la PWA recomprime la foto; los chequeos de EXIF aplican a las fotos que llegan con él.

### Alertas

| Tipo | Gravedad | Regla |
|---|---|---|
| `QR_NO_DETECTADO` | WARNING | Todas las fotos analizadas, ninguna con QR |
| `QR_INVALIDO` | CRITICAL | Hay QR, no es base64 de 32 bytes, y ninguna otra foto del acta tiene uno válido |
| `QR_DUPLICADO_OTRA_MESA` | CRITICAL | La misma `huella_formulario` en un acta de otra mesa u otro cargo, o en el E-14 publicado de otra mesa |
| `QR_CAMBIA_EN_MESA` | CRITICAL | Otra foto del mismo cargo y mesa con `huella_formulario` distinta |
| `FOTO_DUPLICADA` | CRITICAL | SHA-256 idéntico, o huella perceptual a `autenticidad.hamming_max` bits o menos (8 de 256), en otra mesa |
| `FOTO_EDITADA` | WARNING | EXIF `Software` contiene un editor de `autenticidad.editores` (configurable por `AUTENTICIDAD_EDITORES`) |
| `FOTO_FUERA_DE_JORNADA` | WARNING | EXIF fuera de [día de la elección 00:00, día siguiente 06:00] |
| `CAPTURA_LEJOS_DEL_PUESTO` | WARNING | GPS del envío a más de 500 m del puesto (`AUTENTICIDAD_DISTANCIA_MAX_M`) |
| `E14_NO_COINCIDE_OFICIAL` | CRITICAL | La huella de la foto difiere de la del E-14 publicado para la mesa y corporación |
| `VOTOS_DIFIEREN_PUBLICACION` | CRITICAL | Los votos digitados vigentes difieren casilla a casilla de los votos leídos con IA del E-14 publicado |

### Desviaciones y decisiones

- **dHash de 256 bits (16x16), no de 64.** Con 8x8 las actas reales son casi todo tabla blanca: 517 de 4.950 pares de actas distintas quedaban a 4 bits o menos (falsos positivos masivos). Con 16x16 la distancia mínima entre actas distintas fue 16; la misma foto reescalada queda a pocos bits. `acta_autenticidad.phash` es `CHAR(64)` y el umbral por defecto, 8 bits.
- **Cobertura del cotejo:** solo gobernación (`GOB`) y alcaldía (`ALC`), que son las corporaciones con QR verificado; los demás cargos devuelven `no_aplica`.
- **Dependencia nueva:** `khanamiryan/qrcode-detector-decoder` (excepción registrada en `docs/DISENO-MAESTRO.md`). Sin `vendor/` la aplicación arranca y esas fotos no cuentan como "sin QR".
- **`ActaEstadoService::observarPorAlerta`** es público y replica `LecturaActaService::observar` (privado): quedó sin tocar el servicio de D3; conviene que `LecturaActaService` lo use cuando D3 termine.
- **Adjuntar fotos a una novedad (pendiente de la Fase E):** `POST /api/testigos/incidencias/{id}/evidencias` y `/reclamaciones/{id}/evidencias`, solo el autor, máximo 5 en total, idempotente por SHA-256 de la foto, con auditoría; botón "Adjuntar foto" en "Mis novedades" de la PWA (requiere red).

### Límite honesto

**Sin la clave de la Registraduría no se puede certificar criptográficamente un QR.** Esta fase detecta formatos inválidos, reutilización de formularios y fotos, sustitución en la misma mesa, ediciones evidentes y fotos tomadas lejos del puesto o fuera de jornada. Un falsificador que copie un QR real de otra mesa se detecta; uno que reutilice el QR **de la propia mesa** en un formulario alterado solo se descubre **cotejando con el E-14 publicado** (huella y votos). La originalidad se confirma con ese cotejo, y la lectura de votos del oficial es de IA, por lo que toda discrepancia debe verificarse contra el PDF antes de reclamar.

## Fase K: anomalías y conciliación de resultados (implementada)

Regla rectora: la IA apoya, nunca inventa resultados ni sustituye validaciones matemáticas verificables. Esta fase es **100 % determinista, explicable y auditable**; cada hallazgo es un indicio para revisión humana y no cambia el resultado del preconteo.

### Qué se hizo
- `app/Services/Anomalias/ReglasMesa.php` (puro, sin BD): participación imposible (CRITICAL), atípica (WARNING; puntaje z modificado 0,6745·(x-mediana)/MAD > k=3,5, mínimo 4 mesas comparables, diferencia mínima de 10 puntos para no alertar cuando el MAD es 0, o > 95 %), concentración extrema, cero votos atípico, resultados clonados (CRITICAL), nulos y no marcados altos. `Estadistica.php`: mediana, MAD, CDF y p-valor chi-cuadrado propios (Lanczos + serie/fracción continua), prueba del último dígito. `ConciliacionService.php`: matriz de fuentes (digitado vigente, versiones de otros testigos, última lectura de IA, E-14 oficial) y estado `conciliada` / `una_fuente` / `discrepante`. `ContextoActas.php` carga el acta vigente (VALIDADA o la versión más alta; REEMPLAZADA es historia). `AnomaliasService.php` orquesta, persiste y encola.
- Tablas `anomalias` (huella única sha256 de tipo|nivel|ámbito|cargo; se actualiza el detalle sin duplicar y no se reabre lo revisado salvo acta vigente nueva) y `conciliacion_mesas` (migración `2026_12_08_050`). Tres tipos nuevos en `precount_validations.tipo` (`PARTICIPACION_IMPOSIBLE`, `RESULTADOS_CLONADOS`, `DIFERENCIA_FUENTES`, constante `TIPOS_ANOMALIA` dentro de `TIPOS_RESERVADOS`: no salen en la ruta pública); las anomalías CRITICAL de mesa crean la alerta del acta y la pasan a OBSERVADA (`AlertaActa` y `ActaEstadoService::observarPorAlerta`).
- Ejecución: cola `anomalias` (`anomalias:mesa`, `anomalias:puesto`) encolada con antirrebote desde `ActaEstadoService::registrarVersionNueva` y `resolver` (sin tocar el controlador de la API) y tras la lectura de IA y el cotejo oficial (Worker); pasada completa `php scripts/anomalias.php --recalcular-todo [--cargo=ID]`, cron cada 5 minutos (`deploy/cron/plataforma`) y trabajador `plataforma-worker@anomalias`.
- Web: `/dia-d/anomalias` (filtros por tipo, severidad, municipio y estado; revisión con nota de 10 caracteres o más, auditada), `/dia-d/conciliacion`, tarjeta en el tablero, menú Día D y exportación a Excel.
- Pruebas: `tests/AnomaliasTest.php`.

### Decisiones y límites
- Participación = sufragantes / votantes habilitados de la mesa; sin habilitados la mesa no se juzga.
- Último dígito: solo nivel municipio (INFO) y es un indicio débil; la consulta usa `mesa_cargo_status` como acta vigente.
- **Punto de extensión (no implementado)**: desviación del puesto frente a su histórico. No hay histórico cargado; cuando exista, añadir una regla de nivel `puesto` en `AnomaliasService::procesarPuesto` (el ENUM `anomalias.nivel` ya admite `puesto`).
- Nulos y no marcados exigen al menos 30 votos en urna (umbral extra `ANOMALIAS_NULOS_MIN_URNA`), para no alertar por un solo voto en mesas diminutas.
- Rendimiento medido en la BD de pruebas: 5.000 mesas sintéticas, `--recalcular-todo` en unos 2 s (objetivo < 60 s).
- Se corrigió `database/schema.sql`: tenía dos líneas sueltas (`CREATE TABLE IF NOT EXISTS se pueden repetir.` y `CREATE TABLE IF NOT EXISTS.`) heredadas de fases anteriores.

## Fase C-electoral – Implementado / desviaciones

Tres trabajos: la semilla de municipios DANE, la gestión de elecciones, cargos y candidatos, y dos perfiles nuevos del importador DIVIPOL.

### 1. Semilla de municipios DANE

- **Fuente:** DANE, "DIVIPOLA - Códigos municipios", dataset abierto de datos.gov.co (`gdxc-w37w`), corte al 30/12/2024, descargado el 2026-12-07. Copia en `database/seeds/data/divipola_municipios_dane_2024.csv` (ver el README de esa carpeta).
- **Resultado:** `database/seeds/03_municipios_dane.sql` con **1.122 registros** (1.104 municipios, 1 isla —San Andrés— y 18 áreas no municipalizadas), sin códigos repetidos. Se genera con `php scripts/generar-seed-municipios.php` (solo CLI, valida cada campo y aborta ante un código repetido o mal formado); no se edita a mano.
- **Forma:** un `INSERT ... SELECT ... ON DUPLICATE KEY UPDATE` por municipio sobre la clave única `codigo`; `departamento_id` sale de una subconsulta por código de departamento. `nombre` va en formato de título con tildes (`Medellín`, `Bogotá, D.C.`), `nombre_oficial` conserva el texto del DANE en mayúsculas y el importador DIVIPOL resuelve por nombre contra ambos. `metadata` guarda `{tipo_dane, latitud, longitud}` de la cabecera (no hay columnas de coordenadas en `municipios`). Al repetir la carga se fusiona la metadata y no se pisan `codigo_registraduria`, `poblacion` ni claves ajenas.
- **Desviación:** `municipios.tipo` es `VARCHAR(20)` y el comentario del esquema habla de `corregimiento_departamental` (27 caracteres, no cabe). Las áreas no municipalizadas usan `corregimiento`; el tipo original del DANE queda en `metadata.tipo_dane`.
- **Instalación:** `scripts/setup.sh` y `.github/workflows/php.yml` ya cargaban `database/seeds/*.sql` en orden alfabético (01 roles, 02 departamentos, 03 municipios): solo se dejó el orden documentado en un comentario. En una base que ya tiene tablas las semillas no se cargan; para agregar los municipios basta `mysql ... < database/seeds/02_departamentos_dane.sql` y `03_municipios_dane.sql` (idempotentes).
- **Pruebas:** como las demás suites borran estas tablas, hay una suite propia, `tests/SemillasDaneTest.php` (22 pruebas): carga los `.sql` tal cual y verifica 33 departamentos, 1.122 municipios (> 1.100), códigos únicos y bien formados, 05001 = Medellín, 11001 = Bogotá, 88001 = San Andrés, Arauca con sus 7 municipios, idempotencia sin pisar datos propios y que el SQL versionado sea idéntico al que genera el script desde el CSV.

### 2. Elecciones, cargos y candidatos

**Lo que ya existía y se respetó:** `elections` (`year`, `tipo`, `fecha`, `nombre`, `activa`), `election_positions` (`tipo`, `nombre`, `nivel`) y `candidates` (`nombre`, `partido_politico`, `numero_tarjeton`, `foto_url`, `activo`). No se cambió el esquema; la única migración es de permiso.

**Decisiones por lo que soporta el esquema:**

- **Estado de la elección:** no hay columna `estado`; la bandera es `activa`. Es la que usan `GET /preconteo/elecciones` y el tablero del Día D (`WHERE activa = 1`). **Una sola activa a la vez:** activar una (botón, `POST .../activar`, `activa=true` al crear o al editar) desactiva las demás en la misma transacción. Desactivar es posible y deja cero activas. Las instalaciones que ya tengan varias activas no se tocan hasta que se active una.
- **Circunscripción:** solo existe `nivel` (nacional, departamental, municipal) en el cargo. No hay cargo por municipio ni territorio: una "Alcaldía de Bogotá" es un cargo con ese nombre. Para una elección con alcaldías de todo el país habría que crear un cargo por municipio. **Pendiente de diseño** (columna de territorio en el cargo, o un cargo por corporación con candidatos por circunscripción).
- **Voto en blanco:** hoy no es un candidato. En el E-14 es un total (`votos_blanco`) que la IA lee y la pantalla de revisión muestra, pero que `precount_records` no guarda. Se rechaza crear un candidato llamado "voto en blanco" (422). **Pendiente:** guardar `votos_blanco` en el acta (columna y captura) si se quiere sumarlo a los resultados.
- **Listas con voto preferente:** el esquema no tiene lista ni voto preferente. Una lista se carga como un candidato más con el número de la lista como número de tarjeton; el número de candidato dentro de la lista no se puede modelar y la plantilla no lo trae.
- **Números únicos por cargo:** `01` y `1` son el mismo número; se comprueba con el cargo bloqueado (`FOR UPDATE`) para que dos altas simultáneas no lo repitan. El número es obligatorio (sin número el lector de E-14 no puede ubicar al candidato).

**Reglas (en `EleccionService`, compartidas por API y web):** número duplicado en el cargo o nombre de cargo repetido en la elección → 422; no se borra una elección o un cargo con actas (409) ni un candidato con votos o agregados (409, "desactívelo"); el candidato desactivado deja de salir en `/preconteo/candidatos`. Un cargo sin actas se borra con sus candidatos.

**API** (permiso nuevo `electoral.configurar`: `admin_campana` por la migración `2026_12_07_020` y el seed 01; `super_admin` por `*`; coordinador y testigo reciben 403):

| Método y ruta | Qué hace |
|---|---|
| `GET/POST /api/electoral/elecciones`, `GET/PUT/DELETE .../{id}` | listar (con contadores de cargos, candidatos y actas), crear, ver con sus cargos, editar, borrar |
| `POST .../elecciones/{id}/activar`, `.../desactivar` | marcar la única activa |
| `GET/POST .../elecciones/{id}/cargos`, `GET/PUT/DELETE /api/electoral/cargos/{id}` | cargos |
| `GET/POST .../cargos/{id}/candidatos` (`solo_activos=1`), `PUT/DELETE /api/electoral/candidatos/{id}` | candidatos (`activo=false` los desactiva) |
| `POST .../elecciones/{id}/candidatos/importar` | importación masiva (multipart `archivo`, `modo` = simulacion por omisión o real) |
| `GET /api/electoral/candidatos/plantilla` | plantilla CSV |

**Importación masiva** (`CandidatosImportService`, reutiliza `LectorTabular`): CSV (coma, `;` o tabulador; UTF-8 o Windows-1252) o XLSX/XLS, hasta 5 MB y 5.000 filas, en la misma petición. Columnas `cargo` (nombre o tipo de un cargo que ya existe), `numero`, `nombre` y `partido` opcional. Idempotente por (cargo, número): igual → sin cambio, distinto → actualiza, nuevo → crea. Los errores de fila (cargo inexistente o ambiguo, campos vacíos, número repetido en el archivo, voto en blanco) no abortan el resto. La simulación no escribe; el modo real aplica todo en una transacción. No crea cargos ni borra candidatos.

**Web** (rutas propias con sesión, no llaman a `/api`): `/electoral/elecciones` (listado y alta) → `/electoral/elecciones/{id}` (editar, activar, cargos, importación con `assets/js/importar-candidatos.js` y plantilla) → `/electoral/cargos/{id}` (candidatos: alta, edición con `?editar=ID`, activar/desactivar, borrar). El menú lateral muestra "Elecciones" solo con `electoral.configurar`. Cada formulario manda `_form` para que, si falla la validación, solo ese formulario recupere lo escrito. CSS recompilado.

**Observación (sin cambio):** el contexto que `LecturaActaService` manda a la IA incluye también los candidatos desactivados del cargo (están impresos en el tarjetón); el catálogo público del preconteo solo los activos.

**Pruebas:** `tests/EleccionesTest.php` (107 pruebas): permisos, CRUD y validaciones, una sola activa, no borrar con votos ni actas, importación (simulación sin escrituras, idempotencia, CSV, CSV `;` Windows-1252 y XLSX), un acta completa con candidatos creados por la API que se valida y sale en `/preconteo/resultados`, el contexto del lector E-14 con esos candidatos, las pantallas web y la migración. Registrada en `tests/run.php`.

### 3. Perfiles `divipole_2023` y `mesas_por_puesto`

Fuente: dataset `mv2e-prx5` de la Registraduría ("Divipole Elecciones Territoriales 2023 con georreferenciación"), copia en `database/seeds/data/divipole_puestos_2023.csv` (12.922 filas). No trae códigos de puesto ni mesas. Código nuevo en `config/divipol.php`, `PerfilesDivipol` (campo `tipo` del perfil) y el trait `app/Services/Divipol/ImportaPorNombre.php`, que usa `DivipolImportService`.

- **`divipole_2023`** (`tipo` = `puestos_sin_codigo`): departamento y municipio por nombre normalizado (con variantes: sin paréntesis, sin artículo, partes separadas por guion, y `alias_municipios` para los 31 que el DANE escribe distinto; más el alias de departamento `NORTE DE SAN`, truncado en el dataset). El puesto se empareja por **municipio + nombre normalizado**; si no existe se crea con código sintético **DANE(5) + `S` + 3 caracteres base 36** del hash del nombre normalizado (si el sufijo está ocupado se prueba el siguiente), con `metadata` `{"codigo_sintetico": true, "fuente": "divipole_2023"}`. No crea mesas y avisa `puesto_sin_mesas`. Un puesto que ya existe solo recibe lo que le falta (dirección, comuna, coordenadas). La comuna (`01COMUNA 1 POPULAR`) va a `barrio` y a una zona electoral de tipo `comuna` o `corregimiento` con código `DANE(5) + C + prefijo` (8 caracteres: la `C` evita choques con las zonas oficiales de 7).
- **`mesas_por_puesto`** (`tipo` = `mesas_por_puesto`): CSV con `codigo_puesto` o `municipio` + `nombre_puesto` (opcionales `departamento` y `codigo_municipio`; si el nombre del municipio se repite y no hay departamento, error de fila), `numero_mesas` y `potencial` opcional. No crea puestos; crea las mesas 1..N con el mismo formato de `mesas.numero` (`001`) y actualiza `votantes_habilitados` y `numero_mesas`.
- **Reconciliación:** cuando un archivo con códigos reales (`registraduria_oficial`, `esri_2026`, `detalle_mesas`) trae un puesto cuyo código no existe y hay uno sintético del mismo municipio con el mismo nombre normalizado, el sintético recibe el código real. Conserva el `id`, las mesas y las asignaciones; la metadata pasa a `codigo_sintetico: false` con `codigo_sintetico_anterior`. Se avisa como `puesto_reconciliado`. Reimportar `divipole_2023` después empareja con el código real y no recrea el sintético.
- **Resultado con el archivo real (simulado y real):** 12.915 puestos y 1.019 zonas de comuna, 0 errores, 7 filas repetidas avisadas (mismo municipio y mismo nombre: se usa la primera), 1.121 de los 1.122 municipios con puestos. Segunda importación: todo "sin cambio". Simulación en ~2 s y real en ~14 s.
- **Corporaciones:** ALCALDE, GOBERNACIÓN, CONCEJO, ASAMBLEA y JAL son marcas 0/1 (en el puesto se vota para esa corporación) y CANTIDAD ELECCIONES es su suma. El perfil **no** las usa como número de mesas: van a `puestos_votacion.metadata` como `{"corporaciones": ["ALCALDE", "GOBERNACION", ...]}` (sin tilde), y en un puesto que ya existe se fusionan sin tocar las demás claves.
- **Coordenadas (todos los perfiles):** el rango válido es lat -4,3 a 13,6 y lon -82 a -66 (San Andrés queda dentro). Una coordenada numérica fuera de rango (por ejemplo la latitud 6196530000000000 de Tame / PUERTO SAN SALVADOR) deja latitud y longitud en NULL y registra el aviso `coordenadas_invalidas`; la fila no se rechaza y no se intenta adivinar el valor. Con el archivo real son **8 filas con coordenadas anuladas**.
- **Límite conocido:** si el archivo oficial escribe el nombre del puesto distinto al de `divipole_2023`, no empareja y el puesto queda duplicado (uno sintético sin mesas y otro oficial). Se revisa con la simulación y los avisos `puesto_sin_mesas`.
- **Pruebas:** sección 12 de `tests/DivipolImportTest.php` (47 pruebas nuevas, 151 en total) con fixtures `divipole_arauca.csv` (21 puestos de Arauca, más una fila repetida y un municipio inexistente), `mesas_arauca.csv`, `oficial_arauca_esri.csv` y `oficial_arauca_registraduria.csv`.

**Procedimiento recomendado para Arauca** (y cualquier departamento):

1. **Municipios:** ya vienen sembrados (`03_municipios_dane.sql`); no hay que hacer nada.
2. **`divipole_2023`:** subir el CSV de la Registraduría (o solo las filas del departamento), simular y confirmar. Crea los puestos con código sintético y coordenadas.
3. **`mesas_por_puesto`:** subir el CSV mínimo con `numero_mesas` y `potencial` por puesto. Crea las mesas y deja los puestos listos para asignar testigos.
4. **Archivo oficial** cuando llegue (`registraduria_oficial` o `esri_2026`): simular y confirmar. Los puestos con el mismo nombre pasan a su código real sin perder mesas ni asignaciones; los que no coincidan por nombre quedan como duplicados y hay que revisarlos.

**Pendientes:** el voto en blanco y el territorio del cargo (ver arriba); confirmar con el archivo oficial los encabezados de `registraduria_oficial`; decidir si se desactivan automáticamente los puestos sintéticos que el archivo oficial no reconcilió.

---

## Fase C – Implementado / desviaciones

Implementada completa (C1 a C5). Migraciones 2026_12_07_010 a 013; suite `tests/TestigosTest.php` (190 pruebas).

**Decisiones y desviaciones**

- **Login por cédula:** `POST /api/auth/login` acepta `cedula` + `password` además de `email` (solo para usuarios con rol testigo; el login por correo no cambia). Si el testigo no tiene correo se crea uno técnico `<cedula>@testigos.invalid` (`users.email` es obligatorio y único). La PWA tiene un solo campo «Cédula o correo»: con «@» envía `email`, si no `cedula`.
- **Código de acceso:** es una clave nueva aleatoria de 8 caracteres (sin 0/O/1/I/l) emitida por «restablecer clave»; invalida la anterior y cierra las sesiones. Se devuelve una sola vez. La credencial masiva con `con_codigo=1` (exige `testigos.manage`) emite un código por testigo y lo imprime.
- **Importación masiva:** los testigos nuevos NO reciben clave conocida (comparten el hash de un secreto aleatorio descartado); el coordinador emite códigos después. Cédula repetida en el archivo = error de esa fila (prevalece la primera). La columna «municipio» es el municipio de residencia (nombre o código DANE; advertencia si no resuelve). Más de `testigos.umbral_en_linea` (2000) filas van a la cola `importaciones` (trabajo `testigos:importar`). Bitácora en `testigo_importaciones`.
- **Desasignar:** `DELETE /api/testigos/{id}/asignaciones/{asignacionId}` (el plan decía DELETE sobre `/asignaciones`); borra la fila. Dar de baja (`DELETE /api/testigos/{id}`) conserva la historia: perfil `retirado`, `campana_user.is_active = 0` y asignaciones inactivas. Al asignar una mesa se libera una fila inactiva que bloquee el UNIQUE (campaña, mesa, tipo). El `{id}` de testigo es `testigo_perfiles.id`.
- **Permisos:** `testigos.view` y `testigos.manage` para `admin_campana` y `coordinador` (migración 012 idempotente + seed 01). La llegada exige `diad.actas.create`.
- **Cobertura:** una mesa cuenta como cubierta si tiene testigo principal activo directo o su puesto tiene un principal de puesto completo. Suplentes y remanentes no cuentan. Índice nuevo `testigo_asignaciones_cobertura_index`. Gestión web en `/gestion/testigos` y `/gestion/puestos/{id}` (`/testigos/*` es la PWA pública).
- **Llegada:** `POST /api/testigos/llegada` (latitud/longitud opcionales, `puesto_id` y `registrada_at` opcionales para la cola sin conexión). Aviso `fuera_de_rango` si supera `TESTIGO_LLEGADA_RADIO_M` (300 m); la primera llegada prevalece y solo se mejora si no traía GPS. `/testigos/mis-mesas` añade `puesto_id` por mesa y `llegadas` y `radio_m` (aditivo, la PWA ignora lo que no usa). El panel cuenta por defecto asignaciones `principal`.
- **PDF:** `PdfService::desdeVista()` extraído de `ReporteService::escribirPdf`. Credenciales A5 horizontal, una por página y por (testigo, puesto); máximo `testigos.credenciales_max` (500) por PDF.
- **Listado Registraduría:** columnas en `config/testigos.php` (`registraduria_columnas`: cédula, nombres, apellidos, teléfono, departamento, municipio, puesto, mesa, tipo). No hay plantilla oficial: ajustar ese arreglo cuando se conozca el formato.
- **Tablero del Día D:** widget de cobertura y llegadas (solo con `testigos.view`, limitado al departamento de la campaña si lo tiene; 10 puestos con pendientes).

**Pendientes:** formato oficial de la Registraduría; envío de códigos por SMS/WhatsApp; pruebas de carga con ~120.000 mesas reales (el EXPLAIN se verificó con el fixture de prueba).
## Riesgos

| Riesgo | Mitigación |
|---|---|
| La IA lee mal un número con seguridad | Es solo un segundo lector, se exige `null` ante la duda, el banco de pruebas es una condición para activarla y siempre decide un humano |
| Límites de uso de la API el día D | Varios procesos en la cola, reintentos, prueba de carga y el interruptor de apagado |
| Costo descontrolado | Tope diario en USD e idempotencia por foto |
| Los testigos actuales pierden sus mesas al activar la Fase A | Desplegar A junto con la asignación de C2, o asignar a los testigos antes de desplegar |
| Las pruebas borran datos de la base de `.env` | Usar siempre una base de pruebas (`DB_DATABASE=gestion_campanas_test`) |
| El formato DIVIPOL cambia entre elecciones | Mapeo de columnas en `config/divipol.php` y modo simulación |

## Decisiones pendientes del usuario

1. **Cómo se conecta a Claude.** El SDK oficial de PHP (`anthropic-ai/sdk` con guzzle) es lo recomendado, pero agrega dependencias a la regla de usar Composer solo para dompdf y PhpSpreadsheet. La alternativa es cURL directo con `ext-curl`.
2. **Modelo de la IA.** Por defecto, Claude Opus 5.5. El cambio a Sonnet 5.5 se decidiría con los datos del banco de pruebas.
3. **Asignación de testigos:** por mesa, por puesto o ambas. El plan soporta las dos.
4. **Archivo DIVIPOL real** y **plantilla de testigos de la Registraduría**, para fijar los formatos.
5. **Permiso para validar actas:** si se le da `diad.actas.validate` a `coordinador` y `admin_campana`.
6. **Fotos reales de E-14** para el banco de pruebas.
