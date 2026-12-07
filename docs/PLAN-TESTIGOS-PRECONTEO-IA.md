# Plan: Testigos, preconteo e IA para leer los E-14

**Fecha:** 2026-12-07 · **Rama base:** `migracion-php-mvc` · **Estado:** APROBADO 2026-12-07 (inicia por Fase 0 + A)

**Decisiones tomadas (2026-12-07):**
- **Conexión a Claude:** con el SDK oficial de PHP (`anthropic-ai/sdk` + `guzzlehttp/guzzle`).
- **Asignación de testigos:** por mesa o por puesto.
- **Validar actas:** el permiso `diad.actas.validate` pasa a `coordinador` y `admin_campana` (se implementa en la Fase A).
- **Modelo de IA:** Claude Opus 5.5 por defecto. Se confirma con el banco de pruebas.

**Alcance:** la fase de testigos y el preconteo del día D. **Los escrutinios (E-24, E-26, reclamaciones y comisiones) quedan fuera de este plan**, por decisión del 2026-12-07.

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

**Dependencias nuevas** (autorizadas por el usuario): `anthropic-ai/sdk ^1.17` y `guzzlehttp/guzzle ^7` (instaladas v1.17.0 y 7.17.4).

### Mejora posterior (D2, no entra en la primera versión)

**Prellenado:** con conexión, la PWA mostraría la lectura de la IA para que el testigo solo confirme. Queda fuera de la primera versión porque rompe la independencia de las dos lecturas: el testigo tendería a aceptar lo que proponga la IA. Se puede ofrecer solo a los coordinadores.

## Fase E (opcional, después de C): Incidencias y sincronización

- Tabla `incidencias_mesa` (falta de jurados, mesa cerrada, irregularidad, intimidación u otra), con foto y GPS. Pantalla en la PWA y alerta en el tablero.
- Sincronización: registrar `sync.register('enviar-actas')` en el cliente. El listener del service worker ya existe pero nadie lo dispara. Agregar reintento automático con backoff mientras la app esté abierta.

---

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
