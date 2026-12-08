# Voluntarios, equipos y puerta a puerta

Módulo "Equipo y territorio" (entrega 3). Reúne el registro de voluntarios, sus equipos, los territorios que se recorren casa por casa y la pantalla móvil "Mi brigada" con la que el brigadista anota cada visita. Se instala con la migración `2026_12_08_170_voluntarios_brigadas.sql`.

## Modelo de datos

| Tabla | Para qué sirve | Claves |
|---|---|---|
| `voluntarios` | Persona que ayuda a la campaña. Nombre, documento, contacto, barrio, municipio, habilidades (SET), disponibilidad, estado activo/inactivo, y **fecha y medio de su autorización (obligatorios)**. | Único `(campana, documento)`, `(campana, votante)` y `(campana, usuario)`. |
| `equipos` | Grupo de trabajo (puerta a puerta, logística, testigos, etc.) con coordinador opcional. | Único `(campana, nombre)`. |
| `equipo_miembros` | Pertenencia de un voluntario a un equipo, con `desde` y `hasta`. Un voluntario puede estar en varios equipos. | Único `(equipo, voluntario)`. |
| `territorios_brigada` | Zona a recorrer: barrio, viviendas estimadas, equipo, responsable, fechas y estado (pendiente, en curso, terminado). | Índice por campaña y estado. |
| `visitas_puerta` | Una fila por casa visitada: fecha y hora del servidor, dirección, resultado (contactado, ausente, rechazo, dirección inválida, volver), ficha de votante si la hubo, ubicación opcional y `cliente_uid`. | Único `cliente_uid`; índices cubrientes para el tablero. |

Reglas del modelo:

- Todo se filtra por campaña. Pedir un registro de otra campaña responde 404.
- Baja lógica: dar de baja a un voluntario o a un equipo cambia el estado, no borra. Salir de un equipo escribe `hasta = hoy` y deja la historia.
- Miembro vigente: `desde` vacío o hasta hoy, y `hasta` vacío o posterior a hoy. Al salir, el acceso a los territorios se pierde al instante.
- Viviendas visitadas = direcciones distintas visitadas, sin contar las "dirección inválida". Cobertura = viviendas visitadas / viviendas estimadas, con tope de 100 %.
- El enlace voluntario a conductor se hace por documento; la tabla `conductores` no se modifica. La tabla `rutas_puerta_puerta` que ya existía sigue intacta y sin uso (su estructura no servía para este flujo).

## Permisos

| Permiso | Qué permite |
|---|---|
| `voluntarios.view` | Ver el listado y la ficha de voluntarios. |
| `voluntarios.manage` | Crear, editar, dar de baja, importar, exportar, convertir desde un votante y vincular como conductor. |
| `equipos.view` / `equipos.manage` | Ver equipos / crearlos, editarlos y gestionar sus miembros. (`equipos.view` se añadió porque el analista necesita ver equipos sin gestionarlos). |
| `brigadas.view` | Ver territorios y el tablero de avance, y exportarlo. |
| `brigadas.manage` | Crear y editar territorios; registrar visitas en cualquier territorio de la campaña. |
| `brigadas.registrar` | Usar "Mi brigada" y registrar visitas en los territorios propios. |

| Rol | Alcance |
|---|---|
| `super_admin`, `admin_campana`, `coordinador` | Todo (`voluntarios.*`, `equipos.*`, `brigadas.*`). Vincular un conductor exige además `logistica.manage`. |
| `analista` | Solo lectura: `voluntarios.view`, `equipos.view`, `brigadas.view`. |
| `brigadista` (rol nuevo) | Solo `brigadas.registrar`. Al entrar va a "Mi brigada", y el resto del panel lo redirige allí (o responde 403 si no es una consulta de página). |

El brigadista solo ve y registra en los territorios de los equipos activos de los que es miembro vigente, o donde es el responsable. Su usuario debe estar enlazado a su ficha de voluntario (`voluntarios.user_id`). Cualquier otro territorio responde 404. `admin_campana` puede asignar el rol desde Ajustes > Usuarios: el control anti-escalamiento lo permite porque `brigadas.*` cubre `brigadas.registrar`.

## Flujo de trabajo

1. La coordinación crea voluntarios (a mano, importando un CSV o desde la ficha de un votante o líder) y los reúne en equipos.
2. Crea los territorios, les asigna equipo y viviendas estimadas, y crea el usuario del brigadista con el rol `brigadista`, enlazado a su ficha de voluntario.
3. El brigadista abre "Mi brigada" en el celular, elige el territorio y anota cada casa con un toque.
4. La coordinación sigue el avance por territorio y por equipo en "Avance de brigadas" y lo descarga en CSV.

