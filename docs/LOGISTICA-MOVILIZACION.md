# Logística del Día D: movilización (entrega 1)

Versión: 2026-12-08. Esta entrega cubre el transporte de votantes hacia los puestos y el seguimiento de quién ya votó
(participación). No registra nunca por quién votó una persona.

## 1. Qué hace

| Pieza | Para qué sirve | Dónde |
|---|---|---|
| Vehículos | Catálogo de vehículos con placa, tipo, capacidad, tenencia, SOAT y tecnomecánica | Logística > Vehículos |
| Conductores | Catálogo con documento y vencimiento de licencia; opcionalmente ligado a un usuario | Logística > Conductores |
| Puntos de encuentro | Lugares donde se recoge a la gente, ligados a un puesto o municipio | Logística > Puntos de encuentro |
| Rutas | Un vehículo, un conductor, un puesto de destino, fecha y horario, con paradas ordenadas y viajes | Logística > Rutas |
| Tablero de movilización | Universo, ya votaron, faltan, avance por puesto y por líder, rutas, cupos contra demanda | Logística > Movilización |
| Marcador "ya votó" | Pantalla para teléfono (360 px) para marcar y desmarcar, con búsqueda por cédula o nombre | Logística > Marcar votos |
| Importación de cédulas | Marca en lote desde un CSV (con simulación previa) | Pantalla del marcador |
| Hoja de ruta | Hoja imprimible por ruta (conductor, vehículo, paradas, firmas) | Detalle de la ruta |

## 2. Universo de movilización

Configurable en `config/movilizacion.php` (no requiere tocar código):

- Entran siempre los votantes activos, no borrados, **con puesto asignado** y con intención `a_favor`.
- Un `indeciso` entra si su `probabilidad_voto` es mayor o igual a `indeciso_probabilidad_minima` (60 por defecto).
  `null` excluye a todos los indecisos; `0` los incluye a todos.
- `sin_definir` y `en_contra` no entran por defecto.
- La pantalla muestra en lenguaje claro qué universo se está usando.

Limitación: el marcador de "ya votó" opera sobre el universo. Una persona fuera del universo no aparece en las listas
(las cifras no la cuentan).

## 3. Modelo de datos

Migración: `database/migrations/2026_12_08_140_logistica_movilizacion.sql` (idempotente, no destructiva). `database/schema.sql`
trae lo mismo para instalaciones nuevas.

- `vehiculos` (única por campaña + placa), `conductores` (única por campaña + documento), `puntos_encuentro`.
- `rutas_transporte`, `ruta_paradas` (única por ruta + punto), `viajes_transporte`.
- `votantes`: `ya_voto`, `ya_voto_at`, `ya_voto_por`, `necesita_transporte`, `punto_encuentro_id`, con los índices
  `(campana, puesto, ya_voto)` y `(campana, lider, ya_voto)`.
- Migración `2026_12_08_145_indices_movilizacion.sql`: dos índices cubrientes en `votantes` para el resumen (con 50.000 votantes el resumen pasó de ~1,4 s a ~160 ms). El tablero usa además una caché corta de 10 s (`CacheCorta`).
- `votante_voto_marcas`: bitácora **inmutable** de cada marca y desmarca (usuario, origen, IP, fecha). Triggers de la base
  rechazan UPDATE y DELETE; el modelo también.
- Todo lleva `campana_id`; un registro de otra campaña responde 404.
- Las bajas son lógicas (`estado = inactivo`); nada se borra.
- No se usa la tabla huérfana `rutas_puerta_puerta`.

### Reglas de negocio

- Placa normalizada (mayúsculas, sin espacios ni guiones) y única por campaña.
- Un vehículo o un conductor no puede estar en dos rutas no canceladas que se solapen en el mismo día. Horarios contiguos
  (fin igual al inicio) no se solapan. Una ruta cancelada libera ambos.
- Un viaje no puede llevar más pasajeros que la capacidad del vehículo.
- Estados de ruta: planeada, en curso, finalizada, cancelada, con transiciones controladas.
- Avisos (no bloqueos) de SOAT, tecnomecánica y licencia vencidos o por vencer en 30 días.
- Cupos de un puesto = capacidad de los vehículos de rutas planeadas o en curso de la fecha hacia ese puesto (se cuenta un
  viaje por ruta). Déficit = demanda pendiente de transporte menos cupos, con mínimo cero.

