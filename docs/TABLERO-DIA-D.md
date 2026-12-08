# Tablero del Dia D para todas las corporaciones (Fase T)

Tablero en vivo (`/dia-d`) y sala de situacion (`/dia-d/sala`) para Alcaldia, Gobernacion, Concejo, Asamblea y JAL, alimentados
por las actas que envian y validan los testigos. El reparto de curules y el resultado uninominal los calcula el motor electoral
(`docs/MOTOR-ELECTORAL.md`); este modulo solo lo alimenta y lo muestra. **Todo es preconteo provisional, no oficial.**

## Modelo de datos (`database/migrations/2026_12_08_110_corporaciones.sql`)

| Tabla / columna | Para que |
|---|---|
| `election_positions.curules` | Curules de la corporacion (1 a 200). |
| `election_positions.tipo_eleccion` | `uninominal` o `corporacion`. NULL = se deduce de `tipo` (concejo, asamblea, jal, edil = corporacion). |
| `election_positions.zona_electoral_id` | Circunscripcion de la JAL: comuna, corregimiento o localidad. |
| `listas` | Una lista (partido, movimiento, coalicion) de UN cargo: `numero`, `nombre`, `tipo` (`preferente`/`cerrada`), `es_coalicion`. Unica por (cargo, numero). |
| `candidates.lista_id`, `.tipo`, `.orden_inscripcion` | Pertenencia a la lista; `tipo` = `candidato` o `agrupacion`; orden en la lista (lista cerrada: define los electos). |
| `precount_aggregates` / `precount_aggregate_totales` | `scope_type` admite `COMUNA` (`scope_id` = `zonas_electorales.id`). |

### La fila de agrupacion

Por cada lista existe UNA fila de `candidates` con `tipo = 'agrupacion'` ("Votos solo por la agrupacion (logo)"). Ahi se registran
los votos por el logo y, segun la CUE 24.1.1, los del elector que marca dos o mas candidatos de la misma lista. Asi:

- `precount_votes` y `precount_aggregates` siguen por `candidate_id`, sin cambiar su clave.
- La regla `SUMA_INVALIDA` (candidatos + blanco + nulos + no marcados = sufragantes) sigue siendo correcta: cada tarjeton cuenta una vez.
- `votos_logo` de la lista = su fila de agrupacion; `votos_candidatos` = suma de sus candidatos; `votos` = ambos.

Los numeros de candidato se repiten entre listas: la unicidad es **(cargo, lista, numero)** y la aplican `EleccionService` y la
importacion (no hay clave unica en la base porque existen datos anteriores sin lista). Un cargo sin listas funciona como antes.

## Agregacion y circunscripcion

- `AgregadosService::AMBITOS = MESA, PUESTO, COMUNA, MUNICIPIO, DEPARTAMENTO`. COMUNA agrupa los puestos con `zona_electoral_id`
  y se suma desde PUESTO; MUNICIPIO sigue sumando desde PUESTO, asi que un puesto sin zona cuenta en el municipio y en ninguna comuna.
- Un cargo con `zona_electoral_id` (JAL) solo cuenta las mesas de los puestos de esa comuna (`condicionAmbito`, `infoAmbito`,
  cobertura, participacion). `storeActa` rechaza (422, "Este cargo no aplica al territorio de la mesa.") un acta de la JAL desde una mesa
  fuera de su comuna (`CargoTerritorioService::aplicaAMesa`), y `/api/preconteo/elecciones/{id}/cargos?mesa_id=` no la ofrece.
- **Participacion** = `total_sufragantes` (agregado) / suma de `mesas.votantes_habilitados` de las mesas del ambito y del territorio
  del cargo. Tambien se informa sobre las mesas con acta VALIDADA (`porcentaje_sobre_informadas`).
- `php scripts/reconstruir-agregados.php --depto=ID --cargo=ID` rehace PUESTO, COMUNA, MUNICIPIO y DEPARTAMENTO.

## API de resultados (una sola fuente: `ResultadosPreconteoService`)

