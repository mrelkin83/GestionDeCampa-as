# Diseño maestro v1.3: Plataforma de gestión de campañas y control electoral

**Fecha:** 2026-12-07
**Estado:** aprobado por el usuario el 2026-12-07
**Escenario inicial:** Arauca. Horizonte: elecciones territoriales de 2027.
**Reemplaza a:** las propuestas V1.0 (dos productos SaaS), V1.1 (solo inteligencia electoral) y V1.2 (plataforma integral SaaS). Este documento las consolida.
**Plan de ejecución vigente:** [`PLAN-TESTIGOS-PRECONTEO-IA.md`](PLAN-TESTIGOS-PRECONTEO-IA.md). Este diseño no lo reemplaza; le añade fases (sección 8).

---

## 1. Decisión

1. **Base funcional: V1.2 integral.** Es la que describe lo que ya existe: CRM de votantes, finanzas con topes del CNE, comunicaciones, eventos, testigos, preconteo y lectura de E-14 con IA. La V1.1 exigía borrar módulos funcionales y la V1.0 exigía partir el monolito en dos productos. Ninguna de las dos le aporta al Día D.
2. **No hay SaaS ni multitenant. Cada campaña tiene su propia instalación en su propio VPS**, con su base de datos MySQL, su almacenamiento de actas, sus claves de API y su presupuesto de IA.
3. **De la V1.1 se adopta la disciplina:** el Día D manda, el producto se mide por la procedencia demostrable de cada cifra, y no se infiere intención de voto ni se hace microsegmentación.
4. **De la V1.0 se adopta la modularidad:** cada instalación puede activar o desactivar módulos (por ejemplo, una campaña que solo contrata testigos y preconteo).
5. **El stack se mantiene:** PHP 8 con POO y MVC propio sin frameworks, MySQL, Tailwind y JavaScript vanilla, con PWA para los testigos. No se migra a PostgreSQL ni se introducen Redis, balanceadores ni WebSockets: el tablero usa SSE y la cola usa MySQL.
6. **Los escrutinios quedan fuera de alcance por ahora.** Solo hay preconteo informativo.

### Por qué una instalación por campaña

| Ventaja | Consecuencia |
|---|---|
| Aislamiento físico entre campañas | Desaparece la capa multitenant, el componente más complejo y riesgoso de las propuestas. Ningún error de código cruza datos entre campañas. |
| Sin vecinos ruidosos el Día D | La carga de una campaña no degrada a otra. |
| Costos separados | Cada instalación usa su propia clave de IA con su propio tope diario. |
| Ley 1581 más limpia | Cada campaña es responsable del tratamiento; el operador de la plataforma es encargado. |

**Costo asumido:** hay N instalaciones que instalar, actualizar, migrar, respaldar y vigilar. Eso obliga a automatizar la operación (sección 6). Un VPS sigue siendo un punto único de falla; la mitigación también está en la sección 6.

**Multi-campaña interna:** el código actual usa `campana_id` en 15 tablas. **Se conserva.** Dentro de una instalación puede haber varias campañas del mismo cliente, por ejemplo un candidato a la gobernación y su lista a la asamblea. No se agregan entidades de "organización contratante", "plan" ni "administrador SaaS".

---

## 2. Principios rectores

1. El Día D es el escenario de máxima exigencia.
2. **La recepción de actas nunca depende de la IA.** La IA corre en un worker aparte (cola `ia`), después de que el acta queda guardada.
3. Los originales se conservan sin modificar, con hash SHA-256. Los derivados nunca los reemplazan.
4. La aritmética la valida código determinista, no la IA.
5. La IA no inventa cifras: si un campo es ilegible, devuelve nulo y el acta va a revisión humana.
6. Ninguna versión sobrescribe a otra. Cada cifra consolidada se puede rastrear hasta su foto, su lectura y sus validaciones.
7. Una anomalía es un indicio, no una declaración de fraude.
8. Funcionamiento con conectividad limitada: la PWA guarda las actas offline y sincroniza.
9. No hay dependencia irreversible de un proveedor de IA: hay una interfaz `LectorE14` con implementaciones intercambiables.
10. Ninguna regla es exclusiva de Arauca: territorio, elecciones y umbrales son configuración.

---

## 3. Arquitectura funcional

Una aplicación con dos subsistemas que comparten código e infraestructura, pero con permisos separados.