Importación de voluntarios: CSV con columnas `nombre` y `consentimiento` (obligatorias); acepta `documento`, `telefono`, `correo`, `barrio`, `municipio`, `habilidades`, `disponibilidad`, `consentimiento_fecha` y `consentimiento_medio`. Siempre hay una simulación primero (no escribe nada); las filas sin consentimiento afirmativo se rechazan y se cuentan; un documento que ya existe no se modifica; hasta 5.000 filas.

## Privacidad (Ley 1581)

- No se guarda un voluntario sin fecha y medio de su autorización para tratar sus datos. No hay valor por defecto: la casilla de autorización es obligatoria.
- En una visita sin autorización de la persona solo se guarda el conteo (dirección, resultado, quién y cuándo). Aunque el teléfono envíe documento o nombre, se ignoran.
- La ficha de votante solo se crea si la persona autoriza explícitamente, y el medio queda como `puerta_a_puerta` en el CRM, con el mismo servicio de consentimiento que el resto del sistema.
- Autorizar el tratamiento de datos no autoriza comunicaciones ni datos sensibles: cada una es una casilla aparte, desmarcada por defecto.
- La intención de voto (dato sensible) solo se guarda con autorización explícita de datos sensibles. Si llega sin ella, la visita se rechaza completa con error 422; no se guarda en silencio.
- No marcar una casilla en una ficha existente nunca revoca una autorización anterior.
- Fecha y hora de la visita las pone siempre el servidor.
- Al convertir un votante en voluntario se hereda su autorización; si no tiene una vigente, no se crea a un clic: se abre el formulario con sus datos para confirmarla.
- Los CSV de voluntarios neutralizan fórmulas y cada exportación o importación queda en la auditoría.

Pendiente de revisión jurídica (decisión de la campaña, no del código): si bastan los medios de autorización actuales para voluntarios, cuánto tiempo se conservan los datos de un voluntario dado de baja, y el texto del aviso de privacidad que el brigadista lee a la persona en la puerta. Este documento no cita artículos de ley que no estén ya en el repositorio.

## Migración 170 y reversión

Es idempotente (`CREATE TABLE IF NOT EXISTS`, permisos y rol con `NOT EXISTS`, y los comodines de los roles se agregan una sola vez) y no destructiva: no toca datos existentes. Aplicarla dos veces no duplica nada. Las pruebas la aplican sobre un esquema anterior y de nuevo, sin depender de git.

Reversión (la documenta también la cabecera del archivo):

```sql
DROP TABLE visitas_puerta, territorios_brigada, equipo_miembros, equipos, voluntarios;
DELETE FROM schema_migrations WHERE migracion = '2026_12_08_170_voluntarios_brigadas.sql';
DELETE FROM roles WHERE name = 'brigadista';
DELETE FROM permissions WHERE name IN ('voluntarios.view','voluntarios.manage','equipos.view','equipos.manage','brigadas.view','brigadas.manage','brigadas.registrar');
-- Y quitar 'voluntarios.*', 'equipos.*', 'brigadas.*' y los .view del analista de roles.permissions (JSON).
```

Hacer respaldo antes: la reversión borra las visitas y los voluntarios registrados.

## Rendimiento

El tablero de avance resuelve con tres consultas agregadas cubiertas por el índice `visitas_puerta_tablero_index` más la serie diaria con `visitas_puerta_dia_index` (se fuerza con `FORCE INDEX`: sin la pista el optimizador elegía otro índice y la serie tardaba cuatro veces más). Con 100.000 visitas en 40 territorios la mediana medida en la prueba es de unos 0,6 s en un equipo de desarrollo (umbral de la prueba: menos de 1 s); el resultado se guarda 10 segundos en caché. El tiempo exacto de cada corrida lo imprime `tests/BrigadasTest.php`.

## Limitaciones

- **"Mi brigada" no funciona sin conexión.** No hay cola local ni sincronización: sin señal la visita no se guarda, y la pantalla avisa y conserva lo escrito para reintentar. El `cliente_uid` evita duplicar si el teléfono reenvía.
- No hay mapa ni optimización de recorridos; la ubicación del teléfono es opcional y solo se guarda como dato de la visita.
- No hay API JSON propia (solo pantallas web y los dos puntos JSON de "Mi brigada" y del tablero).
- Un territorio "terminado" rechaza visitas hasta que la coordinación lo reabra.
- El tablero cuenta direcciones escritas a mano, normalizadas (mayúsculas, espacios, signos); la misma casa escrita de dos formas muy distintas cuenta como dos.
- No hay asignación automática de territorios ni metas por voluntario.