`GET /api/preconteo/resultados?election_position_id=&scope_type=&scope_id=[&detalle=1][&segundo_acepta=1]` (publica, `throttle:120,1`),
`GET /api/preconteo/stream?...[&segundo_acepta=1]` (SSE; conserva su cupo de conexiones) y el tablero web usan la misma instantanea,
cacheada 2 s por (cargo, ambito, id, opciones). `scope_type`: MESA, PUESTO, COMUNA, MUNICIPIO, DEPARTAMENTO.

Campos antiguos (sin cambios): `scope`, `scope_id`, `scope_nombre`, `election_position_id`, `total_votos`, `total_mesas`,
`mesas_reportadas`, `porcentaje_avance`, `resultados`, `ganador`. En una corporacion con listas, `ganador` es `null` y `resultados`
se recorta a 50 filas (`resultados_truncado: true`): el detalle va en `listas`.

Campos nuevos:

- `cargo` (id, tipo, nombre, curules, municipio_id, departamento_id, zona_electoral_id), `tipo_eleccion`.
- `totales`: `actas`, `total_sufragantes`, `votos_candidatos`, `votos_blanco`, `votos_nulos`, `votos_no_marcados`, `porcentaje_blanco`, `votos_validos`.
- `participacion`: `habilitados`, `sufragantes`, `porcentaje`, `habilitados_mesas_validadas`, `porcentaje_sobre_informadas`.
- `avance`: `mesas_total`, `mesas_reportadas`, `mesas_validadas`, `porcentaje_reportadas`, `porcentaje_validadas`.
- `provisional`: `{provisional: true, pct_mesas_informadas, nota: "Preconteo: resultado provisional, no oficial"}`.
- `supuestos`: SOLO las reglas no confirmadas que intervinieron en este calculo (umbral que corresponde a las curules a repartir; la del
  segundo solo con la simulacion activa; la de Bogota solo en su alcaldia; vacio si no hay reparto). Cada una trae `clave`, `estado`,
  `resumen` (fundamento recortado) y `descripcion` (lenguaje claro, `ReglasElectorales::descripcionPublica`).
- Uninominal: `resultado` (salida de `ResultadoUninominal`; sin traza salvo `detalle=1`) y `es_bogota` (alcaldia del municipio DANE 11001).
- Corporacion: `listas[]` (`id`, `numero`, `nombre`, `tipo`, `es_coalicion`, `votos_logo`, `votos_candidatos`, `votos`, `pct`, `candidatos[]`),
  `reparto` (salida de `RepartoCurules`; sin `traza` ni `auditoria` salvo `detalle=1`; con `version_reglas`), `reparto_motivo`,
  `segundo_acepta`, `segundo_permitido`.

### Cuando hay reparto

El reparto solo es significativo en la circunscripcion del cargo: Concejo y Alcaldia = MUNICIPIO del cargo; Asamblea y Gobernacion =
DEPARTAMENTO; JAL = COMUNA de su zona. En cualquier otro ambito `reparto = null` con `reparto_motivo` "El reparto se calcula sobre la
circunscripcion completa del cargo."; sin curules configuradas, "Configure el numero de curules del cargo."; sin listas, "Configure las
listas del cargo...". `segundo_acepta=1` (art. 112) solo se aplica a concejo y asamblea con 2 o mas curules.

## Tablero web

- `/dia-d` (permiso `diad.tablero.view` o `diad.actas.validate`): cargo + selector Departamento > Municipio > Comuna > Puesto > Mesa acotado al
  territorio del cargo (`GET /dia-d/territorio?nivel=&padre=&padre_tipo=&cargo=`, permiso `diad.tablero.view`). Abre en la circunscripcion del cargo.
  Cambiar de territorio no recarga la pagina: reabre el SSE. Cae a sondeo si el flujo no esta disponible.
- Corporacion: metodo, cociente, umbral y cifra repartidora; hemiciclo SVG (texto alternativo); una tarjeta por lista (votos, % de validos, barra
  con la linea del umbral, si supera el umbral, curules firmes y en sorteo, votos para la siguiente curul, margen de la ultima curul) con sus
  candidatos y los posibles electos; avisos de sorteos, repeticion por voto en blanco y supuestos juridicos; interruptor del art. 112;
  "Ver traza del calculo" (V, cociente exacto, umbral, comparaciones, tabla de cocientes, cifra, residuos, desempates y auditoria con hashes).