## 4. Permisos

| Permiso | Qué permite |
|---|---|
| `logistica.view` | Ver catálogos y rutas |
| `logistica.manage` | Crear, editar, activar y desactivar catálogos y rutas |
| `movilizacion.view` | Ver el tablero, la lista y descargar el CSV de pendientes |
| `movilizacion.marcar` | Marcar y desmarcar "ya votó", importar cédulas, editar transporte del votante |

Asignación por defecto: `super_admin` todo; `admin_campana` y `coordinador` todo; `operador_call_center` `movilizacion.view` y
`movilizacion.marcar`; `analista` `logistica.view` y `movilizacion.view`. `testigo` y `juridico` nada.

Nota: los roles `candidato` y `auditoria` mencionados en el encargo no existen en esta instalación; el rol de solo lectura
equivalente es `analista`. Si se crean, basta darles `logistica.view` y `movilizacion.view` desde la gestión de roles.
Las instalaciones existentes reciben los permisos por la migración; en las nuevas vienen del seed.

## 5. Flujo de uso

### Antes del día (semanas previas)
1. Registrar vehículos, conductores y puntos de encuentro. Revisar los avisos de documentos por vencer.
2. En la ficha del votante, marcar `necesita transporte` y el punto de encuentro (solo quien tiene `movilizacion.marcar`).
3. Verificar que los votantes tengan puesto y, si aplica, líder asignado.

### La víspera
1. Crear las rutas del día: vehículo, conductor, puesto de destino, horario y paradas (botones subir y bajar).
2. Imprimir la hoja de ruta de cada conductor.
3. Revisar en el tablero el déficit de cupos por puesto y reforzar donde falte.

### Durante el día D
1. Los coordinadores de puesto marcan "ya votó" desde el celular (pantalla Marcar votos).
2. El tablero se refresca solo cada 30 a 60 segundos. Descargar el CSV de pendientes por puesto o por líder para llamadas.
3. Cada ruta pasa a en curso; registrar viajes (pasajeros) y llegadas.
4. Si un coordinador tiene un listado en papel, usar la importación de cédulas: primero simulación, luego aplicar. Solo marca;
   nunca desmarca.

### Cierre
1. Finalizar las rutas y registrar los viajes pendientes.
2. Exportar el avance final. La bitácora de marcas queda como evidencia.
3. Los costos de combustible, alquiler y similares se registran en Gastos (ver sección 7).

## 6. Guía rápida para coordinadores

- Buscar a la persona por cédula o nombre; tocar "Ya votó". Si se equivocó, tocar "Desmarcar"; queda en la bitácora.
- Marcar dos veces no duplica nada.
- Sin internet, la pantalla avisa y revierte la marca; no queda un estado falso.
- El teléfono solo aparece si la persona autorizó comunicaciones y no revocó su consentimiento.
- La pantalla solo pide cédula y nombre: no pregunte ni anote por quién votó.

## 7. Límites legales y de privacidad

SUPUESTOS PENDIENTES DE REVISIÓN JURÍDICA. Este apartado describe decisiones de diseño y no sustituye el concepto de un
abogado. No se citan artículos de normas que no estén leídas y cotejadas en este repositorio.

- **Dato de participación, no de voto.** El sistema guarda únicamente si la persona acudió a votar. Nunca guarda por quién
  votó, y el voto es secreto. Supuesto pendiente de revisión: que registrar la participación de un votante identificado sea
  un tratamiento permitido con la autorización que ya recoge la campaña.
- **Consentimiento y datos personales.** El tratamiento se apoya en la Ley 1581 de 2012 (habeas data), ya aplicada en el
  proyecto (ver `docs/GUIA-DE-USUARIO.md` y `docs/DISENO-MAESTRO.md`). La intención de voto es dato sensible y solo se usa si
  hay consentimiento. Supuesto pendiente de revisión: que la intención de voto sea una base válida para definir el universo.
- **Teléfono.** Se muestra y se exporta solo con `acepta_comunicaciones` y sin consentimiento revocado.
- **El transporte no puede condicionarse al voto.** El sistema ofrece transporte según la solicitud de la persona y no exige
  ni verifica a quién votará. Supuesto pendiente de revisión: que el transporte gratuito de votantes sea una actividad
  permitida para la campaña y su alcance (límites, reporte, topes de gasto). Esto debe confirmarlo el equipo jurídico, incluida
  la normativa electoral sobre transporte el día de las elecciones y las restricciones locales.
