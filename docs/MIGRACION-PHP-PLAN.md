# Migración a PHP (POO) + MySQL sin frameworks

**Iniciada:** 9 de octubre de 2026
**Origen del encargo:** nota en la raíz del repositorio (`Nuevo Documento de texto.txt`)

> Migrar todo el proyecto a PHP (POO), MySQL, HTML + CSS3 TailwindCSS,
> JavaScript Vanilla, MVC modular limpio (sin frameworks), con `index.php`
> en la raíz, conservando el diseño, toda la lógica y cada funcionalidad.

---

## 1. Alcance real medido

| Capa original | Qué se reescribe |
|---|---|
| `backend-core` (Laravel 11 + **PostgreSQL**) | 35 modelos, 17 controladores, 6 servicios, 21 migraciones, auth Sanctum, roles/permisos, 147 tests |
| `frontend-web` (React 18 + Vite + TS) | 31 páginas, 21 componentes, contexts/hooks/lib |
| `pwa-testigos` (Vite PWA + TS) | 8 pantallas + capa offline (IndexedDB, SyncService) |
| `backend-diad` (NestJS) | WebSocket de preconteo, módulo `actas` |
| `app-movil-testigos` (Expo/React Native) | app Android nativa |

**Total: ~49.000 líneas en 333 archivos. ~110 endpoints. 47 tablas.**

### Hallazgo no previsto en la nota

La nota dice que el proyecto "está desarrollado en typescript". Es cierto para
4 de las 5 aplicaciones, pero **`backend-core` ya era PHP (Laravel) sobre
PostgreSQL**. Por tanto la migración incluye además un **cambio de motor de
base de datos, PostgreSQL → MySQL**, que la nota no menciona y que obliga a
traducir PostGIS y los constraints `CHECK`.

---

## 2. Decisiones de arquitectura