- Uninominal: ranking con barras, ganador provisional, diferencia en votos y puntos, segunda vuelta de Bogota, alerta de blanco.
- `/dia-d/sala` (permiso `diad.tablero.view`): pantalla completa de alto contraste; una tarjeta por cargo del territorio (avance, participacion,
  top 3 y, en corporaciones, curules por partido con mini hemiciclo). Datos de todos los cargos en una sola respuesta
  (`GET /dia-d/sala/datos?eleccion=&scope_type=&scope_id=`, sondeo cada 8 s), reloj, hora de la ultima actualizacion y modo rotacion.
  Cada cargo se muestra en SU circunscripcion: si el territorio elegido la contiene o es igual (departamento > concejo del municipio, JAL de la
  comuna) la tarjeta trae los datos de la circunscripcion con su reparto y `ambito` (`etiqueta`, `propio: true`); si es mas pequeno (puesto, mesa,
  municipio para la asamblea) trae los votos de ese ambito sin reparto (`propio: false`); si no se solapan, el cargo va en `no_aplican`.

## Configuracion y carga

- Cargos: `curules`, `tipo_eleccion` y, para la JAL, `zona_electoral_id` (API `POST/PUT /api/electoral/.../cargos` y pagina del cargo). Validaciones:
  curules 1 a 200; la JAL exige comuna del municipio del cargo (la comuna aporta el municipio si falta).
- Listas: `GET/POST /api/electoral/cargos/{id}/listas` y la pagina del cargo; cada alta crea su fila de agrupacion.
- Importacion (`CandidatosImportService`): columnas opcionales `lista`, `nombre_lista`, `tipo_lista` (preferente|cerrada) y `orden`;
  idempotente por (cargo, lista, numero); una fila solo con lista y nombre define la lista; sin esas columnas el formato anterior se lee igual
  (una columna `lista` sola sigue siendo el nombre). Plantilla: `/electoral/candidatos/plantilla?listas=1`.

## Formulario del testigo

`assets/js/testigos-listas.js`: si el cargo tiene listas, el formulario se agrupa por lista (encabezado, fila "Votos solo por la agrupacion (logo)",
candidatos si es voto preferente, "Total lista" en vivo). El payload no cambia: `resultados:[{candidate_id, votos}]`.

## Pruebas

`php tests/TableroTest.php` (escenario completo por la API real), `npm run test:js` (formulario por listas, vista del tablero, escape de textos),
`php scripts/validar-motor-electoral.php`. Las instantaneas de ejemplo de `tests/fixtures/tablero/` salen de ese escenario.

## Configurar las curules (Arauca)

El tablero solo reparte curules de un concejo o de la asamblea si el cargo tiene `curules` y es una corporacion. Los datos reales de Arauca
(concejos: Arauca 15, Arauquita 13, Saravena 13, Tame 13, Fortul 13, Puerto Rondon 7, Cravo Norte 7 = 81; asamblea: 11 diputados; dato
suministrado por la campana el 2026-12-08) estan en `database/seeds/data/curules_arauca.csv` con el codigo DANE de cada municipio.

```
php scripts/configurar-curules.php --simular     # ver que cambiaria, sin escribir
php scripts/configurar-curules.php               # aplicar a la eleccion activa (o --eleccion=ID, --archivo=otro.csv)
```

Es idempotente (repetirlo no cambia nada), no crea cargos (informa los que no encuentra y los de concejo o asamblea que siguen sin curules)
y deja una entrada de auditoria `cargo.curules_configuradas` por cada cargo modificado. Si `municipios.poblacion` tiene dato, avisa cuando el
numero de concejales no coincide con la tabla de la Ley 136 de 1994 (aviso informativo; la tabla no esta cotejada con el texto de la ley, ver
`docs/SUPUESTOS-JURIDICOS-ELECTORALES.md`). La base actual no trae poblacion por municipio, asi que ese chequeo se omite hasta que se cargue.
Prueba: `php tests/ConfigurarCurulesTest.php`.