- **Bitácora.** Cada marca queda con usuario, origen, IP y hora, y no se puede modificar. Supuesto pendiente: plazo de
  conservación y política de retención.
- **Exportaciones.** El CSV de pendientes queda auditado y neutraliza fórmulas de hoja de cálculo. Quien lo descarga queda
  obligado a custodiarlo.
- **Gastos (entrega 2, solo conceptual).** Los costos de transporte (combustible, alquiler, pago al conductor) son gasto de
  campaña y deben registrarse en el módulo de Gastos y contarse contra los topes. Esta entrega **no** implementa ese vínculo;
  una entrega posterior podría asociar una ruta a un gasto.

## 8. Reversión de la migración

La migración es aditiva e idempotente. Para revertirla (borra la bitácora y los datos de logística: respaldar antes) están los
comandos en el encabezado de `database/migrations/2026_12_08_140_logistica_movilizacion.sql`. Los permisos pueden dejarse: sin las
pantallas no tienen efecto.

## 9. Pruebas y rendimiento

- `tests/LogisticaTest.php`: catálogos, rutas, solapamientos, permisos por rol, aislamiento 404, migración idempotente y sobre
  el esquema del último commit.
- `tests/MovilizacionTest.php`: cifras exactas, marcas idempotentes, privacidad, CSV, importación y rendimiento con 50.000
  votantes (el resumen debe tardar menos de 1 s).
- `tests/js/movilizacion.test.js`: funciones de vista del tablero y del marcador.
- Variable de entorno para pruebas: `DB_TEST_DATABASE=<nombre>_test`; preparar con `php scripts/preparar-bd-pruebas.php --recrear`.

## 10. Limitaciones conocidas

- Cupos calculados con un viaje por ruta (no se modelan viajes repetidos).
- El marcador opera solo sobre el universo configurado.
- La importación solo marca; para corregir se desmarca a mano.
- Sin geolocalización en vivo ni optimización automática de rutas.

---

# Entrega 2: recursos y costos

Completa la logística con lo que cuesta mover y atender al equipo, y con el inventario de equipos. Migración:
`database/migrations/2026_12_08_150_logistica_recursos_costos.sql` (solo `CREATE TABLE IF NOT EXISTS` y permisos; no altera tablas existentes).

## 11. Modelo de datos

| Tabla | Para qué |
|---|---|
| `cargas_combustible` | Cargas por vehículo (conductor y ruta opcionales): estación, **galones**, valor en COP, kilometraje, recibo. |
| `reembolsos_movilizacion` | Gastos de movilización de una persona: concepto (viático, peaje, alquiler por día, viaje, otro), valor, beneficiario. |
| `entregas_refrigerio` | Alimentación del **equipo** por puesto y fecha: destinatarios, cantidades planeada y entregada, valor unitario. |
| `recursos` | Inventario: equipos de unidad única (estado) o consumibles/lotes (existencias). Código interno único por campaña. |
| `recurso_movimientos` | Bitácora: entradas, préstamos, devoluciones, entregas, ajustes, daños, pérdidas, bajas. Solo se inserta; nunca se borra. |

Las tres tablas de costos tienen `gasto_id` **único** y con clave foránea a `gastos`: un registro, un gasto.

## 12. Costos y su enlace con Gastos

Estados del costo: `registrada` → `aprobada` → `reembolsada`, o `rechazada`.

- **Aprobar** (combustible, reembolso o costo de refrigerios) crea, en la misma transacción y de forma idempotente, un
  **gasto en estado pendiente** (categoría `transporte` para combustible, peaje, viaje y alquiler; `logistica` para viático, otro
  y refrigerios). Aprobar dos veces devuelve el mismo gasto. Si crear el gasto falla, todo se revierte.
- **Rechazar** exige un motivo y **no crea nada**.
- El gasto nace pendiente: **no cuenta para el tope legal** hasta que Finanzas lo apruebe. Si su monto haría exceder el tope
  configurado, nace marcado `requiere_validacion`.
- Reflejo inverso (al listar y al resumir): gasto pagado → el costo pasa a `reembolsada`; gasto rechazado, anulado o eliminado →
  el costo pasa a `rechazada`.