Las tres primeras fueron delegadas explícitamente por el usuario ("decide tú
lo más conveniente para el proyecto").

| # | Decisión | Por qué |
|---|---|---|
| 1 | **Composer sí, frameworks no.** Autoloader PSR-4 propio para el código del proyecto; Composer solo para `dompdf` y `phpoffice/phpspreadsheet`. | Reportes ya genera PDF/Excel reales y la nota manda conservar cada funcionalidad. Escribir un generador de PDF a mano la degradaría. El autoloader propio permite que la aplicación arranque sin `vendor/`. |
| 2 | **Preconteo en vivo por SSE + polling**, no WebSocket. | PHP sin frameworks no tiene servidor WebSocket; SSE no exige demonio persistente y funciona en hosting compartido. Elimina `backend-diad` y con él el pendiente de `bull`/`multer`. |
| 3 | **App móvil Android → PWA instalable**, fusionada en `pwa-testigos`. | Deja un solo stack y cierra dos pendientes de despliegue (credenciales EAS y Google Maps nativo). |
| 4 | **Tailwind compilado con el CLI *standalone***, conservando `tailwind.config.cjs`. | Conserva el diseño original exactamente; un binario de compilación de CSS no es un framework de aplicación. |
| 5 | **bcrypt se mantiene** como algoritmo de contraseñas. | `password_verify()` valida los hashes `$2y$` que Laravel ya generó: ningún usuario tiene que restablecer su contraseña. |
| 6 | **Formato de token compatible con Sanctum** (`{id}|{secreto}`, se guarda solo el SHA-256). | Los tokens ya emitidos siguen siendo válidos tras la migración. |

---

## 3. Estructura del proyecto

```
index.php              <- front controller en la raíz (lo pide la nota)
.htaccess              <- reescritura + cabeceras de seguridad
composer.json
config/                <- app, database, auth, services, cors
app/
  Core/                <- el "framework" propio
    Autoloader, Env, Config, App, Router, Route, PendingGroup,
    Request, Response, Middleware, Controller,
    Database, QueryBuilder, Expression, Model, Relations/*,
    Auth, Hash, Validator, View, Dates, Logger, ExceptionHandler,
    Queue, Worker, Http, Session
  Middleware/          <- auth, active, role, permission, campana, throttle, cors
  Models/
  Controllers/{Api,Web}/
  Services/
  Support/helpers.php
routes/{api,web}.php
scripts/worker.php     <- proceso trabajador de la cola
views/{layouts,components,pages}/
assets/{css,js}/
database/{schema.sql,seeds/}
storage/{logs,reportes,uploads,cache}/
tests/
```

---

## 4. Avance

### Fase 1 — Núcleo. **Completada y verificada**

Las clases de `app/Core` más 7 middleware. El mini-ORM reproduce la superficie
de Eloquent (`where`, `with`, `paginate`, relaciones, soft deletes, casts,
accesores) para que la lógica migrada se lea igual que antes.

Verificado: 45 archivos sin errores de sintaxis; el kernel despacha
peticiones reales devolviendo 200/404/405 con el sobre JSON correcto y la zona
horaria `America/Bogota`.

### Fase 2 — Base de datos MySQL. **Completada y verificada**

`database/schema.sql` traduce las 21 migraciones (con las 7 de corrección ya
aplicadas sobre la definición final de cada tabla).

Verificado contra MySQL 8.4: **49 tablas, 88 claves ajenas, 242 índices,
32 columnas JSON, 5 columnas espaciales con SRID 4326**, sin un solo error.

Diferencias por motor, deliberadas y documentadas en el propio archivo:

- **PostGIS → soporte espacial nativo.** Las columnas geométricas se conservan
  (`MULTIPOLYGON`/`POINT`, SRID 4326) pero **sin índice espacial**: MySQL exige
  que una columna indexada espacialmente sea `NOT NULL` y estas son opcionales.
  Se añadió un índice `(latitud, longitud)` en `puestos_votacion`, que es lo que
  realmente usa la búsqueda de puestos cercanos.
- **`CHECK` de estado → `ENUM` nativo.** El `ENUM` de `precount_records.estado`
  ya incluye `REPORTADA`.

### Fase 3 — Autenticación y autorización. **Completada y verificada**

Modelos `Role`, `User`, `Campana`, `CargoElectoral`; `AuthController`,
`RoleController`; semilla de roles y permisos; rutas `/api/auth/*`, `/api/roles`.

**41 de 41 pruebas de extremo a extremo correctas**, cubriendo los tres niveles
de autorización del sistema: rol global, permisos granulares con comodín, y
acceso por campaña a través de la pivote `campana_user`. Incluye las
regresiones de seguridad: token falso → 401, token revocado → 401, usuario
desactivado → 403 aun con token válido, testigo → 403 en ruta de super_admin,
y el sexto intento de login → 429.

### Fase 4-5 — Estructura electoral. **Completada y verificada**

Modelos `Departamento`, `Municipio`, `ZonaElectoral`, `PuestoVotacion`, `Mesa`;
controladores y las 12 rutas de `/api/electoral/*`. **47 de 47 pruebas correctas.**

Tres traducciones de motor resueltas aquí:

- **Columnas geométricas.** El modelo base declara sus columnas geométricas: al
  leer se convierten a texto con `ST_AsText` y al escribir se interpretan con
  `ST_GeomFromText`, así que el código sigue trabajando con cadenas
  `POINT(lng lat)` como con PostGIS. Se conserva la derivación automática de la
  geometría del puesto desde su latitud/longitud.
- **Búsqueda por proximidad sin PostGIS.** `ST_DWithin`/`ST_Distance` pasan a la
  fórmula del semiverseno sobre latitud/longitud, con prefiltro por recuadro que
  sí usa el índice. Verificado: a 5 km encuentra 2 puestos, descarta el de 30 km
  y el sin coordenadas; distancias de 0 m y ~2000 m.
- **`ILIKE` → `LIKE`**, equivalente bajo la coteja `utf8mb4_unicode_ci`.

También corrigió un defecto propio del validador: por HTTP todo llega como
cadena, así que `min`/`max` medían longitud de texto en vez de valor numérico
(`"200"` pasaba un `max:90`). Ahora el modo se decide por las reglas del campo,
como en Laravel. Afectaba a toda validación numérica de la API.

### Fase 4-5 — CRM de votantes y segmentos. **Completada y verificada**

Modelos `Votante`, `Contacto`, `Segmento`, `CensoElectoral`, `CensoVersion` y
`CensoImportacion`; `VotanteController` y `SegmentoController` con las 16 rutas
de `/api/crm/*`. **75 de 75 pruebas correctas.**

Se conservan las URLs y las formas de respuesta, incluido el paginador plano de
`/crm/segmentos/{id}/votantes`: el frontend lo consume con el tipo
`VotantePagination` y, a diferencia del resto de la API, no va envuelto en
`{success, data}`.

Tres traducciones de motor resueltas aquí:

- **`EXTRACT(YEAR FROM AGE(...))` → `TIMESTAMPDIFF`.** El criterio `rango_edad`
  de los segmentos dinámicos usaba la función `AGE()`, propia de PostgreSQL.
- **`ILIKE` → `LIKE`**, igual que en la fase anterior.
- **Un criterio de segmento desconocido se ignora** en lugar de llevar su clave
  al SQL como nombre de columna arbitrario.

Dos correcciones en el núcleo, nacidas de este módulo:

- **Los timestamps no se convertían a fecha.** `created_at`, `updated_at` y
  `deleted_at` salían como texto de MySQL en vez de ISO 8601, y cualquier código
  que los tratara como fecha fallaba con error de tipo —es lo que ocurría en
  `recalcular()`. Ahora se convierten siempre, sin declararlos en `$casts`, igual
  que hacía Eloquent. Afectaba a todas las respuestas de la API.
- **El historial de contactos desempata por `id`.** Dos contactos registrados en
  el mismo segundo comparten `created_at` y su orden quedaba al azar, justo lo
  que pasa al registrar varios seguidos.

Dos endurecimientos deliberados, que el original no tenía:

- Al agregar votantes a un segmento estático se filtran los ids a los que
  pertenecen a la campaña del segmento. Antes bastaba enviar el id de un votante
  ajeno para cruzar datos entre campañas a través de la pivote.
- `store()` y `update()` escriben solo los campos validados. De lo contrario se
  podrían fijar `scoring`, `es_lider` o `es_verificado` al crear un votante, o
  cambiar su identidad y su campaña al editarlo.

### Fase 4-5 — Campañas y eventos. **Completada y verificada**

Modelos `Evento` y `EventoAsistencia`, más el `Campana` ya existente
completado con sus relaciones territoriales, sus scopes y la generación de
slug; `CampanaController` y `EventoController` con las 13 rutas de
`/api/campanas/*` y `/api/eventos/*`. **98 de 98 pruebas correctas.**

El alcance del listado de campañas depende del rol: un `super_admin` ve
todas, cualquier otro usuario solo las asignadas. Crear una campaña sigue
restringido a `super_admin`, porque quien la crea queda como su
`admin_campana`.

Una corrección en el núcleo, descubierta aquí y de alcance general:

- **Las relaciones se serializaban con el nombre del método.** La API
  publicaba `cargoElectoral`, `puestoVotacion` o `zonaElectoral`, mientras
  el frontend lee `cargo_electoral` y `puesto_votacion` —es la grafía que
  producía Eloquent, que pasa los nombres de relación a snake_case al
  serializar. Cualquier relación de dos palabras llegaba al cliente con una
  clave que no sabía leer; se ve, por ejemplo, en `DashboardDiaD.tsx`, que
  encadena `polling_table.puesto_votacion`. Afectaba también a los módulos
  de estructura electoral y CRM ya migrados.

Tres correcciones propias del módulo:

- **El slug cuenta también las campañas borradas.** La columna es única en
  la tabla y una campaña con borrado lógico sigue ocupando su slug, así que
  el criterio anterior —que las ignoraba— acababa en un choque de clave
  única.
- **Crear la campaña y asignar a su creador van en una transacción**, y el
  rol `admin_campana` se comprueba antes de escribir nada: una campaña sin
  usuarios asignados sería invisible para siempre.
- **`update()` de campaña validaba cuatro campos y escribía ocho.** Ahora se
  validan los ocho, de modo que `logo_url`, `fecha_inicio`, `fecha_fin` y
  `configuracion` siguen siendo editables pero ya comprobados.

Y un endurecimiento, el mismo patrón que en los segmentos: al confirmar
asistencia se verifica que el votante pertenezca a la campaña del evento.
Antes bastaba enviar el id de un votante ajeno para sumarlo a la lista de
asistentes de otra campaña.

### Fase 4-5 — Finanzas: donantes, donaciones y gastos. **Completada y verificada**

Modelos `Donante`, `Donacion`, `Gasto` y `TopeLegal`; `DonanteController`,
`DonacionController` y `GastoController` con las 22 rutas de
`/api/donantes/*`, `/api/donaciones/*` y `/api/gastos/*`. **113 de 113
pruebas correctas.**

Es el módulo del cumplimiento ante el CNE. Una donación nace `pendiente` y
solo cuenta para el tope cuando se confirma; un gasto nace `pendiente` y
solo cuenta cuando se aprueba. Confirmar, rechazar, aprobar, pagar y
reportar al CNE quedan restringidos a `admin_campana` y `super_admin`, como
antes de la migración. Al cruzar un tope la operación no se bloquea: se
registra marcada para validación y la respuesta lleva el aviso, que es el
flujo que el frontend ya espera.

Dos añadidos en el núcleo, necesarios para este módulo:

- **La regla `required_if`.** La usan las donaciones en especie, donde la
  descripción y el valor estimado solo se exigen si el tipo es `especie` o
  `servicio`. El validador no la tenía y el módulo de CRM había resuelto el
  caso a mano; ahora está en el validador, donde corresponde.
- **Agregados sobre SQL crudo.** `sum()`, `avg()`, `max()` y `min()`
  aceptan una `Expression`, porque todas las sumas de donaciones van sobre
  `COALESCE(valor_estimado_especie, monto)`: una donación en especie lleva
  el importe en la segunda columna, no en la primera.

Tres traducciones de motor resueltas aquí:

- **`DATE_TRUNC('month', ...)` → `DATE_FORMAT(..., '%Y-%m-01')`.** El
  resumen de gastos por mes usaba la función de PostgreSQL.
- **`ILIKE` → `LIKE`** en la búsqueda de donantes.
- **El catálogo de `donantes.categoria`.** `update()` validaba contra
  `menor, regular, mayor, frecuente`, valores que la columna nunca admitió
  —el catálogo real es `recurrente, ocasional, grande, pequeno`—, así que
  cualquier intento de cambiar la categoría terminaba en un error del motor
  en vez de guardarse. Ahora la validación es la de la tabla y el caso
  responde 422 cuando el valor no existe.

Dos divisiones por cero que el original no comprobaba: un tope legal en
cero hacía fallar con un 500 las estadísticas de donaciones y de gastos, y
también el recálculo de alertas. Ahora el porcentaje se informa como 0.

### Fase 4-5 — Comunicaciones y webhooks. **Completada y verificada**

Modelos `ComunicacionTemplate`, `CampanaComunicacion` y `Mensaje`;
`ComunicacionService`; `ComunicacionController` con las 19 rutas de
`/api/comunicacion/*` y `WebhookController` con las 3 públicas de
`/api/webhooks/*`. **110 de 110 pruebas correctas.**

**Dónde termina esta fase.** Al enviar, los mensajes se crean en estado
`pendiente` con su contenido ya personalizado y su trabajo encolado en la
tabla `jobs`. Quien los entrega a Twilio, SES o WhatsApp son los servicios
de proveedor (fase 6) y el proceso trabajador (fase 9). Lo que sí funciona
de extremo a extremo es todo lo demás: plantillas, audiencias, variables,
materialización de los mensajes, acuses de los proveedores y cifras del
envío.

Añadido en el núcleo: **`Queue`**, la cola sobre la tabla `jobs` que
sustituye a la de Laravel y a la de `bull`. Un trabajo es una fila con su
cola, su carga útil en JSON —legible con SQL, sin deserializar objetos de
PHP— y el momento desde el que puede ejecutarse. Los envíos masivos salen
escalonados a diez por segundo, como hacía el trabajo anterior.

Un cambio de esquema, el primero desde la fase 2:

- **`mensajes.campana_comunicacion_id` pasa a admitir nulos.** Un mensaje
  individual no pertenece a ningún envío masivo, pero la columna era
  `NOT NULL` con clave ajena y `enviarMensajeIndividual()` insertaba nulo:
  **ese endpoint fallaba siempre**. Ahora los mensajes individuales existen,
  y su campaña se deduce del votante, que es de donde cuelgan.

Cuatro defectos del original que esta fase resuelve porque sin ellos el
módulo no funciona:

- **Los eventos de apertura y click escribían en `estado` valores que el
  `ENUM` no admite** (`abierto`, `click`, `queja`), de modo que el trabajo
  que procesaba los acuses fallaba en cada apertura y en cada click. Ahora
  la apertura y el click no son estados de entrega: sellan `fecha_apertura`
  y `fecha_click` y suman en `numero_aperturas` y `numero_clicks`, columnas
  que ya existían sin usarse. Una queja por correo no deseado tampoco es un
  rebote —el mensaje sí llegó—, así que se registra sin tocar el estado.
- **El envío se podía relanzar.** El guardia comprobaba el estado `enviada`,
  que el `ENUM` nunca tuvo: un envío ya `completada` se podía mandar otra
  vez y duplicar los mensajes, y el coste, sin un solo aviso.
- **`fecha_completada` no es una columna.** Al cerrar el envío se escribía
  ese nombre y se descartaba en silencio; la columna real es
  `fecha_fin_envio`.
- **La tasa de clicks se leía de una propiedad que no existe** y las
  estadísticas la publicaban como nula. No hay columna donde guardarla, así
  que se calcula al pedirla.

Y tres decisiones menores, todas en el mismo sentido:

- **El borrado de plantillas es lógico.** La tabla ya traía `deleted_at`,
  pero el modelo no la usaba: borrar una plantilla la destruía y, por la
  clave ajena, dejaba en nulo el `template_id` de los envíos ya hechos con
  ella, perdiendo el rastro de con qué se escribió cada uno.
- **El historial de mensajes filtra por la campaña del votante**, no por la
  del envío masivo, así que ahora incluye también los individuales —que es
  justo lo que la vista de historial decía necesitar.
- **El buscador del historial funciona.** El cliente ya enviaba `search` y
  el original lo ignoraba.

Endurecimientos: la plantilla y el segmento de un envío tienen que ser de
la misma campaña (si no, se podía leer el contenido y la audiencia de otra),
y el canal `multiple` se rechaza aunque el `ENUM` lo tenga, porque ningún
camino sabe enviar por él.

Las tres firmas de webhook se validan sin SDK y fallan cerradas: HMAC-SHA1
sobre URL y parámetros en Twilio, verificación del certificado X.509 del
sobre SNS en SES —con la descarga restringida a hosts oficiales de AWS— y
HMAC-SHA256 del cuerpo crudo en WhatsApp.

### Fase 4-5 — Preconteo del día D. **Completada y verificada**

Los 11 modelos que quedaban (`Election`, `ElectionPosition`, `Candidato`,
`PrecountRecord`, `PrecountVote`, `PrecountEvidence`, `PrecountMetadata`,
`PrecountValidation`, `PrecountAggregate`, `MesaCargoStatus` y
`Permission`); `AgregadosService` y `ActaImagenService`;
`PrecountController` con las 9 rutas de `/api/preconteo/*` y
`/api/internal/preconteo/*`. **81 de 81 pruebas correctas.**

**Con esto cierra la superficie de API: 103 rutas, los 35 modelos y los 17
controladores del sistema anterior.**

Dos superficies distintas, como en el original: las consultas de
catálogos, resultados, progreso y alertas son **públicas** —son datos de
transparencia electoral que consumen el tablero y las apps de testigos aun
sin sesión—, y la captura y validación de actas van detrás de la
autenticación, con la validación restringida a coordinación.

Lo que sostiene el módulo:

- **Las actas se versionan.** Una mesa puede reportar el mismo cargo varias
  veces y cada reporte guarda su versión; ninguna corrección borra lo que
  se dijo antes.
- **Tres validaciones automáticas** al cargar: que los tarjetones cuadren
  con los sufragantes, que los votos a candidatos no los superen, y que la
  mesa no tenga ya un acta validada. Un acta con alerta crítica no se da
  por buena: queda `OBSERVADA` hasta que un coordinador la revise.
- **Los resultados solo se mueven al validar.** `precount_aggregates`
  guarda los votos acumulados por candidato en los cuatro niveles
  territoriales, y se rehace de abajo arriba —mesa, puesto, municipio,
  departamento— cada vez que un acta pasa a `VALIDADA`.

Una corrección en el núcleo: **`HasOne` era incompatible con `HasMany`.**
Declaraba un tipo de retorno que PHP no admite al heredar, así que
cualquier modelo que usara `hasOne()` reventaba al cargarse. Nadie la había
usado hasta aquí; ahora `PrecountRecord::metadata()` la necesita.

Tres defectos del original resueltos:

- **El ganador nunca se marcaba.** `es_ganador` quedaba en falso para todos
  los candidatos, incluido el ganador real, y el gráfico del tablero por
  eso nunca resaltaba a nadie. Ahora se decide por votos, con
  independencia de cómo se haya pedido ordenar la lista.
- **Las fotos de las actas no se guardaban.** La fila de evidencia nacía
  con la URL en `'pending'` y el guardado real quedaba en un trabajo en
  segundo plano. Ahora se escriben en el momento, con su hash SHA-256 y su
  miniatura: una foto de acta que se pierde no se recupera, y el proceso
  trabajador aún no existe.
- **Un acta podía sumar votos de otro cargo.** Se validaba que el candidato
  existiera, no que compitiera por el cargo del acta, así que un acta de
  alcaldía podía cargar votos de un candidato al concejo.

Sobre la caché: el sistema anterior guardaba estos resultados en Redis
durante cinco minutos. Aquí no hay caché en memoria y no hace falta —la
tabla de agregados ya **es** la precomputación, una lectura por clave con
índice— y en un tablero electoral en vivo cinco minutos de retraso son
demasiados.

### Fases 5 y 6 — Analítica y reportes. **Completadas y verificadas**

Modelo `Reporte`; `AnalyticsService` y `ReporteService`;
`AnalyticsController` y `ReporteController` con las 9 rutas de
`/api/analytics/*` y `/api/reportes/*`, más la plantilla
`views/reportes/pdf.php`. **81 de 81 pruebas correctas.**

**Con esto cierran las fases 4, 5 y 6: los 112 endpoints, los 35 modelos,
los 17 controladores y los 6 servicios del sistema anterior.**

`vendor/` ya está instalado: dompdf 3.1.6 y PhpSpreadsheet 5.10 son las dos
únicas librerías de terceros del proyecto, y son las que generan el PDF y
el Excel de verdad —no hay simulación. El CSV no depende de nada. El núcleo
carga el autoloader de Composer si existe, de modo que la aplicación sigue
arrancando sin `vendor/`; lo único que deja de funcionar entonces son esos
dos formatos, y el reporte lo dice en su mensaje de error en vez de quedar
colgado.

La analítica son cinco vistas —general, votantes, financiero, comunicación
y eventos— sobre un rango de fechas, con series mensuales y comparativas
contra el periodo anterior de la misma duración. Van en SQL directo: son
agregaciones con agrupaciones y sumas condicionales, que leídas como SQL se
entienden mejor que encadenadas sobre el constructor de consultas.

Tres traducciones de motor:

- **`total_asistentes::float` → división en SQL estándar.** La conversión
  con `::` es de PostgreSQL; la media de la tasa de asistencia se promedia
  ahora en PHP, que además es más claro.
- **`whereHas` → `JOIN`.** No hay equivalente en el ORM propio, y el
  resultado es el mismo con una lectura más directa.
- **`segmentos` no lleva borrado lógico**, a diferencia de casi todas las
  demás tablas: su consulta no filtra por `deleted_at`.

Una corrección de alcance: **la analítica de comunicación no contaba los
mensajes individuales.** Filtraba por el envío masivo del mensaje, y un
mensaje individual no tiene ninguno, así que quedaba fuera del total, de
las tasas y del reparto por canal. Ahora la campaña se resuelve por el
envío o, si no hay, por el votante.

El PDF se arma con una plantilla propia y barras dibujadas con `div`:
dompdf no ejecuta JavaScript, así que no hay librería de gráficos posible.
`incluir_comparativas` se guarda pero todavía no cambia la salida —exige
duplicar cada consulta con el rango desplazado y decidir cómo presentarlo
por tipo—; el reporte se genera igual, sin esa sección, en lugar de darse
por completado con datos inventados.

### Fases 6 y 9 — Transporte, cola y preconteo en vivo. **Completadas y verificadas**

`Http` y `HttpResponse` en el núcleo; `TwilioService`, `SesService` y
`WhatsAppService` tras el contrato `ProveedorMensajeria`;
`MensajeriaService` como despachador; `Worker` y `scripts/worker.php`;
`PreconteoStreamController` con la ruta `/api/preconteo/stream`.
**46 de 46 pruebas correctas.**

**Sin SDK de terceros.** Twilio se habla por su API REST con autenticación
básica y un formulario; WhatsApp por la API Graph de Meta con JSON; y SES
por su API v2, **firmando la petición con Signature Version 4 a mano** —los
cuatro pasos encadenados están separados en el código para poder seguirlos
contra la documentación de AWS. Es la única parte del proyecto que
reimplementa algo de un SDK, y vale la pena: el de AWS pesa decenas de
megabytes y aquí se usa un solo endpoint.

Los tres fallan cerrados: sin credenciales se declaran no disponibles, lo
registran y devuelven un fallo con su motivo. Un envío que no sale deja el
mensaje marcado como fallido; nunca tumba el proceso.

**El proceso trabajador.** `scripts/worker.php` consume la cola `jobs`:

```bash
php scripts/worker.php                  # cola 'mensajes', en bucle
php scripts/worker.php --una-pasada     # un lote y termina, para cron
php scripts/worker.php --cola=default --lote=50
```

Reclama los trabajos con un `UPDATE` condicional sobre `reserved_at`, de
modo que dos trabajadores en paralelo no pueden tomar el mismo: solo uno de
los dos `UPDATE` afecta una fila. Un trabajo que falla vuelve a la cola con
retraso creciente hasta agotar tres intentos; al agotarlos se descarta
dejando el motivo en el registro. Las reservas que quedan colgadas —porque
el proceso murió a mitad— se liberan a los diez minutos. Atiende a `SIGTERM`
y `SIGINT` terminando el trabajo en curso, para no dejar un mensaje a medio
enviar.

En un hosting sin procesos persistentes, `--una-pasada` desde cron cada
minuto da el mismo resultado con un minuto de latencia.

**Preconteo en vivo por SSE.** `GET /api/preconteo/stream` mantiene abierta
una conexión y emite un evento cada vez que los resultados cambian de
verdad: se compara la huella del último envío y, si es la misma, se manda un
comentario de mantenimiento para que la conexión no caiga. La conexión se
cierra a los cinco minutos y `EventSource` reconecta sola, así que un
cliente olvidado no mantiene vivo un proceso de PHP indefinidamente.

Por qué SSE y no WebSocket: el tablero **solo recibe**, nunca envía, así que
el canal de vuelta del WebSocket no se usaba para nada —y un WebSocket
exige un proceso siempre levantado y un protocolo aparte, mientras SSE es
HTTP de toda la vida y funciona en hosting compartido.

### Fase 7 — Interfaz web en PHP, Tailwind y JavaScript vanilla. **Completada y verificada**

`Session` y los middleware `web.auth` y `csrf` en el núcleo; `WebController`
como base y ocho controladores en `app/Controllers/Web/`; el layout de la
aplicación, el de las pantallas sin sesión, siete componentes y las páginas
de todos los módulos; `assets/js/app.js` y `assets/js/preconteo.js`; y el
CSS de Tailwind compilado en `assets/css/app.css`. **51 de 51 pruebas
correctas** sobre las 19 páginas, los formularios y los permisos.

**Dos superficies, una sola lógica.** La API sigue autenticando con token
portador —es lo que usan la PWA y cualquier cliente externo— y la interfaz
web usa sesión con cookie, que es lo natural cuando las páginas las sirve
el propio servidor: no hay que guardar credenciales en el navegador ni
reenviarlas en cada petición. La cookie va `HttpOnly` y `SameSite=Lax`, y
cada formulario lleva su token contra falsificación de peticiones. Los
controladores web comparten los modelos y los servicios con los de la API,
de modo que las cifras de la pantalla y las del JSON no pueden divergir.

**Lo que en React era estado, aquí lo resuelve el servidor.** El menú
desplegado, la pestaña activa, el formulario repoblado tras un error: todo
sale de la ruta actual y de la sesión. En JavaScript queda solo lo que el
HTML no sabe hacer solo —abrir el menú en pantallas pequeñas, confirmar una
acción sin vuelta atrás, el flujo de resultados en vivo—, sin framework y
sin dependencias.

**El diseño se conserva.** La paleta `primary` es la misma de
`frontend-web/tailwind.config.cjs`, y las clases de cada pantalla vienen de
sus componentes de React. Los iconos de `lucide-react` pasan a SVG en línea
con los mismos trazos, así que no hay ninguna dependencia de JavaScript
para dibujarlos. El CSS compilado —17 KB— va versionado, de modo que
**desplegar no necesita Node**; solo hace falta para recompilarlo:

```bash
npm run css        # compila una vez
npm run css:watch  # recompila al editar las vistas
```

Dos cosas que la interfaz anterior no tenía:

- **Selector de campaña.** El frontend de React tomaba siempre la primera
  campaña del usuario porque nunca tuvo selector —y por eso la resolución
  implícita de campaña sigue en la lista de comportamientos conservados de
  la API. Aquí hay un selector en la cabecera y la elección queda
  recordada en la sesión.
- **El tablero del día D se actualiza solo**, por el flujo de eventos del
  servidor, sin recargar la página.

Una corrección en el núcleo: **`Segmento` no tenía `scopeCampana`.** Los
demás modelos acotados por campaña sí lo traían; en el CRM el filtro se
escribía a mano en el controlador. Ahora está donde corresponde y lo usan
las dos superficies.

### Fase 8 — PWA de testigos. **Completada y verificada**

`TestigoWebController`, el layout y las cinco plantillas de
`views/pages/testigos/`, `assets/js/testigos.js`, el trabajador de
servicio `assets/js/testigos-sw.js` y los ocho iconos de
`assets/icons/`. Se prueba junto con la interfaz web: **64 de 64 pruebas
correctas** entre las dos.

Es una aplicación instalable servida por el mismo PHP, en `/testigos/`.
Cuatro pantallas —mis mesas, capturar acta, pendientes de enviar y
cuenta—, pensadas para un teléfono con una mano: navegación abajo,
objetivos grandes, teclado numérico y el estado de la red siempre visible,
que es el dato que más importa en un puesto de votación.

**Lo esencial del día D es que un acta no se pierda.** Todo lo que el
testigo escribe se guarda primero en IndexedDB y solo después se intenta
enviar: sin cobertura, el acta espera en la cola y sale en cuanto vuelva
la red. Es el criterio que tenía el `SyncService` de la PWA anterior, sin
framework. Las actas se envían de una en una y en orden, porque el
servidor versiona cada reporte y mandarlas en paralelo mezclaría las
versiones. Un error de datos —un 422— no se reintenta a ciegas: se queda
en la cola con su motivo a la vista del testigo.

El trabajador de servicio guarda el armazón de la aplicación al instalar y
**nunca cachea la API**: en un preconteo, un resultado viejo es peor que
ninguno. Se sirve desde una ruta de PHP y no como archivo estático porque
su alcance es el directorio desde el que responde, y la versión del caché
sale de la fecha del archivo, de modo que un despliegue nuevo invalida el
anterior sin que nadie borre nada a mano.

**Con esto se cierra la decisión 3 del plan:** la app de Android queda
absorbida. Un testigo instala esto desde el navegador, así que no hay
build nativo que firmar, ni credenciales de EAS, ni tienda que atender, ni
mapa nativo de Google que configurar.

### Fase 10 — Suite de pruebas. **Completada**

Diez suites, **756 pruebas, todas correctas**, que cubren las dos
superficies: los 112 endpoints de la API, las 19 páginas de la interfaz
web, la PWA, la cola y el proceso trabajador. Son pruebas de integración
de extremo a extremo contra MySQL real —no dobles de base de datos—, cada
una en su propio proceso para que no compartan estado estático, y cada una
limpia las tablas que toca, así que son repetibles en cualquier orden.

Equivalen a los 147 + 18 + 57 tests del sistema anterior y cubren, además,
lo que aquel no probaba: los webhooks de los tres proveedores, el
aislamiento entre campañas en cada endpoint, los topes legales del CNE y
los comportamientos del original que se conservan a propósito —fijados en
una prueba cada uno, para que nadie los "arregle" por descuido.

### Fase 11 — Retiro de las aplicaciones antiguas. **Completada**

Salen del repositorio las cinco aplicaciones migradas —`backend-core`,
`backend-diad`, `frontend-web`, `pwa-testigos` y `app-movil-testigos`—
junto con lo que solo existía para sostenerlas: el bootstrap de esquemas
de PostgreSQL (`database/init/`), los dos `docker-compose` que orquestaban
los cinco servicios con PostgreSQL y Redis, y los scripts de despliegue,
instalación, pruebas y build de Android. **411 archivos.**

El historial de git las conserva íntegras: `git show 510a0e1` es el último
commit en que existían.

`scripts/setup.sh` se reescribe para el stack nuevo: comprueba PHP 8.2 y
sus extensiones, crea la base, aplica el esquema y las semillas, instala
las dos dependencias de Composer y prepara los permisos de `storage`.
Donde antes hacían falta Docker, PostgreSQL, Redis, Node y cinco procesos,
ahora hacen falta PHP y MySQL.

Tailwind pasa a ser dependencia del propio proyecto (`npm install` en la
raíz), porque el CLI vivía en `frontend-web/node_modules`. **El despliegue
no necesita Node**: el CSS compilado va versionado y solo hay que
recompilarlo si se editan las vistas.

Nota: los directorios retirados pueden seguir en disco con sus
`node_modules` y `vendor` locales, que nunca estuvieron versionados. Se
pueden borrar a mano cuando se quiera; el repositorio ya está limpio.

### Suite de pruebas, ya versionada

`tests/` entró al repositorio con el módulo de CRM; antes las pruebas vivían
fuera. El lanzador ejecuta cada suite en un proceso aparte, así que son
repetibles:

```bash
php tests/run.php
# OK  Autenticacion y autorizacion      41 pruebas
# OK  Estructura electoral              47 pruebas
# OK  CRM de votantes y segmentos       75 pruebas
# OK  Campanas y eventos                98 pruebas
# OK  Finanzas: donantes, donaciones y gastos  113 pruebas
# OK  Comunicaciones y webhooks        110 pruebas
# OK  Preconteo del dia D               81 pruebas
# OK  Analitica y reportes              81 pruebas
# OK  Cola y proceso trabajador         46 pruebas
# OK  Interfaz web                      64 pruebas
# TOTAL: 756 correctas, 0 fallidas
```

### Estado de las fases

| Fase | Contenido | Estado |
|---|---|---|
| 4 | **Completada**: los 35 modelos migrados | Hecha |
| 5 | **Completada**: los 17 controladores y los 112 endpoints | Hecha |
| 6 | **Completada**: los 6 servicios, con el transporte real de los tres proveedores | Hecha |
| 7 | **Completada**: 19 páginas y 7 componentes en plantillas PHP + Tailwind + JS vanilla | Hecha |
| 8 | **Completada**: PWA instalable en /testigos/, con la app Android absorbida | Hecha |
| 9 | **Completada**: SSE del preconteo y proceso trabajador de la cola | Hecha |
| 10 | **Completada**: 10 suites, 756 pruebas de integracion | Hecha |
| 11 | **Completada**: 411 archivos retirados del repositorio | Hecha |

---

## 5. Comportamientos del original que se conservan a propósito

Son rarezas detectadas al migrar. **No se corrigen**, porque una migración no
es un rediseño; se dejan registradas para que sean decisión de producto.

1. **El rol `analista` no concede nada.** Su permiso es `*.view`, con el comodín
   al principio, y la comprobación de permisos solo reconoce el comodín al final
   (`modulo.*`). Era así antes de la migración.
2. **`mesa_cargo_status.mesa_id` y `precount_records.polling_table_id` no tienen
   clave ajena.** Cualquier entero se acepta. El esquema original tampoco las
   declaraba.
3. **Resolución implícita de campaña.** Cuando la petición no trae `campana_id`
   se usa la primera campaña del usuario, porque el frontend nunca tuvo un
   selector de campaña.
4. **Un endpoint sin el sobre `{success, data}`.**
   `/crm/segmentos/{id}/votantes` devuelve el paginador plano, distinto al
   resto de la API, porque es la forma que el frontend ya espera
   (`VotantePagination`).
5. **Los contadores del check-in se quedan cortos o se pasan.** Un check-in
   sin confirmación previa no suma a `total_confirmados`, y un segundo
   check-in del mismo votante vuelve a sumar a `total_asistentes`. La tasa
   de asistencia puede así superar el 100%. Corregirlo cambiaría las cifras
   que ya muestran los informes, de modo que se deja como estaba y queda
   fijado en una prueba para que no se corrija por descuido.
6. **El listado de campañas no mira `is_active` de la pivote.** Una
   asignación desactivada sigue apareciendo en `/campanas`, aunque
   `/campanas/{id}` la rechace con un 403. Era así antes de la migración.
7. **Los acumulados del donante van por detrás de la realidad.**
   `total_donado` y `numero_donaciones` solo se rehacen al registrar una
   donación nueva, nunca al confirmarla, y el cálculo cuenta únicamente las
   ya confirmadas —así que la donación que se acaba de registrar no entra, y
   confirmarla después no actualiza nada. Los totales fiables son los de
   `topes_legales`, que sí se recalculan al confirmar.
8. **Un gasto pagado deja de contar para el tope legal.** El acumulado suma
   solo los que están exactamente en estado `aprobado`, de modo que al
   marcar un gasto como pagado —o como reportado al CNE— el total gastado
   baja y el disponible sube.
9. **`campanas.total_donaciones` y `campanas.total_gastos` no los escribe
   nadie.** Los acumulados reales viven en `topes_legales`; esas dos
   columnas se quedan en cero y las estadísticas de campaña las publican
   así.

---

## 6. Pendientes de despliegue, reevaluados

| Pendiente original | Estado tras la migración |
|---|---|
| §2.1 Credenciales EAS / Play Store | **Se cierra por decisión 3**: la app Android pasa a PWA instalable, no hay build nativo que firmar. |
| §2.2 `bull`/`multer` vulnerables | **Se cierra por decisión 2**: `backend-diad` desaparece; la cola pasa a la tabla `jobs` con un trabajador PHP propio. |
| §2.3 `composer audit` sin correr | **Resuelto.** Ejecutado el 9/10/2026 con el Composer de Laragon: **53 avisos en 16 paquetes** (2 CRITICAL, varios HIGH). 14 de los 16 son dependencias de Laravel/Symfony que la migración elimina. De las 2 librerías que sí se conservan se fijaron versiones ya corregidas: `dompdf ^3.1.6` y `phpoffice/phpspreadsheet ^5.9` (la `^2.3` propuesta inicialmente estaba dentro del rango vulnerable HIGH). |
| §2.4 Google Maps nativo en Android | **Se cierra por decisión 3**: el mapa pasa a la PWA y usa la API web de Google Maps. |

---

## 7. Cómo levantar la plataforma

```bash
# 1. Base de datos
mysql -u root -e "CREATE DATABASE gestion_campanas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root gestion_campanas < database/schema.sql
mysql -u root gestion_campanas < database/seeds/01_roles_permissions.sql

# 1b. Migraciones incrementales (en una base ya instalada son las que
#     aplican los cambios de esquema; en una limpia no hacen nada nuevo)
php scripts/migrar.php            # aplica las pendientes
php scripts/migrar.php --estado   # lista aplicadas y pendientes

# 2. Configuración
cp .env.example .env     # y ajustar credenciales de MySQL

# 3. Servidor de desarrollo
php -S localhost:8000

# 4. Comprobación
curl http://localhost:8000/api/health

# 5. Pruebas (necesitan la base de datos arriba; la dejan limpia al terminar)
php tests/run.php
```

**Migraciones.** Cada cambio de esquema va en un archivo nuevo
`database/migrations/AAAA_MM_DD_NNN_descripcion.sql` y se refleja tambien
en `schema.sql` (y en el seed si toca roles o permisos), para que una
instalacion limpia siga funcionando con un solo archivo. Las migraciones se
escriben de forma idempotente (`IF NOT EXISTS`, etc.). `scripts/migrar.php`
las aplica en orden y las registra en `schema_migrations`; correrlo dos
veces no hace nada la segunda vez. En cada despliegue: `php scripts/migrar.php`.

O de una sola vez, con el script de puesta en marcha:

```bash
bash scripts/setup.sh
```

Y en otra terminal, el proceso trabajador que entrega los mensajes de la
cola:

```bash
php scripts/worker.php
# o, en hosting sin procesos persistentes, desde cron cada minuto:
# php scripts/worker.php --una-pasada
```

### Lectura de E-14 con IA (Fase D): cola `ia`

Las fotos de las actas se leen en segundo plano con Claude. Cada foto es un
trabajo `preconteo:leer-acta` en la cola `ia`, que consume un proceso
trabajador aparte (el de mensajes no la atiende):

```bash
php scripts/worker.php --cola=ia
```

Para el día D se lanzan **varios procesos en paralelo** (por ejemplo 8, cada
uno con su propia terminal, servicio o entrada de supervisor): es seguro porque
cada trabajo se reserva con un `UPDATE` condicional. Cada lectura tarda de 10 a
40 s, así que 8 procesos leen unas 15 a 40 actas por minuto. Un trabajo se
reintenta dos veces más (a los 60 y 120 s) ante errores transitorios; al tercer
fallo la lectura queda `fallida` y se avisa con una alerta. En hosting sin
procesos persistentes sirve `--una-pasada` desde cron, con más latencia.

Variables de entorno (ver `.env.example`; la clave solo vive en `.env`):

| Variable | Por omisión | Qué hace |
|---|---|---|
| `ANTHROPIC_API_KEY` | vacía | Clave de la API de Anthropic |
| `ANTHROPIC_E14_HABILITADA` | `false` | Interruptor: apagado, no se encola nada |
| `ANTHROPIC_MODELO_E14` | `claude-opus-5-5` | Modelo |
| `ANTHROPIC_E14_ESFUERZO` | `medium` | `low`, `medium`, `high`, `xhigh` o `max` |
| `ANTHROPIC_E14_PRESUPUESTO_USD_DIA` | `0` | Tope diario en USD (0 = sin tope); al superarlo se deja de encolar, se registra en el log y el tablero avisa |
| `ANTHROPIC_E14_FALLBACK` | `true` | Respaldo automático del servidor ante rechazos |
| `ANTHROPIC_E14_LECTOR` | `claude` | `claude` o `fake` (solo pruebas) |
| `ANTHROPIC_PRECIO_ENTRADA_MTOK` / `ANTHROPIC_PRECIO_SALIDA_MTOK` | `4` / `20` | USD por millón de tokens, para el costo estimado |
| `ANTHROPIC_TIMEOUT` | `240` | Segundos máximos por llamada; se acota a 540 s para que termine antes de que caduque la reserva del trabajo (600 s) |
| `ACTAS_PATH` | `storage/uploads/actas` | Dónde se guardan las fotos de las actas; en producción, fuera del docroot |

**Lecturas perdidas.** El encolado de `storeActa` va después del commit; si falla
ahí (cola caída, corte), la foto queda guardada y nunca se lee. En el día D,
desde cron cada 5 minutos:

```bash
php scripts/reencolar-e14.php            # fotos con más de 10 minutos sin lectura
php scripts/reencolar-e14.php --minutos=15 --limite=500
```

Reencola solo las fotos sin lectura completada, rechazada ni fallida y sin
trabajo ya en la cola; respeta el interruptor y el presupuesto y se puede correr
las veces que haga falta sin duplicar trabajos. Solo funciona por consola.

Antes de activarla hay que pasar el banco de pruebas
(`php scripts/evaluar-e14.php --confirmar-costo`, ver
`tests/fixtures/e14/README.md`): precisión de al menos 99 % por casilla legible
y cero lecturas erróneas con seguridad. Se gasta dinero real por cada foto leída.

Las fotos solo se ven por el endpoint autenticado
`/api/internal/preconteo/evidencia/{id}/imagen` (coordinación o el testigo que
subió el acta); `storage/` no se sirve por HTTP.

### Qué hace falta instalado

| | Antes | Ahora |
|---|---|---|
| Lenguajes | PHP 8.2, Node 20 | PHP 8.2 |
| Bases de datos | PostgreSQL + PostGIS, Redis | MySQL 8 |
| Procesos | 5 servicios con Docker | 1 servidor web + 1 trabajador |
| Dependencias | 4 árboles de `node_modules` + Composer | 2 librerías de Composer |

`vendor/` aporta `dompdf` y `PhpSpreadsheet` (reportes en PDF y Excel) y,
desde la Fase D, `anthropic-ai/sdk` con `guzzlehttp/guzzle` (lectura de E-14). La aplicación arranca sin él —el autoloader propio cubre todo el
código del proyecto— y en ese caso el reporte lo dice en su mensaje de
error en lugar de quedar colgado.

Node solo hace falta para recompilar el CSS si se editan las vistas
(`npm install && npm run css`); el compilado va versionado, así que
desplegar no lo necesita.

### Las dos superficies

| Dirección | Qué es | Autenticación |
|---|---|---|
| `/` | Interfaz web de la campaña, 19 páginas | Sesión con cookie |
| `/testigos/` | PWA instalable de testigos | Token portador, funciona sin red |
| `/api/*` | 112 endpoints | Token portador compatible con Sanctum |