### Subsistema A: Gestión de campaña
Campañas y candidatos, usuarios y RBAC, equipos y voluntarios, territorio, CRM de contactos y votantes, eventos, comunicaciones, finanzas operativas y topes CNE, y logística (transporte, combustible y recursos).

### Subsistema B: Control electoral (prioridad P0)
Catálogo electoral (DIVIPOL), elecciones y corporaciones, testigos y asignación, cobertura, PWA offline, recepción y preservación de actas, lectura de E-14 con IA, validaciones, conciliación, revisión humana, consolidación del preconteo, tablero del Día D, alertas, incidencias y auditoría.

**Regla:** el subsistema A puede *consultar* la operación electoral, pero ningún rol de gestión de campaña puede modificar evidencias, lecturas, validaciones, consolidaciones ni registros de auditoría. Eso se aplica en el backend con permisos `diad.*`, no ocultando botones.

### Modularidad por instalación
`MODULOS_ACTIVOS` en `.env` (lista de claves separadas por comas; ausente o vacía = todos los módulos). Las claves válidas están en `config/modulos.php`: `crm`, `eventos`, `comunicacion`, `finanzas`, `analytics`, `dia_d`, `testigos`, `logistica`, `voluntarios_brigadas` y `callcenter`. El menú no muestra un módulo inactivo y sus rutas web y de API responden 404 (lo aplica el `Router` en un solo punto). Las claves desconocidas se ignoran y `scripts/verificar-env-produccion.php` avisa. El núcleo (acceso, ajustes, auditoría, catálogo electoral, webhooks y la baja del titular) no se puede desactivar.

### Fuera de alcance
Contabilidad formal, facturación, tesorería regulada, inventario contable y activos fijos, inferencia de ideología o intención de voto, microsegmentación persuasiva individual, escrutinios y la declaración oficial de resultados.

---

## 4. Ciclo de vida del acta E-14

```
Testigo (PWA) ──foto + cifras──▶ Recepción (síncrona, sin IA)
                                   ├─ guarda el original + SHA-256
                                   ├─ valida aritmética (determinista)
                                   └─ encola la lectura IA ──▶ Worker cola "ia"
                                                                ├─ LectorE14 (Claude / Fake)
                                                                ├─ Comparador: lectura vs digitado
                                                                └─ coincide → sigue / difiere → OBSERVADA + alerta
Revisión humana (bandeja) ◀── excepciones
Consolidación (precount_aggregates) ──SSE──▶ Tablero Día D
```

**Estados objetivo.** Hoy existen `CARGADA`, `REPORTADA`, `OBSERVADA` y `VALIDADA` en `PrecountRecord`, más el indicador `procesado` en la evidencia. Se mantiene esa máquina de estados del acta y se agrega el estado de la *lectura* en `precount_lecturas_ia` (`pendiente`, `completada`, `fallida`, `rechazada`). No se crean estados nuevos del acta mientras la combinación de ambos alcance para distinguir recepción, procesamiento, validación y consolidación. Esta decisión se revisa si la bandeja de revisión lo exige.

---

## 5. Seguridad, privacidad y auditoría

- RBAC con permisos por acción (ya implementado).
- **Auditoría:** se crea la tabla `auditoria`, de solo inserción (el usuario de la aplicación no tiene `UPDATE` ni `DELETE` sobre ella), para acciones sensibles: validar, observar o rechazar actas, resolver alertas, corregir cifras, asignar testigos, exportar datos personales e iniciar sesión.
- **Integridad de evidencia:** se verifica el hash al servir y al exportar una foto, y nunca se escribe sobre un archivo existente.
- **Ley 1581:**
  - La opción de no recibir comunicaciones (opt-out) se respeta en todo envío.
  - El consentimiento queda registrado con fecha y medio.
  - `votantes.intencion_voto` es un **dato sensible** (opinión política): solo se guarda lo que la persona declara, nunca se infiere, y su uso exige un consentimiento explícito registrado.
- Secretos solo en `.env`, fuera del docroot.

---

## 6. Despliegue y operación (por VPS)