- **Permisos**: ver = `logistica.view`; registrar y editar = `logistica.manage`; aprobar o rechazar = `logistica.aprobar`
  (super_admin, admin_campana y coordinador, por sus comodines). Como aprobar crea un gasto, **además exige `gastos.edit`**:
  el administrador de campaña aprueba; el coordinador solo puede rechazar (sin ese permiso responde 403 con un mensaje claro).
- Un registro aprobado ya no se edita. Un recibo de combustible repetido (misma estación, no rechazado) se rechaza con 422.
- No se guarda foto del recibo: no hay un servicio de subida de archivos reutilizable; el número de recibo queda registrado.

## 13. Refrigerios: solo para el equipo

Los destinatarios posibles son testigos, conductores, coordinadores, voluntarios y otro. **No existe la opción de votantes**: el
sistema no lo permite y la pantalla lo advierte. Es un criterio de prudencia **pendiente de revisión jurídica**; la campaña
decide con su asesor.

La pantalla sugiere la cantidad por puesto: testigos activos asignados + conductores con ruta no cancelada ese día. Es solo una
ayuda; el costo (entregados × valor unitario) se aprueba aparte, cuando la entrega está `entregada`.

## 14. Recursos: inventario y préstamos

- **Equipos de unidad única**: `disponible` → `prestado` (con fecha de compromiso) o `asignado` (sin fecha, para la jornada) →
  `devuelto`; también `no_devuelto`, `danado`, `perdido` y `baja`. Una transición imposible responde 422 con el motivo.
- **Consumibles**: existencias; entregar más de lo que hay responde 422 con las cifras. El ajuste fija el conteo físico y exige motivo.
- **Pendientes de devolver**: lista con los vencidos (compromiso pasado o `no_devuelto`) primero y resaltados.
- **Acta imprimible** (préstamo, entrega y devolución) con datos del recurso, de quien recibe y espacio de firma.
- CSV del inventario y de pendientes, con fórmulas neutralizadas.

## 15. Costos de logística

`/logistica/costos` resume por fecha, vehículo, ruta o puesto: combustible, reembolsos, alquiler de vehículos, refrigerios y total, y
el **costo por pasajero** (transporte ÷ pasajeros de los viajes registrados; los refrigerios no entran). No se cuentan los rechazados.
El `costo_dia` de un vehículo alquilado se cuenta una vez por vehículo y día (se atribuye a su primera ruta) y no se suma si ya
hay un reembolso `alquiler_dia` de ese vehículo y día. Las fichas de vehículo y de ruta muestran sus cargas, reembolsos y costo
acumulado, y el tablero de movilización enlaza al costo del día.

## 16. Límites de cumplimiento

- Los costos pasan a Gastos para que cuenten en el control de topes y en el reporte; el sistema **no certifica** que un gasto sea
  legal ni sustituye al contador o al responsable de finanzas.
- Los refrigerios para votantes pueden ser problemáticos según la normativa electoral aplicable; por eso están excluidos hasta que
  haya concepto jurídico.
- Un préstamo o reembolso a una persona guarda su nombre, documento y teléfono: tratarlos según la política de datos personales.

## 17. Reversión de la migración 150

La migración no es destructiva. Para revertirla (respaldar antes: borra combustible, reembolsos, refrigerios y recursos; los gastos
ya creados en Gastos **no** se tocan):

```sql
DROP TABLE recurso_movimientos, recursos, entregas_refrigerio, reembolsos_movilizacion, cargas_combustible;
DELETE FROM schema_migrations WHERE migracion = '2026_12_08_150_logistica_recursos_costos.sql';
```

El permiso `logistica.aprobar` puede quedarse: es inocuo sin las pantallas.

## 18. Pruebas de la entrega 2

- `tests/LogisticaCostosTest.php`: validaciones, aprobación → un solo gasto (idempotencia, rechazo, reversión transaccional), reflejo del
  estado del gasto, tope, sugerencia de refrigerios, resumen con cifras exactas, CSV, permisos por rol, aislamiento (404), CSRF y
  migración (dos veces y sobre una base temporal creada con el esquema del último commit).
- `tests/LogisticaRecursosTest.php`: alta, máquina de estados, existencias, pendientes y vencidos, CSV, acta, permisos, aislamiento y CSRF.
- No hay JavaScript nuevo con lógica propia (solo se reutiliza `logistica-hoja.js` para imprimir), por eso no hay prueba JS nueva.