| Necesidad | Solución |
|---|---|
| Instalación de un solo comando | `scripts/setup.sh`: debe ejecutar también `scripts/migrar.php` (hoy no lo hace) |
| Actualización | Versiones etiquetadas con git y `scripts/migrar.php` (ya existe, con `GET_LOCK`) |
| Respaldos | Script de `mysqldump` y copia de `ACTAS_PATH`, con retención y **restauración probada**. La documentación actual usa `pg_dump` y está obsoleta |
| Monitoreo | Endpoint de salud que pruebe la BD, la antigüedad de la cola y el espacio en disco, con un monitor externo simple |
| Worker | `scripts/worker.php` (colas `default` e `ia`) bajo systemd o supervisor, con reinicio automático |
| Dimensionamiento Día D | Subir el plan del VPS (CPU/RAM) días antes, hacer una prueba de carga con el volumen esperado y bajarlo después |
| Punto único de falla | Snapshot del VPS el día anterior y un VPS de reserva restaurable en menos de 30 min. La PWA retiene las actas offline mientras el servidor esté caído |
| Tope de IA | `ANTHROPIC_E14_PRESUPUESTO_USD_DIA` obligatorio y mayor que 0 en producción |

La guía operativa detallada está en `docs/DESPLIEGUE-VPS.md` (Fase F1).

---

## 7. Matriz de brechas (estado real al 2026-12-08)

Fuente: verificación contra `routes/`, `app/Services`, `database/schema.sql`, migraciones y pruebas (`tests/run.php`). Estados: IMP (implementado y probado), PAR (parcial), AUS (ausente), DOC (solo documentado). Lo que no se pudo comprobar en el código figura como "por verificar".

### Subsistema B: Control electoral

| Requisito | Estado | Evidencia o brecha | Fase |
|---|---|---|---|
| Catálogo e importador DIVIPOL | IMP | `DivipolImportService`, pantalla de importación y `DivipolImportTest` / `DivipolArauca2023Test` | B |
| Elecciones, corporaciones y candidatos configurables | IMP | `EleccionWebController`, migración 110, `EleccionesTest` | B / C |
| Registro de testigos y asignación testigo ↔ mesa | IMP | Rutas `/gestion/testigos` (alta, importación, `asignaciones`), `TestigosTest` | C |
| Indicadores de cobertura | IMP | `/gestion/testigos/cobertura` y `/api/testigos/cobertura` con exportación a Excel | C |
| Llegada del testigo el Día D | IMP | `POST /api/testigos/llegada` y panel `/api/testigos/llegadas` | C |
| PWA offline, cola y reintentos | IMP | IndexedDB, reintentos y `sync.register('enviar-actas')` en `assets/js/testigos.js`. Por verificar: comportamiento en dispositivos reales | G |
| Idempotencia del envío | IMP | `uuid_cliente` en `PrecountController`: un reintento no crea otra versión | G |
| Foto E-14, SHA-256 y calidad de la foto | IMP | `ActaImagenService` (hash), `CalidadFotoActa` (banco de 50 fotos), calidad también en incidencias y reclamaciones (migraciones 100 y 120) | G |
| Autenticidad del E-14 (QR y código de barras) | IMP | Migraciones 040 a 042, `AutenticidadE14Test` | G5 |
| Estados del acta y de la lectura | IMP | Ver la sección 4; estado `reemplazada` (migración 007) | — |
| Lectura IA con respaldos (Claude, Bedrock, Vertex, Fake, worker) | IMP | `LecturaE14Test`, `ProveedorIaFailoverTest`, `ProveedoresNubeTest`. Confianza por campo medida con banco ciego | D / D2 |
| Validación aritmética, anomalías y conciliación | IMP | Reglas deterministas (fase K), `AnomaliasTest` | K |
| Bandeja de revisión humana | IMP | `RevisionActaWebController`. Por verificar: priorización de la cola con carga alta | G |
| Consolidación y tablero SSE | IMP | `PreconteoStreamController`, tablero por corporación, sala de situación y motor de curules (`RepartoCurulesTest`, `TableroTest`) | — |
| Alertas con resolución | IMP | Migración 004 (`resuelta_at`, `resuelta_por`) | G |
| Incidencias y reclamaciones ante jurados | IMP | Fase E, migración 020 | E |
| Auditoría de acciones | IMP | Tabla `auditoria` de solo inserción (migración 005) y pantalla `AuditoriaWebController` | G |
| Escrutinios y declaración de resultados | AUS | Fuera de alcance por decisión del 2026-12-07 | — |

### Subsistema A: Gestión de campaña

| Requisito | Estado | Evidencia o brecha | Fase |
|---|---|---|---|
| Campañas, usuarios y RBAC | IMP | Más administración web de usuarios y campaña (`docs/ADMINISTRACION-Y-FINANZAS.md`) | — |
| Voluntarios, equipos y puerta a puerta | EN CURSO (entrega 3) | Migración 170, `VoluntarioWebController`, `EquipoWebController`, `BrigadasWebController`; falta cierre y documentación de esa entrega | I |
| Territorio con barrios y veredas | PAR | Hay barrio, no vereda | B |
| CRM con consentimiento (fecha y medio) | IMP | Migración 012: `consentimiento_fecha`, `consentimiento_medio`, revocación, `consentimiento_sensibles` | H |
| `intencion_voto` con consentimiento explícito | IMP | `consentimiento_sensibles` (migración 012). Por verificar: que todas las pantallas lo exijan | H |
| Comunicaciones con opt-out | IMP | Regla única `ConsentimientoService::sqlMotivoExclusion` en la audiencia y en la guarda final de `MensajeriaService`; bajas por canal; `OptOutComunicacionTest` | H |
| Call center (cola de llamadas, guiones, supervisión) | IMP | Migración 180, `docs/CALLCENTER-Y-COMUNICACIONES.md`, `CallCenterTest`. El sistema no marca ni graba llamadas | I |
| Eventos | IMP | | — |
| Finanzas, topes CNE y libro de ingresos y gastos | IMP | Migración 160, `TopesFinanzasTest`, `ReporteCneTest` | I |
| Transporte, rutas y movilización | IMP | Logística entrega 1 (`docs/LOGISTICA-MOVILIZACION.md`) | I |
| Combustible, reembolsos y refrigerios | IMP | Logística entrega 2 (migración 150) | I |
| Recursos y préstamo de equipos | IMP | Logística entrega 2 (`LogisticaRecursosTest`) | I |
| Reportes y exportaciones | IMP | PDF, Excel, CSV con neutralización de fórmulas | — |

### Operación

| Requisito | Estado | Evidencia o brecha | Fase |
|---|---|---|---|
| Instalador | IMP | `scripts/setup.sh` y verificador del `.env` de producción | F1 |
| Migraciones versionadas | IMP | `scripts/migrar.php`, migraciones idempotentes con pruebas sobre el esquema anterior | — |
| Respaldos y restauración | IMP | `scripts/backup.sh`, `restaurar.sh`, `respaldo-dia-d.sh`. Por verificar: restauración en el VPS real | F1 |
| Health check | IMP | `GET /api/health` con estado de la IA y la cola | F1 |
| Pruebas de carga y simulacro | IMP | `docs/PRUEBAS-CARGA-Y-RECUPERACION.md`, `scripts/carga-http.php`, `simulacro-dia-d.php`. Por verificar: repetirlas en el VPS de destino | J |
| Módulos activables | IMP | `MODULOS_ACTIVOS` (`config/modulos.php`, `App\Support\Modulos`, filtro central en el `Router`), `ModulosTest` | I |

---

## 8. Roadmap integrado

Estado al 2026-12-08. Lo ya hecho se conserva en la tabla para dejar la trazabilidad de las fases.

| Prioridad | Fase | Contenido | Estado |
|---|---|---|---|
| P0 | 0, A | Migraciones; el testigo solo reporta su mesa | Hecha (`2cd0406`) |
| P0 | D, D2 | Lectura de E-14 con IA (Claude, Bedrock, Vertex, Fake), comparador, bandeja, banco de fotos y medición | Hecha. Por verificar: precisión con fotos reales del Día D |
| P0 | F1 | Endurecimiento del despliegue por VPS, respaldos MySQL, health check | Hecha. Pendiente el ensayo en el VPS de destino |
| P0 | B, C | Importador DIVIPOL, testigos (registro, asignación, cobertura, llegada) | Hecha |
| P0 | G | Blindaje del Día D: idempotencia, `sync.register`, auditoría, alertas con resolución | Hecha |
| P0 | J | Prueba de carga y simulacro | Hecha en entorno sintético; repetir en el VPS antes del piloto |
| P1 | E | Incidencias y reclamaciones | Hecha |
| P1 | H | Ley 1581: opt-out en todos los envíos, consentimiento con fecha y medio, bajas por canal, enlace de baja | Hecha técnicamente; **pendiente revisión jurídica** |
| P1 | I | Logística (transporte, combustible, recursos), finanzas y administración, módulos activables, call center | Hecha, salvo voluntarios y brigadas |
| P1 | I (entrega 3) | Voluntarios, equipos y puerta a puerta | **EN CURSO (entrega 3)** |
| P2 | — | Observabilidad de costos de IA y analítica avanzada | Futuro |

**Antes del piloto en Arauca:** cerrar la entrega 3, repetir carga y simulacro en el VPS de destino, ensayar la restauración de un respaldo y obtener la revisión jurídica de los textos de consentimiento y bajas.

---

## 9. Registro de cambios respecto a las propuestas V1.0 a V1.2

| # | Cambio | Justificación | Impacto en BD / API / UI |
|---|---|---|---|
| 1 | Se elimina SaaS y multitenant; una instalación por VPS | Decisión del usuario: aislamiento físico y estabilidad el Día D | Ninguno: no se crean tablas de organización |
| 2 | Se conserva MySQL y no se usa PostgreSQL | No cambiar el stack sin justificación; MySQL alcanza para una campaña por VPS | Ninguno |
| 3 | Se conservan CRM, finanzas y comunicaciones (contra la V1.1) | Ya están implementados y probados | Ninguno |
| 4 | Escrutinios fuera de alcance | Decisión del usuario del 2026-12-07 | Ninguno |
| 5 | Se mantienen SSE y la cola en MySQL en lugar de WebSockets y Redis | Ya funcionan; menos piezas que operar por VPS | Ninguno |
| 6 | Nuevas fases G, H, I y J | Cierran las brechas de la sección 7 | Migraciones nuevas por fase |
| 7 | Agentes y MCP pasan a P2, solo si aportan | Un servicio determinista y un único lector multimodal cubren el P0 | Ninguno |
| 8 | **Excepción a la regla "Composer solo para dompdf y PhpSpreadsheet"** (`docs/MIGRACION-PHP-PLAN.md`, decisión 1): se añade `khanamiryan/qrcode-detector-decoder` (MIT, PHP puro sobre GD, sin binarios ni servicios externos) | Decisión del arquitecto (Fase G5): decodificar el QR del E-14 en el servidor sin enviar las actas a terceros. Sin la librería la aplicación sigue arrancando; solo se pierde la lectura del QR (el trabajo marca la foto sin QR) | Ninguno en BD por la librería; tablas `acta_autenticidad` y `e14_oficiales` por la fase |
| 9 | **Fase K: anomalías y conciliación 100 % deterministas (sin IA)**: reglas aritméticas y estadísticas por mesa, conciliación de fuentes (digitado, IA, E-14 oficial) y prueba del último dígito por municipio | Regla rectora: la IA apoya, nunca inventa resultados ni sustituye validaciones matemáticas verificables; todo es explicable, auditable y solo informa | Tablas `anomalias` y `conciliacion_mesas`; tres tipos nuevos en `precount_validations.tipo`; cola `anomalias` |
| 10 | **2026-12-08: opt-out unificado, call center y módulos activables.** Una sola regla de consentimiento por canal (audiencia, guarda final antes de enviar y cola de llamadas); bajas por canal con enlace en los correos; call center propio (sin marcar ni grabar llamadas); `MODULOS_ACTIVOS` real; las pruebas dejan de depender de git y del orden de ejecución | Cierra la brecha de la fase H y la de módulos de la fase I. Sustituye la propuesta previa de no registrar rutas de módulos inactivos por un filtro central que responde 404 | Migración 180 (tablas `bajas_comunicacion`, `guiones_llamada`, `campanas_llamadas`, `llamadas`; permisos `callcenter.*`); rutas `/callcenter`, `/votantes/bajas`, `/baja/{token}` |

---

## 10. Criterio de aceptación antes del piloto en Arauca

1. Un testigo envía un acta con conectividad intermitente y el reintento no la duplica.
2. El original se conserva y su hash se verifica.
3. Con la IA caída, la recepción sigue funcionando.
4. Una lectura discrepante deja el acta OBSERVADA y la envía a revisión.
5. Cada cifra del tablero se puede rastrear hasta la foto, la lectura y la validación.
6. Las alertas se resuelven con responsable y nota, y todo queda en la auditoría.
7. El VPS soporta la carga simulada del Día D, y la restauración desde respaldo está probada.
8. Las asignaciones de testigos se cargan de forma masiva y la cobertura se ve por municipio y puesto.

**Principio rector:** demostrar de dónde proviene cada dato del preconteo, cómo fue interpretado y qué controles superó.
